<?php

namespace App\Services\Domains;

use App\Enums\Availability;
use App\Services\Billing\BillingException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use SensitiveParameter;
use SimpleXMLElement;
use Throwable;

/** https://www.namecheap.com/support/api/methods/ */
class NamecheapRegistrar extends ApiRegistrar
{
    /** "Domain not found" and "not associated with your account". */
    private const NOT_OURS = ['2019166', '2016166'];

    public function key(): string
    {
        return 'namecheap';
    }

    public function name(): string
    {
        return 'Namecheap';
    }

    public function fields(): array
    {
        return [
            ['name' => 'username', 'label' => 'Username', 'type' => 'text', 'help' => 'The name you log in with at Namecheap. The sandbox has its own account, at sandbox.namecheap.com.'],
            ['name' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'help' => 'Profile > Tools > Business & Dev Tools > Namecheap API Access.'],
            ['name' => 'client_ip', 'label' => 'IP address of this server', 'type' => 'text', 'help' => 'The public IPv4 address that this server goes out with. Add the same one to "Whitelisted IPs" at Namecheap.'],
        ];
    }

    public function check(string $label, array $tlds): array
    {
        if ($tlds === []) {
            return [];
        }
        $answer = $this->call('domains.check', ['DomainList' => implode(',', array_map(fn (string $tld) => "{$label}.{$tld}", $tlds))], self::SEARCH_SECONDS);

        $found = array_fill_keys($tlds, Availability::Unknown);
        foreach ($answer->DomainCheckResult as $result) {
            $tld = substr(strtolower((string) $result['Domain']), strlen($label) + 1);
            // A premium name costs more than our price for the ending.
            if (isset($found[$tld]) && ! $this->isTrue($result['IsPremiumName'])) {
                $found[$tld] = match (strtolower((string) $result['Available'])) {
                    'true' => Availability::Available,
                    'false' => Availability::Taken,
                    default => Availability::Unknown,
                };
            }
        }

        return $found;
    }

    public function test(): void
    {
        $this->call('domains.getList', ['PageSize' => 10], self::SEARCH_SECONDS);
    }

    public function find(string $name): ?RegistrarDomain
    {
        $answer = $this->call('domains.getInfo', ['DomainName' => $name], self::READ_SECONDS, self::NOT_OURS);
        $info = $answer?->DomainGetInfoResult;
        if ($answer !== null && (string) ($info['DomainName'] ?? '') === '') {
            throw $this->unusable('domains.getInfo', 200);
        }
        // It also answers for domains of others that are shared with us.
        if ($info === null || ! $this->isTrue($info['IsOwner'])) {
            return $this->isArriving($name) ? new RegistrarDomain(false, null) : null;
        }
        $nameservers = [];
        foreach ($info->DnsDetails->Nameserver ?? [] as $server) {
            $nameservers[] = (string) $server;
        }

        return new RegistrarDomain(
            in_array(strtolower((string) $info['Status']), ['ok', 'locked', 'expired'], true),
            $this->date($info->DomainDetails->ExpiredDate ?? null),
            Nameservers::clean($nameservers),
            $this->isLocked($name),
            $this->date($info->DomainDetails->CreatedDate ?? null),
        );
    }

    public function register(string $name, int $years, array $nameservers, Contact $owner): void
    {
        [$first, $last] = $this->names($owner);
        [$address, $more] = $this->address($owner);
        $contact = [
            'FirstName' => $first,
            'LastName' => $last,
            'OrganizationName' => $owner->company ?? '',
            'Address1' => $address,
            'Address2' => $more,
            'City' => $owner->city,
            'StateProvince' => $owner->state ?? 'N/A',
            'PostalCode' => $owner->postcode ?: '00000',
            'Country' => $owner->country,
            'Phone' => "+{$owner->phone->countryCode}.{$owner->phone->number}",
            'EmailAddress' => $owner->email,
        ];
        $params = ['DomainName' => $name, 'Years' => $years, 'Nameservers' => implode(',', $nameservers), 'AddFreeWhoisguard' => 'yes', 'WGEnabled' => 'yes'];
        foreach (['Registrant', 'Tech', 'Admin', 'AuxBilling'] as $role) {
            foreach (array_filter($contact, fn (string $value) => $value !== '') as $key => $value) {
                $params[$role.$key] = $value;
            }
        }

        $this->change('domains.create', $params, 'DomainCreateResult', 'Registered', array_values($contact));
    }

    public function transfer(string $name, #[SensitiveParameter] string $authCode, array $nameservers, Contact $owner): void
    {
        $this->change('domains.transfer.create', ['DomainName' => $name, 'Years' => 1, 'EPPCode' => $authCode], 'DomainTransferCreateResult', 'TransferID', [$authCode]);
    }

    public function renew(string $name, int $years, CarbonImmutable $expiresAt): void
    {
        $this->change('domains.renew', ['DomainName' => $name, 'Years' => $years], 'DomainRenewResult', 'Renew');
    }

    public function setNameservers(string $name, array $nameservers): void
    {
        [$label, $tld] = explode('.', $name, 2);
        $this->change('domains.dns.setCustom', ['SLD' => $label, 'TLD' => $tld, 'Nameservers' => implode(',', $nameservers)], 'DomainDNSSetCustomResult', 'Updated');
    }

    public function setLock(string $name, bool $locked): void
    {
        $this->change('domains.setRegistrarLock', ['DomainName' => $name, 'LockAction' => $locked ? 'LOCK' : 'UNLOCK'], 'DomainSetRegistrarLockResult', 'IsSuccess');
    }

    public function authCode(string $name): string
    {
        // Their API has no call for it; the staff find it in the account.
        throw new BillingException(__('We have to look up the transfer code of this domain by hand. Open a ticket and we send it to you.'));
    }

    /** A transfer is not in the list of domains until it is done. */
    private function isArriving(string $name): bool
    {
        $answer = $this->call('domains.transfer.getList', ['ListType' => 'INPROGRESS', 'SearchTerm' => $name], self::READ_SECONDS);
        foreach ($answer->TransferGetListResult->Transfer ?? [] as $transfer) {
            if (strcasecmp((string) ($transfer['DomainName'] ?? $transfer['Domainname']), $name) === 0) {
                return true;
            }
        }

        return false;
    }

    /** Null when they do not say: the rest of the domain is still right. */
    private function isLocked(string $name): ?bool
    {
        try {
            $status = strtolower((string) $this->call('domains.getRegistrarLock', ['DomainName' => $name], self::READ_SECONDS)->DomainGetRegistrarLockResult['RegistrarLockStatus']);
        } catch (RegistrarException) {
            return null;
        }

        return ['true' => true, 'false' => false][$status] ?? null;
    }

    /**
     * @param  array<string, string|int>  $params
     * @param  string  $result  the element with the outcome
     * @param  string  $proof  its attribute that is `true` or a number when it worked
     * @param  list<string>  $private
     */
    private function change(string $command, #[SensitiveParameter] array $params, string $result, string $proof, #[SensitiveParameter] array $private = []): void
    {
        $value = strtolower((string) ($this->call($command, $params, self::CHANGE_SECONDS, [], $private)->{$result}[$proof] ?? ''));
        if ($value === 'false') {
            throw $this->problem($command, 'it was not done', false, $private);
        }
        if ($value !== 'true' && ! (ctype_digit($value) && (int) $value > 0)) {
            throw $this->unusable($command, 200);
        }
    }

    /**
     * @param  array<string, string|int>  $params
     * @param  list<string>  $none  error numbers that are the answer "there is none"
     * @param  list<string>  $private
     * @return ($none is array{} ? SimpleXMLElement : SimpleXMLElement|null)
     */
    private function call(string $command, #[SensitiveParameter] array $params, int $seconds, array $none = [], #[SensitiveParameter] array $private = []): ?SimpleXMLElement
    {
        $setting = $this->setting();
        $account = ['ApiUser' => $setting->value('username'), 'ApiKey' => $setting->value('api_key'), 'UserName' => $setting->value('username'), 'ClientIp' => $setting->value('client_ip')];
        $url = $setting->is_sandbox ? 'https://api.sandbox.namecheap.com/xml.response' : 'https://api.namecheap.com/xml.response';
        // In the body, so that the key is in no address.
        $response = $this->send(fn (PendingRequest $http) => $http->asForm()->post($url, [...$account, 'Command' => "namecheap.{$command}", ...$params]), $command, $seconds);

        try {
            $xml = new SimpleXMLElement(trim($response->body()), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } catch (Throwable) {
            throw $this->unusable($command, $response->status());
        }
        if (strtoupper((string) $xml['Status']) === 'OK' && $response->successful() && isset($xml->CommandResponse)) {
            return $xml->CommandResponse;
        }

        $numbers = $messages = [];
        foreach ($xml->Errors->Error ?? [] as $error) {
            $numbers[] = (string) $error['Number'];
            $messages[] = trim((string) $error);
        }
        if ($numbers === []) {
            throw $this->unusable($command, $response->status());
        }
        if (array_diff($numbers, $none) === []) {
            return null;
        }
        // 1 and 2 are about what we asked; with 3 and higher something broke on their side, and it may have worked.
        $refused = $response->status() < 500 && array_filter($numbers, fn (string $number) => preg_match('/^[12]/', $number) !== 1) === [];
        throw $this->problem($command, implode(' ', $messages), $refused, [...array_values($account), ...$private]);
    }

    private function isTrue(?SimpleXMLElement $value): bool
    {
        return strtolower((string) $value) === 'true';
    }

    /** They write 11/26/2027. */
    private function date(?SimpleXMLElement $value): ?CarbonImmutable
    {
        return preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})\b~', trim((string) $value), $part) === 1 && checkdate((int) $part[1], (int) $part[2], (int) $part[3])
            ? CarbonImmutable::create((int) $part[3], (int) $part[1], (int) $part[2], 0, 0, 0, 'UTC')->setTimezone(date_default_timezone_get())
            : null;
    }
}
