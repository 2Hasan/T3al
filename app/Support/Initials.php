<?php

namespace App\Support;

/**
 * One or two letters that stand for a person or a shop when there is no picture.
 * Arabic letters are separated, because "ف" and "ع" would otherwise join into a new shape.
 * Two scripts are never mixed: "إدارة T3al" gives "إد", because "إT" has no reading direction.
 */
final class Initials
{
    public static function of(?string $name): string
    {
        $words = collect(preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(fn (string $word): string => preg_replace('/^ال(?=\p{Arabic}{2})/u', '', $word))
            ->take(2);

        if ($words->isEmpty()) {
            return '?';
        }

        if (! preg_match('/^\p{Arabic}/u', $words->first())) {
            return $words
                ->reject(fn (string $word): bool => (bool) preg_match('/^\p{Arabic}/u', $word))
                ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
                ->implode('');
        }

        $isArabic = $words->count() === 2 && preg_match('/^\p{Arabic}/u', $words->last());
        $letters = $isArabic
            ? $words->map(fn (string $word): string => mb_substr($word, 0, 1))->all()
            : mb_str_split(mb_substr($words->first(), 0, 2));

        return implode("\u{200C}", $letters);
    }
}
