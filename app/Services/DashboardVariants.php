<?php

namespace App\Services;

class DashboardVariants
{
    public static function suffix(?string $label): ?string
    {
        preg_match('/(?:^|[\s_-])([a-z])\s*$/i', trim((string) $label), $matches);

        return isset($matches[1]) ? strtoupper($matches[1]) : null;
    }

    public static function filenameSuffix(?string $reference): ?string
    {
        if (blank($reference)) {
            return null;
        }

        $path = parse_url($reference, PHP_URL_PATH) ?: $reference;
        $filename = pathinfo(rawurldecode($path), PATHINFO_FILENAME);
        preg_match('/-([a-z])$/i', $filename, $matches);

        return isset($matches[1]) ? strtoupper($matches[1]) : null;
    }

    public static function fromPhoto(array $photo, array $variants, ?array $sheetImage = null): ?string
    {
        foreach ([
            $photo['shopify_file_reference'] ?? null,
            $sheetImage['original_name'] ?? null,
            $sheetImage['source_url'] ?? null,
            $photo['url'] ?? null,
        ] as $reference) {
            $letter = self::filenameSuffix($reference);
            if ($letter !== null) {
                return in_array($letter, $variants, true) ? $letter : null;
            }
        }

        foreach ([$photo['variant'] ?? null, $sheetImage['variant'] ?? null] as $letter) {
            $letter = strtoupper(trim((string) $letter));
            if (in_array($letter, $variants, true)) {
                return $letter;
            }
        }

        return null;
    }
}
