<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Alignment;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Exceptions\ImageException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;

/** The icon in the browser tab, on the home screen of a phone and of the installed site, all made from one picture. */
final class SiteIcons
{
    public const FAVICON = 'favicon.ico';

    public const TOUCH = 'apple-touch-icon.png';

    /** Size, part of it that the picture takes, and whether the rest is filled. Phones cut a maskable one to a circle. */
    private const PNGS = [
        'icon-32.png' => [32, 1.0, false],
        self::TOUCH => [180, 0.84, true],
        'icon-192.png' => [192, 1.0, false],
        'icon-512.png' => [512, 1.0, false],
        'icon-maskable-192.png' => [192, 0.62, true],
        'icon-maskable-512.png' => [512, 0.62, true],
    ];

    private const ICO_SIZES = [16, 32, 48];

    public static function canRead(string $path): bool
    {
        try {
            self::manager()->decodePath($path);

            return true;
        } catch (ImageException) {
            return false;
        }
    }

    /**
     * Makes every icon from a picture on the public disk.
     *
     * @return string the start of their paths, new each time so that browsers do not keep the old ones
     */
    public static function make(string $source): string
    {
        $disk = Storage::disk('public');
        $picture = self::manager()->decodeBinary((string) $disk->get($source));
        $fill = self::background($picture);
        $files = [self::FAVICON => self::ico(array_combine(
            self::ICO_SIZES,
            array_map(fn (int $size): string => self::png($picture, $size, 1.0, null), self::ICO_SIZES),
        ))];
        foreach (self::PNGS as $name => [$size, $part, $isFilled]) {
            $files[$name] = self::png($picture, $size, $part, $isFilled ? $fill : null);
        }

        $prefix = 'icons/'.Str::lower(Str::random(12)).'-';
        foreach ($files as $name => $content) {
            if (! $disk->put($prefix.$name, $content)) {
                self::delete($prefix);
                throw new RuntimeException('The icons could not be stored.');
            }
        }

        return $prefix;
    }

    public static function delete(string $prefix): void
    {
        Storage::disk('public')->delete(array_map(fn (string $name): string => $prefix.$name, [self::FAVICON, ...array_keys(self::PNGS)]));
    }

    /** On the public disk; null when there is no picture to make them from. */
    public static function path(string $name): ?string
    {
        $prefix = Setting::read('icons_prefix');

        return $prefix === null ? null : $prefix.$name;
    }

    public static function url(string $name): ?string
    {
        $path = self::path($name);

        return $path === null ? null : '/storage/'.$path;
    }

    private static function manager(): ImageManager
    {
        return new ImageManager(new Driver);
    }

    private static function png(ImageInterface $picture, int $size, float $part, ?string $fill): string
    {
        $canvas = self::manager()->createImage($size, $size);
        if ($fill !== null) {
            $canvas->fill($fill);
        }
        $inner = (int) round($size * $part);

        return (string) $canvas->insert((clone $picture)->scale($inner, $inner), alignment: Alignment::CENTER)->encode(new PngEncoder);
    }

    /** The colour of its edge, or for a see-through picture white, unless that would hide it. */
    private static function background(ImageInterface $picture): string
    {
        $corner = $picture->colorAt(0, 0);
        if (! $corner->isTransparent()) {
            return $corner->toHex(true);
        }

        $sample = (clone $picture)->scale(24, 24);
        $seen = $light = 0;
        for ($x = 0; $x < $sample->width(); $x++) {
            for ($y = 0; $y < $sample->height(); $y++) {
                $color = $sample->colorAt($x, $y);
                if ($color->alpha()->normalized() < 0.5) {
                    continue;
                }
                $seen++;
                [$red, $green, $blue] = array_map(hexdec(...), str_split(substr($color->toHex(), 0, 6), 2));
                $light += (0.2126 * $red + 0.7152 * $green + 0.0722 * $blue) / 255;
            }
        }

        return $seen > 0 && $light / $seen > 0.8 ? '#171717' : '#ffffff';
    }

    /** @param array<int, string> $pngs by size; every browser that is still used reads PNG inside an ICO */
    private static function ico(array $pngs): string
    {
        $offset = 6 + 16 * count($pngs);
        $directory = pack('vvv', 0, 1, count($pngs));
        foreach ($pngs as $size => $png) {
            $directory .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($png), $offset);
            $offset += strlen($png);
        }

        return $directory.implode('', $pngs);
    }
}
