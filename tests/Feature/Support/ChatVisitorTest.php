<?php

namespace Tests\Feature\Support;

use App\Models\Chat;
use App\Support\IpCountry;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class ChatVisitorTest extends BillingTestCase
{
    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; SM-A155F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        // A database of two nodes: 0.0.0.0/2 is Bangladesh, 64.0.0.0/2 the United States, the rest unknown.
        $folder = sys_get_temp_dir().'/geoip-'.getmypid();
        @mkdir($folder);
        $branch = fn (int $value): string => substr(pack('V', $value), 0, 3);
        file_put_contents("{$folder}/GeoIP.dat", $branch(1).$branch(16776960).$branch(16776960 + 21).$branch(16776960 + 225));
        config(['billing.geoip_path' => $folder]);
    }

    private function write(string $ip, string $message = 'Hi', string $agent = self::PHONE): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson(route('chat.store'), ['name' => 'Rahim', 'email' => 'rahim@example.com', 'message' => $message, 'referrer' => 'https://www.google.com/search?q=secret'], [
            'User-Agent' => $agent, 'Referer' => route('home').'/hosting?token=secret',
        ])->assertOk();
    }

    public function test_the_country_comes_from_the_file(): void
    {
        $this->assertSame(['BD', 'US', null, null, null, null], array_map(IpCountry::of(...), ['10.1.1.1', '100.1.1.1', '200.1.1.1', '2001:db8::1', 'nonsense', null]));
        config(['billing.geoip_path' => '/nowhere']);
        $this->assertNull(IpCountry::of('10.1.1.1'));
    }

    public function test_staff_sees_where_a_visitor_is_and_the_visitor_does_not(): void
    {
        $this->write('10.1.1.1');
        $chat = Chat::query()->sole();
        $this->assertSame(['10.1.1.1', 'BD', 'mobile', 'Chrome', 'Android', '/hosting', 'www.google.com'], array_values($chat->only(['ip', 'country', 'device', 'browser', 'platform', 'page', 'referrer'])));

        $this->actingAs($this->admin)->get(route('admin.chats.show', $chat))->assertInertia(fn (Assert $page) => $page
            ->where('chat.ip', '10.1.1.1')->where('chat.country', 'BD')->where('chats.0.country', 'BD')->where('chat.same_ip', 0));
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Mine'])->assertJsonMissingPath('chat.ip');
    }

    public function test_the_address_is_the_one_of_the_last_message(): void
    {
        $this->actingAs($this->client);
        $this->write('10.1.1.1');
        $this->write('100.1.1.1');

        $this->assertSame(['100.1.1.1', 'US'], array_values(Chat::query()->sole()->only(['ip', 'country'])));
    }

    public function test_the_report_counts_by_country_and_address(): void
    {
        $this->write('10.1.1.1');
        $this->write('10.1.1.1');
        $this->write('100.1.1.1', agent: 'Mozilla/5.0 (Windows NT 10.0) Gecko/20100101 Firefox/130.0');
        Chat::query()->oldest('id')->firstOrFail()->forceFill(['created_at' => now()->subDays(20)])->save();
        $chat = Chat::query()->latest('id')->firstOrFail();
        $this->travel(90)->seconds();
        $this->actingAs($this->admin)->post(route('admin.chats.reply', $chat), ['message' => 'Hello']);

        $this->get(route('admin.chats.report'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/chats/Report')
            ->where('days', 30)->has('report.days', 30)->where('report.total', 3)->where('report.visitors', 3)->where('report.countries_count', 2)
            ->where('report.answered', 1)->where('report.only_ai', 0)->where('report.median_wait', 90)
            ->where('report.countries', [['name' => 'BD', 'chats' => 2], ['name' => 'US', 'chats' => 1]])
            ->where('report.addresses.0.ip', '10.1.1.1')->where('report.addresses.0.chats', 2)
            ->where('report.devices.0', ['name' => 'mobile', 'chats' => 2]));
        $this->get(route('admin.chats.report', ['days' => 7]))->assertInertia(fn (Assert $page) => $page->where('report.total', 2)->has('report.days', 7));

        $this->actingAs($this->client)->get(route('admin.chats.report'))->assertForbidden();
    }

    public function test_addresses_are_forgotten_after_a_year(): void
    {
        $this->write('10.1.1.1');
        $this->travel(Chat::KEEP_IP_DAYS + 1)->days();
        $this->travelTo(now()->startOfDay());
        Artisan::call('schedule:test', ['--name' => 'forget-chat-addresses']);

        $this->assertSame([null, 'BD'], array_values(Chat::query()->sole()->only(['ip', 'country'])));
    }
}
