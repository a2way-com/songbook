<?php

namespace App\Support;

final class Filename
{
    public const MAX_BYTES = 180;

    /**
     * Characters that are illegal or painful in file names on common
     * filesystems, and what they become.
     */
    private const MAP = [
        '/' => '-',
        '\\' => '-',
        ':' => ' -',
        '*' => '',
        '?' => '',
        '"' => "'",
        '<' => '(',
        '>' => ')',
        '|' => '-',
    ];

    public static function sanitize(string $name): string
    {
        $name = strtr($name, self::MAP);
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        $name = trim($name, ". \t\n\r\0\x0B");
        if ($name !== '' && ($name[0] === '-' || $name[0] === '.')) {
            $name = '_'.$name;
        }
        if (strlen($name) > self::MAX_BYTES) {
            // mb_strcut cuts at a character boundary, never mid UTF-8 sequence.
            $name = rtrim(mb_strcut($name, 0, self::MAX_BYTES, 'UTF-8'), ". \t");
        }

        return $name === '' ? 'untitled' : $name;
    }

    /**
     * Title, then Title (Album), then Title (Album) [VideoID], then a counter.
     *
     * @param  array<string, true>  $used  case-folded stems already taken
     */
    public static function pick(string $title, string $album, string $videoId, array $used): string
    {
        $candidates = [self::sanitize($title)];
        if ($album !== '') {
            $candidates[] = self::sanitize("{$title} ({$album})");
            $candidates[] = self::sanitize("{$title} ({$album}) [{$videoId}]");
        } else {
            $candidates[] = self::sanitize("{$title} [{$videoId}]");
        }

        foreach ($candidates as $candidate) {
            if (! isset($used[mb_strtolower($candidate)])) {
                return $candidate;
            }
        }

        $suffix = 2;
        while (true) {
            $candidate = self::sanitize(end($candidates)." {$suffix}");
            if (! isset($used[mb_strtolower($candidate)])) {
                return $candidate;
            }
            $suffix++;
        }
    }
}
