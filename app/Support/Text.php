<?php

namespace App\Support;

final class Text
{
    /**
     * Lowercase, strip punctuation and collapse whitespace, for fuzzy matching.
     */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
