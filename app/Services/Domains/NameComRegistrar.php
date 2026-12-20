<?php

namespace App\Services\Domains;

use App\Enums\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use SensitiveParameter;
use Throwable;

/** The Core API of name.com. https://docs.name.com/ */
class NameComRegistrar extends ApiRegistrar
{
    /** The others may still go on. */
    private const ENDED_TRANSFERS = ['canceled', 'canceled_pending_refund', 'completed', 'failed', 'rejected'];

    public function key(): string
    {
        return 'namecom';
    }

    public function name(): string
    {
        return 'Name.com';
    }

    public function fields(): array
    {
        return [
            ['name' => 'username', 'label' => 'API username', 'type' => 'text', 'help' => 'In test mode it ends with -test.'],
            ['name' => 'api_token', 'label' => 'API token', 'type' => 'secret', 'help' => 'Account Settings > API Tokens. Test mode has a token of its own. With two-step login, also turn on "name.com API Access" under Security.'],
        ];
    }

    public function check(string $label, array $tlds): array
    {
        if ($tlds === []) {
            return [];
        }
        $answer = $this->call('POST', 'domains:checkAvailability', ['domainNames' => array_map(fn (string $tld) => "{$label}.{$tld}", $tlds), 'purchaseType' => 'registration'], self::SEARCH_SECONDS);

        $found = array_fill_keys($tlds, Availability::Unknown);
        foreach (is_array($answer['results'] ?? null) ? $answer['results'] : throw $this->unusable('domains:checkAvailability', 200) as $result) {
            $tld = substr(strtolower((string) ($result['domainName'] ?? '')), strlen($label) + 1);
            if (! isset($found[$tld])) {
                continue;
            }
            $found[$tld] = match (true) {
                // A premium name costs more than our price for the ending.
                ($result['premium'] ?? false) === true => Availability::Unknown,
                ($result['purchasable'] ?? null) === true => Availability::Available,
                // With a reason it is not about the name, such as a registry that is down.
                ($result['purchasable'] ?? null) === false && blank($result['reason'] ?? null) => Availability::Taken,
                default => Availability::Unknown,
            };
        }

        return $found;
    }

    public function test(): void
    {
        $this->call('GET', 'hello', [], self::SEARCH_SECONDS);
    }

    public function find(string $name): ?RegistrarDomain
    {
        $domain = $this->call('GET', "domains/{$name}", [], self::READ_SECONDS, true);
        if ($domain === null) {
            $transfer = $this->call('GET', "transfers/{$name}", [], self::READ_SECONDS, true);

            return $transfer === null || in_array($transfer['status'] ?? '', self::ENDED_TRANSFERS, true) ? null : new RegistrarDomain(false, null);
        }
        if (strcasecmp((string) ($domain['domainName'] ?? ''), $name) !== 0) {
            throw $this->unusable('domains', 200);
        }

        return new RegistrarDomain(
            true,
            $this->time($domain['expireDate'] ?? null),
            Nameservers::clean((array) ($domain['nameservers'] ?? [])),
            is_bool($domain['locked'] ?? null) ? $domain['locked'] : null,
            $this->time($domain['createDate'] ?? null),
        );
    }

    public function register(string $name, int $years, array $nameservers, Contact $owner): void
    {
        $this->change('POST', 'domains', [
            'domain' => ['domainName' => $name, 'nameservers' => $nameservers, 'contacts' => $this->contacts($owner), 'privacyEnabled' => true, 'autorenewEnabled' => false],
            'purchaseType' => 'registration',
            'years' => $years,
        ], "register {$name} {$years}");
    }

    public function transfer(string $name, #[SensitiveParameter] string $authCode, array $nameservers, Contact $owner): void
    {
        $this->change('POST', 'transfers', ['domainName' => $name, 'authCode' => $authCode, 'contacts' => $this->contacts($owner)], "transfer {$name}");
    }

    public function renew(string $name, int $years, CarbonImmutable $expiresAt): void
    {
        $this->change('POST', "domains/{$name}:renew", ['years' => $years], "renew {$name} {$years} {$expiresAt->getTimestamp()}");
    }

    public function setNameservers(string $name, array $nameservers): void
    {
        $this->change('POST', "domains/{$name}:setNameservers", ['nameservers' => $nameservers]);
    }

    public function setLock(string $name, bool $locked): void
    {
        $this->change('PATCH', "domains/{$name}", ['locked' => $locked]);
    }

    public function authCode(string $name): string
    {
        $code = $this->call('GET', "domains/{$name}:getAuthCode", [], self::CHANGE_SECONDS)['authCode'] ?? null;

        return is_string($code) && $code !== '' ? $code : throw new RegistrarException('Name.com gave no transfer code for this domain.');
    }

    /** @return array<string, array<string, string>> */
    private function contacts(Contact $owner): array
    {
        [$first, $last] = $this->names($owner);
        [$address, $more] = $this->address($owner);
        $contact = array_filter([
            'firstName' => $first,
            'lastName' => $last,
            'companyName' => $owner->company ?? '',
            'address1' => $address,
            'address2' => $more,
            'city' => $owner->city,
            'state' => $owner->state ?? 'N/A',
            'zip' => $owner->postcode ?: '00000',
            'country' => $owner->country,
            'email' => $owner->email,
            'phone' => "+{$owner->phone->countryCode}{$owner->phone->number}",
        ], fn (string $value) => $value !== '');

        return ['registrant' => $contact, 'admin' => $contact, 'tech' => $contact, 'billing' => $contact];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  string|null  $once  the same within an hour is done only once
     */
    private function change(string $method, string $path, #[SensitiveParameter] array $body, ?string $once = null): void
    {
        if ($this->call($method, $path, $body, self::CHANGE_SECONDS, false, $once === null ? [] : ['X-Idempotency-Key' => hash('sha256', $once.now()->format(' YmdH'))]) === []) {
            throw $this->unusable($this->action($path), 200);
        }
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return ($mayBeNone is true ? array<mixed>|null : array<mixed>)
     */
    private function call(string $method, string $path, #[SensitiveParameter] array $body, int $seconds, bool $mayBeNone = false, array $headers = []): ?array
    {
        $setting = $this->setting();
        $url = ($setting->is_sandbox ? 'https://api.dev.name.com' : 'https://api.name.com').'/core/v1/'.$path;
        $response = $this->send(fn (PendingRequest $http) => $http->withBasicAuth($setting->value('username'), $setting->value('api_token'))->withHeaders($headers)
            ->send($method, $url, $method === 'GET' ? [] : ['json' => $body]), $this->action($path), $seconds);

        $answer = $response->json();
        if (is_array($answer) && $response->successful()) {
            return $answer;
        }
        $message = is_array($answer) ? $answer['message'] ?? null : null;
        if (! is_string($message)) {
            throw $this->unusable($this->action($path), $response->status());
        }
        if ($mayBeNone && $response->status() === 404) {
            return null;
        }
        $details = $answer['details'] ?? null;
        $private = [$setting->value('username'), $setting->value('api_token')];
        array_walk_recursive($body, function (mixed $value, string|int $key) use (&$private): void {
            if (is_string($value) && ! in_array($key, ['domainName', 'purchaseType'], true)) {
                $private[] = $value;
            }
        });
        throw $this->problem($this->action($path), trim($message.' '.(is_string($details) ? $details : '')), $response->clientError() && ! in_array($response->status(), [408, 409, 429], true), $private);
    }

    private function action(string $path): string
    {
        return (string) preg_replace('~/[^:]+~', '', $path);
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->setTimezone(date_default_timezone_get()) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
