<?php

namespace App\Support;

class ParsesMoneyValue
{
    public static function tryParse(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim(str_replace(["\u{00A0}", "\u{202F}"], ' ', $value));

        if ($value === '') {
            return null;
        }

        $stripped = preg_replace('/[^\d,.\-٫]/u', '', $value) ?? '';
        $stripped = str_replace('٫', '.', $stripped);
        $stripped = rtrim($stripped, '.,');

        if ($stripped === '' || $stripped === '-') {
            return null;
        }

        if (str_contains($stripped, ',') && str_contains($stripped, '.')) {
            $stripped = str_replace(',', '', $stripped);
        } elseif (str_contains($stripped, ',') && ! str_contains($stripped, '.')) {
            $stripped = preg_match('/,\d{1,2}$/', $stripped)
                ? str_replace(',', '.', $stripped)
                : str_replace(',', '', $stripped);
        }

        if (! is_numeric($stripped)) {
            return null;
        }

        return $stripped;
    }

    public static function isNumeric(mixed $value): bool
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)));
    }
}
