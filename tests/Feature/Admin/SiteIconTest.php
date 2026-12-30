<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SiteIconTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['billing.require_staff_2fa' => false]);
        $this->actingAs(User::factory()->admin()->create());
    }

    /** @param array<string, mixed> $changes */
    private function saveSettings(array $changes): TestResponse
    {
        return $this->put(route('admin.settings.update'), $changes + ['company_name' => 'Acme', 'primary_color' => '#0055ff']);
    }

    /** @return list<int> width and height */
    private function sizeOf(string $url): array
    {
        return array_slice((array) getimagesizefromstring((string) Storage::disk('public')->get(str_replace('/storage/', '', $url))), 0, 2);
    }

    public function test_a_logo_gives_every_icon(): void
    {
        $this->get('/favicon.ico')->assertNotFound();
        $this->get(route('home'))->assertDontSee('rel="icon"', false);

        $this->saveSettings(['logo' => UploadedFile::fake()->image('logo.png', 200, 80)])->assertSessionHasNoErrors();

        $ico = $this->get('/favicon.ico')->assertOk()->assertHeader('Content-Type', 'image/x-icon')->streamedContent();
        $this->assertSame(['zero' => 0, 'type' => 1, 'count' => 3], unpack('vzero/vtype/vcount', $ico));
        foreach ([16, 32, 48] as $i => $size) {
            $entry = (array) unpack('Cwidth/Cheight/x6/Vlength/Voffset', $ico, 6 + 16 * $i);
            $png = (array) getimagesizefromstring(substr($ico, $entry['offset'], $entry['length']));
            $this->assertSame([$size, $size, $size], [$entry['width'], $png[0], $png[1]]);
        }
        $touch = (array) getimagesizefromstring($this->get('/apple-touch-icon.png')->assertOk()->streamedContent());
        $this->assertSame([180, 180], [$touch[0], $touch[1]]);

        $manifest = $this->get('/site.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJson(['name' => 'Acme', 'theme_color' => '#0055ff'])->assertJsonCount(4, 'icons')->json('icons');
        foreach ($manifest as $icon) {
            [$width, $height] = $this->sizeOf($icon['src']);
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
        $this->get(route('home'))->assertSee('rel="apple-touch-icon"', false)->assertSee(Setting::read('icons_prefix').'favicon.ico', false);
    }

    public function test_an_icon_of_its_own_goes_before_the_logo_and_old_files_go(): void
    {
        $this->saveSettings(['logo' => UploadedFile::fake()->image('logo.png', 200, 80)]);
        $first = Setting::read('icons_prefix');
        $this->saveSettings([]);
        $this->assertSame($first, Setting::read('icons_prefix'));

        $this->saveSettings(['icon' => UploadedFile::fake()->image('icon.png', 64, 64)])->assertSessionHasNoErrors();
        $second = Setting::read('icons_prefix');
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first.'favicon.ico');
        $this->get(route('admin.settings.edit'))->assertInertia(fn ($page) => $page->where('has_own_icon', true)->where('icon', "/storage/{$second}icon-192.png"));

        $this->saveSettings(['remove_icon' => '1']);
        $this->assertNotNull(Setting::read('icons_prefix'));
        $this->saveSettings(['remove_logo' => '1']);
        $this->assertNull(Setting::read('icons_prefix'));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->get('/favicon.ico')->assertNotFound();
    }

    public function test_a_picture_that_cannot_be_read_is_refused(): void
    {
        $png = UploadedFile::fake()->image('a.png', 50, 50)->getContent();
        $this->saveSettings(['icon' => UploadedFile::fake()->createWithContent('a.png', substr($png, 0, 40))])->assertSessionHasErrors('icon');
        $this->assertNull(Setting::read('icons_prefix'));
    }
}
