<?php

namespace App\Services\Domains;

use Illuminate\Support\Str;

/** Registrars like to repeat what we sent in their errors, and the staff and the log see those. */
trait HidesPrivateData
{
    /** @param array<mixed> $values what must not be seen */
    private function hide(string $error, array $values): string
    {
        $values = array_filter(array_map(strval(...), array_filter($values, is_scalar(...))), fn (string $value) => $value !== '' && $value !== 'N/A');
        // The longest first: a name can be a part of an address.
        usort($values, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        $error = (string) preg_replace(['~https?://\S+~i', '~[^\s@<>"\']+@[^\s@<>"\']+~'], '***', mb_scrub($error));
        foreach ($values as $value) {
            foreach (array_unique([$value, e($value), urlencode($value), rawurlencode($value)]) as $form) {
                // A short one, such as a city "Y", only as a whole word.
                $error = strlen($form) > 3
                    ? str_ireplace($form, '***', $error)
                    : (string) preg_replace('/(?<![\pL\pN])'.preg_quote($form, '/').'(?![\pL\pN])/iu', '***', $error);
            }
        }

        return Str::limit($error, 300);
    }
}
