<?php

namespace App\Services\Domains;

use App\Enums\Availability;
use App\Services\Billing\BillingException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use SensitiveParameter;

/**
 * API 3 of Dynadot. https://www.dynadot.com/domain/api-commands
 * Their newer RESTful API is still a beta that they advise against for real use.
 */
class DynadotRegistrar extends ApiRegistrar
{
    /** Their own words for "try again"; everything else is a no. */
    private const TRY_AGAIN = '/busy|offline|timeout|timed out|try again|processing|internal|system error|over.?quota|too many/i';

    /** An account with more domains than this many pages needs another way to look. */
    private const PAGES = 2;

    private const PAGE_SIZE = 500;

    /** Names without a registry that answers; a normal account may ask for one at a time. */
    private const MOST_SEARCHES = 4;

    public function __construct(RegistrarManager $registrars, private readonly Rdap $rdap)
    {
        parent::__construct($registrars);
    }

    public function key(): string
    {
        return 'dynadot';
    }

    public function name(): string
    {
        return 'Dynadot';
    }

    public function fields(): array
    {
        return [
            ['name' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'help' => 'Tools > API. Add the IP address of this server there too. Test mode has a key of its own.'],
        ];
    }

    /** One name is asked here; for a list the registries are faster, and the order asks again. */
    public function check(string $label, array $tlds): array
    {
        $names = array_combine($tlds, array_map(fn (string $tld) => "{$label}.{$tld}", $tlds));
        $known = count($names) > 1 ? $this->rdap->check(array_values($names)) : [];

        $found = [];
        $searches = 0;
        foreach ($names as $tld => $name) {
            $found[$tld] = $known[$name] ?? ($searches++ < self::MOST_SEARCHES ? $this->search($name) : Availability::Unknown);
        }

        return $found;
    }

    public function test(): void
    {
        $this->call('account_info', [], self::SEARCH_SECONDS);
    }

    public function find(string $name): ?RegistrarDomain
    {
        try {
            $info = $this->call('domain_info', ['domain' => $name], self::READ_SECONDS)['DomainInfo'] ?? null;
        } catch (RegistrarException $e) {
            // They do not say in a fixed way that it is not ours, and guessing could buy it twice.
            if (! $e->refused || $this->isInAccount($name)) {
                throw $e;
            }

            return $this->isArriving($name) ? new RegistrarDomain(false, null) : null;
        }
        if (! is_array($info) || strcasecmp((string) ($info['Name'] ?? ''), $name) !== 0) {
            throw $this->unusable('domain_info', 200);
        }
        $servers = array_filter(Arr::flatten((array) ($info['NameServerSettings'] ?? [])), fn (mixed $value) => is_string($value) && preg_match(Nameservers::PATTERN, strtolower($value)) === 1);

        return new RegistrarDomain(
            true,
            $this->time($info['Expiration'] ?? null),
            Nameservers::clean(array_values($servers)),
            ['yes' => true, 'no' => false][strtolower((string) ($info['Locked'] ?? ''))] ?? null,
            $this->time($info['Registration'] ?? null),
        );
    }

    public function register(string $name, int $years, array $nameservers, Contact $owner): void
    {
        $this->call('register', ['domain' => $name, 'duration' => $years, ...$this->owner($owner)], self::CHANGE_SECONDS);
        try {
            $this->setNameservers($name, $nameservers);
        } catch (RegistrarException $e) {
            // It is bought, so this must not look like a registration that failed. The customer sees the nameservers it has.
            report($e);
        }
    }

    public function transfer(string $name, #[SensitiveParameter] string $authCode, array $nameservers, Contact $owner): void
    {
        $this->call('transfer', ['domain' => $name, 'auth' => $authCode, 'name_servers' => implode(',', $nameservers), ...$this->owner($owner)], self::CHANGE_SECONDS);
    }

    public function renew(string $name, int $years, CarbonImmutable $expiresAt): void
    {
        // With the year it ends in now, a repeat cannot add more.
        $this->call('renew', ['domain' => $name, 'duration' => $years, 'year' => $expiresAt->utc()->year], self::CHANGE_SECONDS);
    }

    public function setNameservers(string $name, array $nameservers): void
    {
        $servers = [];
        foreach ($nameservers as $i => $host) {
            $servers["ns{$i}"] = $host;
        }
        try {
            $this->call('set_ns', ['domain' => $name, ...$servers], self::READ_SECONDS);
        } catch (RegistrarException $e) {
            if (! $e->refused) {
                throw $e;
            }
            // They must be in the account before a domain can use them.
            foreach ($nameservers as $host) {
                rescue(fn () => $this->call('add_ns', ['host' => $host], self::READ_SECONDS), report: false);
            }
            $this->call('set_ns', ['domain' => $name, ...$servers], self::READ_SECONDS);
        }
    }

    public function setLock(string $name, bool $locked): void
    {
        if (! $locked) {
            // Their API can only lock.
            throw new BillingException(__('We have to unlock this domain by hand. Open a ticket and we do it for you.'));
        }
        $this->call('lock_domain', ['domain' => $name], self::CHANGE_SECONDS);
    }

    public function authCode(string $name): string
    {
        $code = $this->call('get_transfer_auth_code', ['domain' => $name], self::CHANGE_SECONDS)['AuthCode'] ?? null;

        return is_string($code) && $code !== '' ? $code : throw new RegistrarException('Dynadot gave no transfer code for this domain.');
    }

    private function search(string $name): Availability
    {
        $result = $this->call('search', ['domain0' => $name], self::READ_SECONDS)['SearchResults'][0] ?? null;

        return match (is_array($result) ? strtolower((string) ($result['Available'] ?? '')) : '') {
            'yes' => Availability::Available,
            'no' => Availability::Taken,
            default => Availability::Unknown,
        };
    }

    private function isInAccount(string $name): bool
    {
        for ($page = 1; $page <= self::PAGES; $page++) {
            $domains = $this->call('list_domain', ['count_per_page' => self::PAGE_SIZE, 'page_index' => $page], self::READ_SECONDS)['MainDomains'] ?? [];
            if (! is_array($domains)) {
                throw $this->unusable('list_domain', 200);
            }
            foreach ($domains as $domain) {
                if (strcasecmp((string) (is_array($domain) ? $domain['Name'] ?? '' : ''), $name) === 0) {
                    return true;
                }
            }
            if (count($domains) < self::PAGE_SIZE) {
                return false;
            }
        }
        throw new RegistrarException('There are too many domains in the account at Dynadot to see if this one is in it.');
    }

    private function isArriving(string $name): bool
    {
        try {
            $transfers = $this->call('get_transfer_status', ['domain' => $name, 'transfer_type' => 'in'], self::READ_SECONDS)['TransferList'] ?? [];
        } catch (RegistrarException $e) {
            return $e->refused ? false : throw $e;
        }

        return collect(is_array($transfers) ? $transfers : [])->contains(fn (mixed $transfer) => is_array($transfer)
            && preg_match('/cancel|complete|fail|reject|refund/i', (string) ($transfer['TransferStatus'] ?? 'cancel')) !== 1);
    }

    /** @return array<string, string> */
    private function owner(Contact $owner): array
    {
        [$address, $more] = $this->address($owner);
        $answer = $this->call('create_contact', array_filter([
            'name' => $owner->name,
            'organization' => $owner->company ?? '',
            'email' => $owner->email,
            'phonecc' => $owner->phone->countryCode,
            'phonenum' => $owner->phone->number,
            'address1' => $address,
            'address2' => $more,
            'city' => $owner->city,
            'state' => $owner->state ?? '',
            'zip' => $owner->postcode ?: '00000',
            'country' => $owner->country,
        ], fn (string $value) => $value !== ''), self::READ_SECONDS);
        $id = $answer['CreateContactContent']['ContactId'] ?? $answer['ContactId'] ?? null;
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            throw $this->unusable('create_contact', 200);
        }

        return array_fill_keys(['registrant_contact', 'admin_contact', 'technical_contact', 'billing_contact'], (string) $id);
    }

    /**
     * @param  array<string, string|int>  $params
     * @return array<mixed>
     */
    private function call(string $command, #[SensitiveParameter] array $params, int $seconds): array
    {
        $setting = $this->setting();
        $key = $setting->value('api_key');
        $url = $setting->is_sandbox ? 'https://api-sandbox.dynadot.com/api3.json' : 'https://api.dynadot.com/api3.json';
        $response = $this->send(fn (PendingRequest $http) => $http->get($url, ['key' => $key, 'command' => $command, ...$params]), $command, $seconds);

        // {"RegisterResponse": {"ResponseCode": 0, "Status": "success", ...}}
        $answer = $response->json();
        $answer = is_array($answer) ? reset($answer) : null;
        $code = is_array($answer) ? (string) ($answer['ResponseCode'] ?? $answer['SuccessCode'] ?? '') : '';
        if (! is_array($answer) || $code === '' || ! $response->successful()) {
            throw $this->unusable($command, $response->status());
        }
        $status = (string) ($answer['Status'] ?? 'success');
        // A failed job can come with the code 0.
        if ($code === '0' && in_array(strtolower($status), ['success', 'order created'], true)) {
            return $answer;
        }
        $error = trim($status.' '.(is_string($answer['Error'] ?? null) ? $answer['Error'] : ''));
        throw $this->problem($command, $error, preg_match(self::TRY_AGAIN, $error) !== 1, [$key, ...array_values(Arr::except($params, ['domain', 'duration', 'year', 'host']))]);
    }

    /** Milliseconds since 1970. */
    private function time(mixed $value): ?CarbonImmutable
    {
        return is_numeric($value) && (int) $value > 0 ? CarbonImmutable::createFromTimestampMs((int) $value, date_default_timezone_get())->startOfSecond() : null;
    }
}
