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

    /**
     * Library sort form: leading English articles move to the end.
     */
    public static function sortName(string $name): string
    {
        $name = trim($name);
        if (preg_match('/^(the|a|an)\s+(.+)$/iu', $name, $matches) === 1) {
            return $matches[2].', '.$matches[1];
        }

        return $name;
    }
}
