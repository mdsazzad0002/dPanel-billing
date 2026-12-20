<?php

namespace Tests\Feature\Domains;

use App\Enums\Availability;
use App\Models\RegistrarSetting;
use App\Services\Billing\BillingException;
use App\Services\Domains\AutomaticRegistrar;
use App\Services\Domains\Contact;
use App\Services\Domains\DynadotRegistrar;
use App\Services\Domains\ManualRegistrar;
use App\Services\Domains\NamecheapRegistrar;
use App\Services\Domains\NameComRegistrar;
use App\Services\Domains\RegistrarException;
use App\Services\Domains\RegistrarManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/** Namecheap, Name.com and Dynadot, with answers as their documentation shows them. */
class RegistrarApisTest extends DomainTestCase
{
    private const CONFIG = [
        'namecheap' => ['username' => 'acme-user', 'api_key' => 'KEY-abc123', 'client_ip' => '203.0.113.9'],
        'namecom' => ['username' => 'acme-user', 'api_token' => 'KEY-abc123'],
        'dynadot' => ['api_key' => 'KEY-abc123'],
    ];

    private function registrar(string $key, bool $isSandbox = true): AutomaticRegistrar
    {
        config(['billing.registrars' => [ManualRegistrar::class, NamecheapRegistrar::class, NameComRegistrar::class, DynadotRegistrar::class]]);
        RegistrarSetting::query()->updateOrCreate(['key' => $key], ['is_enabled' => true, 'is_sandbox' => $isSandbox, 'config' => self::CONFIG[$key]]);

        return app(RegistrarManager::class)->automatic($key) ?? $this->fail("{$key} is not there.");
    }

    /** @param array<string, string|int|callable> $answers by command; a number is an error number */
    private function namecheap(array $answers): NamecheapRegistrar
    {
        Http::fake(function (Request $request) use ($answers) {
            $command = substr((string) $request['Command'], strlen('namecheap.'));
            $answer = $answers[$command] ?? $this->fail("{$command} was called.");
            [$status, $errors, $body] = is_int($answer) ? ['ERROR', "<Error Number=\"{$answer}\">Bad KEY-abc123 for owner@example.test</Error>", ''] : ['OK', '', $answer];

            return Http::response("<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<ApiResponse Status=\"{$status}\" xmlns=\"http://api.namecheap.com/xml.response\"><Errors>{$errors}</Errors><CommandResponse Type=\"x\">{$body}</CommandResponse></ApiResponse>");
        });
        $registrar = $this->registrar('namecheap');
        assert($registrar instanceof NamecheapRegistrar);

        return $registrar;
    }

    private const NO_TRANSFERS = '<TransferGetListResult/>';

    private const INFO = '<DomainGetInfoResult Status="Ok" DomainName="example.com" IsOwner="true"><DomainDetails><CreatedDate>11/26/2025</CreatedDate><ExpiredDate>11/26/2027</ExpiredDate></DomainDetails>'
        .'<DnsDetails><Nameserver>NS1.demo.test</Nameserver><Nameserver>ns2.demo.test</Nameserver></DnsDetails></DomainGetInfoResult>';

    public function test_namecheap_search(): void
    {
        $found = $this->namecheap(['domains.check' => '<DomainCheckResult Domain="example.com" Available="false" IsPremiumName="false"/><DomainCheckResult Domain="EXAMPLE.net" Available="true" IsPremiumName="false"/><DomainCheckResult Domain="example.org" Available="true" IsPremiumName="true"/>'])
            ->check('example', ['com', 'net', 'org', 'info']);

        $this->assertSame(['com' => Availability::Taken, 'net' => Availability::Available, 'org' => Availability::Unknown, 'info' => Availability::Unknown], $found);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.sandbox.namecheap.com/xml.response' && $request['DomainList'] === 'example.com,example.net,example.org,example.info'
            && [$request['ApiUser'], $request['UserName'], $request['ApiKey'], $request['ClientIp']] === ['acme-user', 'acme-user', 'KEY-abc123', '203.0.113.9']);
    }

    public function test_namecheap_finds_a_domain(): void
    {
        $found = $this->namecheap(['domains.getInfo' => self::INFO, 'domains.getRegistrarLock' => '<DomainGetRegistrarLockResult Domain="example.com" RegistrarLockStatus="true"/>'])->find('example.com');

        $this->assertTrue($found?->isActive);
        $this->assertSame('2027-11-26', $found->expiresAt?->utc()->toDateString());
        $this->assertSame('2025-11-26', $found->registeredAt?->utc()->toDateString());
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $found->nameservers);
        $this->assertTrue($found->isLocked);
    }

    public function test_namecheap_a_domain_that_is_not_ours(): void
    {
        $this->assertNull($this->namecheap(['domains.getInfo' => 2019166, 'domains.transfer.getList' => self::NO_TRANSFERS])->find('example.com'));
    }

    public function test_namecheap_a_domain_shared_by_others_is_not_ours(): void
    {
        $this->assertNull($this->namecheap(['domains.getInfo' => str_replace('IsOwner="true"', 'IsOwner="false"', self::INFO), 'domains.transfer.getList' => self::NO_TRANSFERS])->find('example.com'));
    }

    public function test_namecheap_a_transfer_on_its_way(): void
    {
        $found = $this->namecheap(['domains.getInfo' => 2016166, 'domains.transfer.getList' => '<TransferGetListResult><Transfer DomainName="example.com" StatusID="5"/></TransferGetListResult>'])->find('example.com');

        $this->assertFalse($found?->isActive);
    }

    public function test_namecheap_registers_for_the_owner(): void
    {
        $this->namecheap(['domains.create' => '<DomainCreateResult Domain="example.com" Registered="true" DomainID="9"/>'])
            ->register('example.com', 2, ['ns1.demo.test', 'ns2.demo.test'], Contact::from($this->owner()));

        Http::assertSent(fn (Request $request) => $request['Years'] == 2 && $request['Nameservers'] === 'ns1.demo.test,ns2.demo.test'
            && [$request['RegistrantFirstName'], $request['AuxBillingLastName'], $request['TechPhone'], $request['AdminCountry'], $request['RegistrantStateProvince']] === ['Test', 'Person', '+880.1700000000', 'BD', 'N/A']
            && ! str_contains($request->url(), 'KEY-abc123'));
    }

    public function test_namecheap_the_other_changes(): void
    {
        $registrar = $this->namecheap([
            'domains.transfer.create' => '<DomainTransferCreateResult DomainName="example.com" TransferID="15"/>',
            'domains.renew' => '<DomainRenewResult DomainName="example.com" Renew="true"/>',
            'domains.dns.setCustom' => '<DomainDNSSetCustomResult Domain="example.com.bd" Updated="true"/>',
            'domains.setRegistrarLock' => '<DomainSetRegistrarLockResult Domain="example.com" IsSuccess="true"/>',
        ]);
        $registrar->transfer('example.com', 'S3cret', [], Contact::from($this->owner()));
        $registrar->renew('example.com', 3, CarbonImmutable::now());
        $registrar->setNameservers('example.com.bd', ['a.demo.test', 'b.demo.test']);
        $registrar->setLock('example.com', false);

        Http::assertSent(fn (Request $request) => ($request['EPPCode'] ?? null) === 'S3cret');
        Http::assertSent(fn (Request $request) => ($request['SLD'] ?? null) === 'example' && $request['TLD'] === 'com.bd');
        Http::assertSent(fn (Request $request) => ($request['LockAction'] ?? null) === 'UNLOCK');
        $this->expectException(BillingException::class);
        $registrar->authCode('example.com');
    }

    /** 2: what we asked is wrong. 3 and higher: something broke there, so it may have worked. */
    #[DataProvider('namecheapErrors')]
    public function test_namecheap_errors(int $number, bool $refused): void
    {
        $problem = $this->problem(fn () => $this->namecheap(['domains.renew' => $number])->renew('example.com', 1, CarbonImmutable::now()));

        $this->assertSame($refused, $problem->refused);
        $this->assertSafe($problem);
    }

    /** @return list<array{int, bool}> */
    public static function namecheapErrors(): array
    {
        return [[2528166, true], [1011150, true], [3031510, false], [4023271, false], [5050900, false]];
    }

    private const DOMAIN = ['domainName' => 'example.com', 'createDate' => '2025-11-26T00:00:00Z', 'expireDate' => '2027-11-26T00:00:00Z', 'locked' => true, 'nameservers' => ['NS1.demo.test', 'ns2.demo.test']];

    public function test_name_com_search(): void
    {
        $registrar = $this->registrar('namecom');
        Http::fake(['https://api.dev.name.com/core/v1/domains:checkAvailability' => Http::response(['results' => [
            ['domainName' => 'example.com', 'purchasable' => false], ['domainName' => 'example.net', 'purchasable' => true, 'premium' => false, 'purchaseType' => 'registration'],
            ['domainName' => 'example.org', 'purchasable' => true, 'premium' => true], ['domainName' => 'example.info', 'purchasable' => false, 'reason' => 'registry is in maintenance'],
        ]])]);

        $this->assertSame(['com' => Availability::Taken, 'net' => Availability::Available, 'org' => Availability::Unknown, 'info' => Availability::Unknown], $registrar->check('example', ['com', 'net', 'org', 'info']));
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('acme-user:KEY-abc123')) && $request['domainNames'][0] === 'example.com');
    }

    public function test_name_com_finds_registers_and_changes(): void
    {
        $registrar = $this->registrar('namecom', false);
        Http::fake(['https://api.name.com/core/v1/domains/example.com:getAuthCode' => Http::response(['authCode' => 'S3cret']), 'https://api.name.com/core/v1/*' => Http::response(self::DOMAIN)]);

        $found = $registrar->find('example.com');
        $this->assertTrue($found?->isActive);
        $this->assertTrue($found->isLocked);
        $this->assertSame('2027-11-26', $found->expiresAt?->utc()->toDateString());
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $found->nameservers);

        $registrar->register('example.com', 2, ['ns1.demo.test', 'ns2.demo.test'], Contact::from($this->owner()));
        $registrar->renew('example.com', 3, CarbonImmutable::now());
        $registrar->setLock('example.com', false);
        $this->assertSame('S3cret', $registrar->authCode('example.com'));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.name.com/core/v1/domains' && $request['years'] === 2 && $request['domain']['contacts']['registrant']['phone'] === '+8801700000000' && $request->hasHeader('X-Idempotency-Key'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), ':renew') && $request['years'] === 3);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['locked'] === false);
    }

    /** @param array<string, string>|null $transfer */
    #[DataProvider('nameComTransfers')]
    public function test_name_com_a_domain_that_is_not_there(?array $transfer, bool $isArriving): void
    {
        $registrar = $this->registrar('namecom');
        Http::fake(['*/domains/*' => Http::response(['message' => 'Not Found'], 404), '*/transfers/*' => $transfer === null ? Http::response(['message' => 'Not Found'], 404) : Http::response($transfer)]);

        $this->assertSame($isArriving, $registrar->find('example.com') !== null);
    }

    /** @return list<array{array<string, string>|null, bool}> */
    public static function nameComTransfers(): array
    {
        return [[null, false], [['status' => 'failed'], false], [['status' => 'pending_transfer'], true]];
    }

    /** @param array<string, string>|string $body */
    #[DataProvider('nameComErrors')]
    public function test_name_com_errors(array|string $body, int $http, bool $refused): void
    {
        $registrar = $this->registrar('namecom');
        Http::fake(['*' => Http::response($body, $http)]);
        $problem = $this->problem(fn () => $registrar->register('example.com', 1, [], Contact::from($this->owner())));

        $this->assertSame($refused, $problem->refused);
        $this->assertSafe($problem);
    }

    /** @return list<array{array<string, string>|string, int, bool}> */
    public static function nameComErrors(): array
    {
        return [[['message' => 'Bad phone +8801700000000 of owner@example.test'], 400, true], [['message' => 'Permission Denied', 'details' => 'KEY-abc123'], 403, true], [['message' => 'Slow down'], 429, false], [['message' => 'Oops'], 500, false], ['<html>', 404, false], ['[]', 200, false]];
    }

    /** @param array<string, array<mixed>> $answers by command */
    private function dynadot(array $answers): AutomaticRegistrar
    {
        Http::fake(function (Request $request) use ($answers) {
            $this->assertStringStartsWith('https://api-sandbox.dynadot.com/api3.json?key=KEY-abc123', $request->url());
            $answer = $answers[$request['command']] ?? $this->fail("{$request['command']} was called.");

            return Http::response(['AnyResponse' => $answer + ['ResponseCode' => 0, 'Status' => 'success']]);
        });

        return $this->registrar('dynadot');
    }

    private const REFUSED = ['ResponseCode' => -1, 'Status' => 'error', 'Error' => 'Bad KEY-abc123 for owner@example.test'];

    private const OURS = ['Name' => 'example.com', 'Expiration' => '1795651200000', 'Registration' => '1764115200000', 'Locked' => 'yes', 'NameServerSettings' => ['Type' => 'Name Servers', 'NameServers' => [['ServerId' => '1', 'ServerName' => 'ns1.demo.test'], ['ServerId' => '2', 'ServerName' => 'ns2.demo.test']]]];

    public function test_dynadot_asks_itself_about_one_name(): void
    {
        $this->assertSame(['com' => Availability::Available], $this->dynadot(['search' => ['SearchResults' => [['DomainName' => 'example.com', 'Available' => 'yes']]]])->check('example', ['com']));
    }

    public function test_dynadot_finds_a_domain(): void
    {
        $found = $this->dynadot(['domain_info' => ['DomainInfo' => self::OURS]])->find('example.com');

        $this->assertSame(1795651200, $found?->expiresAt?->getTimestamp());
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $found->nameservers);
        $this->assertTrue($found->isLocked);
    }

    public function test_dynadot_says_not_ours_only_when_the_list_agrees(): void
    {
        $this->assertNull($this->dynadot(['domain_info' => self::REFUSED, 'list_domain' => ['MainDomains' => [['Name' => 'other.com']]], 'get_transfer_status' => self::REFUSED])->find('example.com'));
    }

    public function test_dynadot_a_domain_in_the_list_is_never_bought_again(): void
    {
        $this->problem(fn () => $this->dynadot(['domain_info' => self::REFUSED, 'list_domain' => ['MainDomains' => [['Name' => 'example.com']]]])->find('example.com'));
    }

    public function test_dynadot_registers_with_a_contact_and_survives_bad_nameservers(): void
    {
        $this->dynadot(['create_contact' => ['CreateContactContent' => ['ContactId' => '77']], 'register' => [], 'set_ns' => self::REFUSED, 'add_ns' => []])
            ->register('example.com', 2, ['ns1.demo.test', 'ns2.demo.test'], Contact::from($this->owner()));

        Http::assertSent(fn (Request $request) => $request['command'] === 'register' && $request['duration'] == 2 && $request['registrant_contact'] === '77');
        Http::assertSent(fn (Request $request) => $request['command'] === 'add_ns' && $request['host'] === 'ns2.demo.test');
    }

    public function test_dynadot_renews_from_the_year_it_ends_in(): void
    {
        $this->dynadot(['renew' => []])->renew('example.com', 1, CarbonImmutable::parse('2027-11-26'));

        Http::assertSent(fn (Request $request) => $request['year'] == 2027);
    }

    public function test_dynadot_errors(): void
    {
        $problem = $this->problem(fn () => $this->dynadot(['renew' => self::REFUSED])->renew('example.com', 1, CarbonImmutable::now()));
        $this->assertTrue($problem->refused);
        $this->assertSafe($problem);
    }

    public function test_dynadot_busy_is_tried_again(): void
    {
        $this->assertFalse($this->problem(fn () => $this->dynadot(['renew' => ['Status' => 'system_busy']])->renew('example.com', 1, CarbonImmutable::now()))->refused);
    }

    #[DataProvider('keys')]
    public function test_a_lost_connection_tells_nothing_secret(string $key): void
    {
        $registrar = $this->registrar($key);
        Http::fake(fn (Request $request) => throw new ConnectionException('cURL error 28 for '.$request->url()));
        $problem = $this->problem(fn () => $registrar->test());

        $this->assertFalse($problem->refused);
        $this->assertSafe($problem);
    }

    #[DataProvider('keys')]
    public function test_without_credentials_nothing_is_sent(string $key): void
    {
        $registrar = $this->registrar($key);
        RegistrarSetting::query()->whereKey($key)->update(['config' => null]);

        $this->assertTrue($this->problem(fn () => $registrar->test())->refused);
        Http::assertNothingSent();
    }

    /** @return list<array{string}> */
    public static function keys(): array
    {
        return [['namecheap'], ['namecom'], ['dynadot']];
    }

    public function test_the_registries_are_asked_when_there_is_no_account(): void
    {
        Cache::forget('rdap.servers');
        Http::fake([
            'data.iana.org/*' => Http::response(['services' => [[['com', 'net', 'org'], ['http://old.test/', 'https://rdap.test/v1/']]]]),
            'rdap.test/v1/domain/taken.com' => Http::response(['ldhName' => 'TAKEN.COM']),
            'rdap.test/v1/domain/taken.net' => Http::response('', 404),
            'rdap.test/v1/domain/taken.org' => Http::response('', 503),
        ]);

        // .org does not answer and .com.bd has no server: then the nameservers decide.
        $this->assertSame(
            ['com' => Availability::Taken, 'net' => Availability::Available, 'org' => Availability::Taken, 'com.bd' => Availability::Taken],
            app(ManualRegistrar::class)->check('taken', ['com', 'net', 'org', 'com.bd']),
        );
    }

    private function problem(callable $call): RegistrarException
    {
        try {
            $call();
        } catch (RegistrarException $e) {
            return $e;
        }
        $this->fail('There was no RegistrarException.');
    }

    private function assertSafe(RegistrarException $problem): void
    {
        foreach (['KEY-abc123', 'owner@example', '1700000000', 'https://'] as $secret) {
            $this->assertStringNotContainsString($secret, $problem->getMessage());
        }
        $this->assertNull($problem->getPrevious());
    }
}
