<?php

namespace DRP\Maint;

final class ProviderPhone
{
    public static function rows(?string $phones): array
    {
        $rows = [];
        foreach (preg_split('/\R/', trim($phones ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            // Keep legacy free-form entries intact when the label is ambiguous.
            if (str_contains($line, ' - ')) {
                [$label, $number] = explode(' - ', $line, 2);
            } elseif (preg_match('/^([^\d+(]+?)[:\s]+(\+?[\d(].*)$/D', $line, $parts)) {
                [, $label, $number] = $parts;
            } else {
                $label = '';
                $number = $line;
            }
            $rows[] = compact('label', 'number');
        }

        return $rows ?: [['label' => '', 'number' => '']];
    }

    /** Only dial an unambiguous number. Leave labels and free-form notes intact. */
    public static function uri(string $line): ?string
    {
        if (!preg_match('/^[^\d+]*?(\+?[\d(][\d(). -]*\d)(?:\s*(?:ext\.?|x)\s*(\d+))?[^\d+]*$/iD', $line, $parts)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $parts[1]);
        if (strlen($digits) < 7 || strlen($digits) > 15 || preg_match('/\d{7,} +\d{7,}/', $parts[1])) {
            return null;
        }

        return 'tel:' . (str_starts_with($parts[1], '+') ? '+' : '') . $digits
            . (isset($parts[2]) ? ';ext=' . $parts[2] : '');
    }
}
