<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\SiteIcons;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The addresses where browsers and phones look for icons by themselves. */
class SiteIconController extends Controller
{
    private const CACHE = ['Cache-Control' => 'public, max-age=3600'];

    public function favicon(): StreamedResponse
    {
        return $this->file(SiteIcons::FAVICON, 'image/x-icon');
    }

    public function touch(): StreamedResponse
    {
        return $this->file(SiteIcons::TOUCH, 'image/png');
    }

    /** What a phone or computer shows when somebody installs the site. */
    public function manifest(): JsonResponse
    {
        $name = Setting::read('company_name', (string) config('app.name'));
        $icons = [];
        foreach (['any' => 'icon', 'maskable' => 'icon-maskable'] as $purpose => $file) {
            foreach ([192, 512] as $size) {
                $url = SiteIcons::url("{$file}-{$size}.png");
                if ($url !== null) {
                    $icons[] = ['src' => $url, 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];
                }
            }
        }

        return response()->json([
            'id' => '/', 'name' => $name, 'short_name' => $name, 'start_url' => '/', 'scope' => '/', 'display' => 'standalone',
            'background_color' => '#ffffff', 'theme_color' => Setting::read('primary_color', '#ffffff'), 'icons' => $icons,
        ], headers: ['Content-Type' => 'application/manifest+json', ...self::CACHE], options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function file(string $name, string $type): StreamedResponse
    {
        $path = SiteIcons::path($name);
        abort_if($path === null || ! Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, $name, ['Content-Type' => $type, ...self::CACHE]);
    }
}
