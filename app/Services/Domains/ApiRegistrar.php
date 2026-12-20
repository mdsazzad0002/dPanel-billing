<?php

namespace App\Services\Domains;

use App\Models\RegistrarSetting;
use Closure;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SensitiveParameter;

/** What the registrars with an API have in common. */
abstract class ApiRegistrar implements AutomaticRegistrar
{
    use HidesPrivateData;

    /** These want facts about the owner that we do not ask for, such as a passport or company number. Also for com.au, co.uk and so on. */
    private const NOT_SOLD = [
        'ca', 'cn', 'de', 'es', 'eu', 'fr', 'it', 'nl', 'nz', 'ru', 'su', 'uk', 'us', 'au', 'asia', 'br',
        'ar', 'cl', 'dk', 'fi', 'hk', 'hu', 'ie', 'jp', 'kr', 'lt', 'my', 'no', 'pt', 'ro', 're', 'se', 'sg', 'tw', 'vn', 'za',
        'aero', 'bank', 'cat', 'coop', 'insurance', 'jobs', 'law', 'museum', 'ngo', 'nyc', 'ong', 'pro', 'tel', 'travel', 'xxx',
    ];

    // A whole registration, with the looks before and after it, must stay below
    // the 75 seconds of FulfilDomainOrder.
    protected const READ_SECONDS = 5;

    protected const CHANGE_SECONDS = 24;

    protected const SEARCH_SECONDS = 10;

    public function __construct(private readonly RegistrarManager $registrars) {}

    public function canSell(string $tld): bool
    {
        return ! in_array(Str::afterLast(strtolower($tld), '.'), self::NOT_SOLD, true);
    }

    protected function setting(): RegistrarSetting
    {
        $setting = $this->registrars->setting($this->key());
        foreach ($this->fields() as $field) {
            if ($setting->value($field['name']) === '') {
                throw new RegistrarException("The account details of {$this->name()} are not complete.", true);
            }
        }

        return $setting;
    }

    /** @param Closure(PendingRequest): Response $request */
    protected function send(Closure $request, string $action, int $seconds): Response
    {
        try {
            return $request(Http::acceptJson()->withoutRedirecting()->connectTimeout(min(5, $seconds))->timeout($seconds));
        } catch (HttpClientException|TransferException) {
            // Its message can hold the URL, and so the API key.
            throw new RegistrarException("No answer from {$this->name()} ({$action}).");
        }
    }

    /** @param array<mixed> $private what we sent and nobody may see */
    protected function problem(string $action, string $error, bool $refused, #[SensitiveParameter] array $private): RegistrarException
    {
        return new RegistrarException("{$this->name()} gave an error ({$action}): ".$this->hide($error === '' ? 'no reason given' : $error, $private), $refused);
    }

    protected function unusable(string $action, int $status): RegistrarException
    {
        return new RegistrarException("{$this->name()} gave no usable answer ({$action}, HTTP {$status}).");
    }

    /** @return array{string, string} the first and the last name; they want both */
    protected function names(Contact $owner): array
    {
        $name = Str::squish($owner->name);

        return str_contains($name, ' ') ? [Str::beforeLast($name, ' '), Str::afterLast($name, ' ')] : [$name, $name];
    }

    /** @return array{string, string} two lines of at most 60 characters */
    protected function address(Contact $owner): array
    {
        $lines = explode("\n", wordwrap(Str::squish($owner->address), 60, "\n", true), 2);

        return [$lines[0], Str::limit(str_replace("\n", ' ', $lines[1] ?? ''), 60, '')];
    }
}
