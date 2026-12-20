<?php

namespace App\Console\Commands;

use App\Enums\ServerType;
use App\Models\Server;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\UsageHistory;
use Illuminate\Console\Command;

class RecordUsageCommand extends Command
{
    protected $signature = 'billing:record-usage';

    protected $description = 'Write down what hosting uses today, for the graphs';

    public function handle(UsageHistory $history): int
    {
        $count = 0;
        foreach (Server::query()->where('is_active', true)->where('type', ServerType::Dpanel)->get() as $server) {
            try {
                $count += $history->rememberServer($server);
            } catch (ProvisioningException $e) {
                // The monitor reports a server that is down.
                $this->warn("{$server->name}: {$e->getMessage()}");
            }
        }
        $history->forgetOld();
        $this->info("Wrote down {$count} account(s).");

        return self::SUCCESS;
    }
}
