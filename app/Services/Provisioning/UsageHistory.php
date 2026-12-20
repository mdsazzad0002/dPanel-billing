<?php

namespace App\Services\Provisioning;

use App\Enums\ServiceStatus;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceUsageDay;
use Carbon\CarbonImmutable;

/** dPanel only tells what is used now; this keeps one figure for each day, for the graph. */
class UsageHistory
{
    private const KEEP_DAYS = 400;

    private const SHOW_DAYS = 90;

    /** @param array{resources: list<array<string, mixed>>, sampled_at: string|null} $usage as DpanelClient::usage gives it */
    public function remember(Service $service, array $usage): void
    {
        $used = array_column($usage['resources'], 'used', 'key');
        $disk = $used['disk'] ?? null;
        $bandwidth = $used['bandwidth'] ?? null;
        if (! is_numeric($disk) && ! is_numeric($bandwidth)) {
            return;
        }
        // An old figure belongs to the day it was measured.
        $day = rescue(fn () => CarbonImmutable::parse($usage['sampled_at'] ?? 'now')->setTimezone(config('app.timezone')), now()->toImmutable(), report: false);
        ServiceUsageDay::query()->upsert([[
            'service_id' => $service->id,
            'day' => $day->toDateString(),
            'disk_mb' => is_numeric($disk) ? max(0, (int) round((float) $disk)) : null,
            'bandwidth_mb' => is_numeric($bandwidth) ? max(0, (int) round((float) $bandwidth)) : null,
        ]], ['service_id', 'day'], ['disk_mb', 'bandwidth_mb']);
    }

    /** Every account of a server with one question. Returns how many it wrote down. */
    public function rememberServer(Server $server): int
    {
        $all = (new DpanelClient($server))->usage();
        $services = $server->services()->whereIn('status', [ServiceStatus::Active, ServiceStatus::Suspended])->whereIn('external_id', array_keys($all))->get();
        $services->each(fn (Service $service) => $this->remember($service, $all[$service->external_id]));

        return $services->count();
    }

    /** @return list<array{day: string, disk: int|null, bandwidth: int|null}> in MB, oldest first */
    public function of(Service $service): array
    {
        return array_values(ServiceUsageDay::query()->where('service_id', $service->id)->where('day', '>=', now()->subDays(self::SHOW_DAYS)->toDateString())
            ->orderBy('day')->get()->map(fn (ServiceUsageDay $day) => ['day' => substr($day->day, 0, 10), 'disk' => $day->disk_mb, 'bandwidth' => $day->bandwidth_mb])->all());
    }

    public function forgetOld(): void
    {
        ServiceUsageDay::query()->where('day', '<', now()->subDays(self::KEEP_DAYS)->toDateString())->delete();
    }
}
