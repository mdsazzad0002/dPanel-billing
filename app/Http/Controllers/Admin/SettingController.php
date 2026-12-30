<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\SiteIcons;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class SettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/Settings', [
            'settings' => [
                'company_name' => Setting::read('company_name', (string) config('app.name')),
                'tagline' => Setting::read('tagline'),
                'alert_email' => Setting::read('alert_email'),
                'support_email' => Setting::read('support_email'),
                'support_phone' => Setting::read('support_phone'),
                'primary_color' => Setting::read('primary_color'),
            ],
            'icon' => SiteIcons::url('icon-192.png'),
            'has_own_icon' => Setting::read('icon_path') !== null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // No SVG: it can carry scripts.
        $picture = ['bail', 'nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000',
            function (string $field, UploadedFile $file, Closure $fail): void {
                if (! SiteIcons::canRead($file->path())) {
                    $fail(__('This picture cannot be read. Save it again as PNG and try once more.'));
                }
            }];
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:100'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'alert_email' => ['nullable', 'email', 'max:255'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => $picture,
            'remove_logo' => ['boolean'],
            'icon' => $picture,
            'remove_icon' => ['boolean'],
        ]);
        unset($data['logo'], $data['remove_logo'], $data['icon'], $data['remove_icon']);

        $paths = ['logo' => Setting::read('logo_path'), 'icon' => Setting::read('icon_path')];
        $old = [];
        foreach (array_keys($paths) as $field) {
            if (! $request->hasFile($field) && ! $request->boolean("remove_{$field}")) {
                continue;
            }
            $path = $request->file($field)?->store('branding', 'public');
            if ($path === false) {
                throw new RuntimeException("The {$field} could not be stored.");
            }
            $old[] = $paths[$field];
            $data["{$field}_path"] = $paths[$field] = $path;
        }
        $oldIcons = Setting::read('icons_prefix');
        $source = $paths['icon'] ?? $paths['logo'];
        // Also when there are none yet: the logo may be older than this.
        $isRemade = $old !== [] || ($oldIcons === null && $source !== null);
        if ($isRemade) {
            $data['icons_prefix'] = $source === null ? null : SiteIcons::make($source);
        }
        Setting::write($data);
        Storage::disk('public')->delete(array_filter($old));
        if ($isRemade && $oldIcons !== null) {
            SiteIcons::delete($oldIcons);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.settings.edit');
    }
}
