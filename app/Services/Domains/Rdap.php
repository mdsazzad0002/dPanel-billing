<?php

namespace App\Services\Domains;

use App\Enums\Availability;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Asks the registries themselves if a name exists, without an account (RFC 9082).
 * IANA lists the server of each ending; many country endings have none.
 */
class Rdap
{
    private const LIST_URL = 'https://data.iana.org/rdap/dns.json';

    private const CACHE_KEY = 'rdap.servers';

    private const SECONDS = 6;

    /**
     * @param  list<string>  $names
     * @return array<string, Availability> only the names that a registry gave an answer for
     */
    public function check(array $names): array
    {
        $servers = $this->servers();
        $urls = [];
        foreach ($names as $name) {
            $server = $servers[substr((string) strrchr($name, '.'), 1)] ?? null;
            if ($server !== null) {
                $urls[$name] = $server.'domain/'.rawurlencode($name);
            }
        }
        if ($urls === []) {
            return [];
        }

        $answers = Http::pool(fn (Pool $pool) => array_map(
            fn (string $name, string $url) => $pool->as($name)->accept('application/rdap+json')->connectTimeout(4)->timeout(self::SECONDS)->get($url),
            array_keys($urls), $urls,
        ));

        $found = [];
        foreach (array_keys($urls) as $name) {
            $answer = $answers[$name] ?? null;
            $status = $answer instanceof Response ? $answer->status() : 0;
            if ($status === 200 && strcasecmp(rtrim((string) $answer->json('ldhName'), '.'), $name) === 0) {
                $found[$name] = Availability::Taken;
            } elseif ($status === 404) {
                $found[$name] = Availability::Available;
            }
        }

        return $found;
    }

    /** @return array<string, string> the address for each ending of one part; nobody runs one for com.bd */
    private function servers(): array
    {
        $servers = Cache::get(self::CACHE_KEY);
        if (is_array($servers)) {
            return $servers;
        }
        $servers = [];
        try {
            foreach ((array) Http::connectTimeout(4)->timeout(self::SECONDS)->get(self::LIST_URL)->throw()->json('services') as [$endings, $urls]) {
                $url = array_find((array) $urls, fn (mixed $url) => is_string($url) && str_starts_with($url, 'https://'));
                foreach (is_string($url) ? (array) $endings : [] as $ending) {
                    $servers[strtolower((string) $ending)] = rtrim($url, '/').'/';
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
        // Without the list, the search still works in the old way; look again soon.
        Cache::put(self::CACHE_KEY, $servers, $servers === [] ? now()->addMinutes(10) : now()->addWeek());

        return $servers;
    }
}
