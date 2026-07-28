<?php

namespace App\Support;

class Allergies
{
    /**
     * @return list<string>
     */
    public static function options(): array
    {
        return config('seatly.allergy_options', []);
    }

    /**
     * @param  list<string>|null  $selections
     */
    public static function format(?array $selections, ?string $other = null): ?string
    {
        $parts = [];

        foreach ($selections ?? [] as $selection) {
            if (in_array($selection, self::options(), true)) {
                $parts[] = $selection;
            }
        }

        $other = trim((string) $other);

        if ($other !== '') {
            $parts[] = $other;
        }

        if ($parts === []) {
            return null;
        }

        return self::normalize(implode(', ', array_values(array_unique($parts))));
    }

    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || self::looksEncrypted($trimmed)) {
            return null;
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', $trimmed))));

        if ($parts === []) {
            return null;
        }

        return implode(', ', $parts);
    }

    protected static function looksEncrypted(string $value): bool
    {
        return str_starts_with($value, 'eyJpdiI6') && strlen($value) > 80;
    }
}
