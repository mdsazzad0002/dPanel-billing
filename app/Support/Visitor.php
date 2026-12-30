<?php

namespace App\Support;

use Illuminate\Http\Request;

/** What a request says about where somebody is and what they use. A browser can lie about all but the address. */
final class Visitor
{
    /** @return array{ip: string|null, country: string|null, device: string|null, browser: string|null, platform: string|null} */
    public static function of(Request $request): array
    {
        $agent = (string) $request->userAgent();

        return [
            'ip' => $request->ip(),
            'country' => IpCountry::of($request->ip()),
            'device' => match (true) {
                $agent === '' => null,
                preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agent) === 1 => 'tablet',
                preg_match('/Mobi|iPhone|iPod/i', $agent) === 1 => 'mobile',
                default => 'desktop',
            },
            // Most browsers also name the ones they are like, so the order counts.
            'browser' => self::first($agent, ['Edg' => 'Edge', 'OPR|Opera' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'UCBrowser' => 'UC Browser', 'FBAN|FBAV' => 'Facebook app', 'Firefox|FxiOS' => 'Firefox', 'Chrome|CriOS' => 'Chrome', 'Safari' => 'Safari']),
            'platform' => self::first($agent, ['iPhone|iPad|iPod' => 'iOS', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X|Macintosh' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux']),
        ];
    }

    /** The page they are on, without what comes after the question mark: that can be secret. */
    public static function page(Request $request): ?string
    {
        $url = (string) $request->headers->get('referer');

        return parse_url($url, PHP_URL_HOST) === $request->getHost() ? mb_substr(parse_url($url, PHP_URL_PATH) ?: '/', 0, 255) : null;
    }

    /** Only the name of another website. */
    public static function referrer(Request $request, mixed $url): ?string
    {
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        return is_string($host) && $host !== $request->getHost() && preg_match('/^[a-z0-9.-]{1,100}$/iD', $host) === 1 ? strtolower($host) : null;
    }

    /** @param array<string, string> $names by pattern */
    private static function first(string $agent, array $names): ?string
    {
        foreach ($names as $pattern => $name) {
            if (preg_match("/{$pattern}/", $agent) === 1) {
                return $name;
            }
        }

        return null;
    }
}
