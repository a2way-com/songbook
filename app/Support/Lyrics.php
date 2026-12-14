<?php

namespace App\Support;

/**
 * Lyrics from lrclib.net, a free and open lyrics database.
 *
 * Synced (LRC) lyrics are preferred over plain text; Symfonium displays both
 * from the M4A lyrics atom. Results are matched by title, artist and album,
 * and anything below MIN_SCORE is discarded.
 */
final class Lyrics
{
    private const ENDPOINT = 'https://lrclib.net/api/search';

    private const USER_AGENT = 'songbook/1.0 (Laravel Zero music tagger)';

    /** Results below this score are not trusted. */
    public const MIN_SCORE = 50;

    /**
     * Find lyrics for a song, or null when nothing matches.
     */
    public function find(Song $song): ?string
    {
        foreach ($this->queries($song) as $query) {
            $lyrics = $this->best($song, $this->search($query));
            if ($lyrics !== null) {
                return $lyrics;
            }
        }

        return null;
    }

    /**
     * Exact search first, then the title without a trailing "(...)".
     *
     * @return list<array<string, string>>
     */
    private function queries(Song $song): array
    {
        $artist = $song->artists[0] ?? '';
        if ($artist === '') {
            return [];
        }

        $queries = [['track_name' => $song->title, 'artist_name' => $artist, 'album_name' => $song->album]];
        $base = preg_replace('/\s*\([^)]*\)\s*$/u', '', $song->title) ?? $song->title;
        if ($base !== $song->title) {
            $queries[] = ['track_name' => $base, 'artist_name' => $artist, 'album_name' => ''];
        }

        return $queries;
    }

    /**
     * @param  array<string, string>  $query
     * @return list<array<string, mixed>>
     */
    private function search(array $query): array
    {
        $url = self::ENDPOINT.'?'.http_build_query(array_filter($query));
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => 'User-Agent: '.self::USER_AGENT."\r\n",
            'timeout' => 15,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            return [];
        }
        $json = json_decode($body, true);

        return is_array($json) ? $json : [];
    }

    /**
     * The lyrics of the best matching result, or null.
     *
     * @param  list<array<string, mixed>>  $results
     */
    public function best(Song $song, array $results): ?string
    {
        $best = null;
        $bestScore = 0;
        foreach ($results as $result) {
            if (! empty($result['instrumental'])) {
                continue;
            }
            $lyrics = $result['syncedLyrics'] ?? $result['plainLyrics'] ?? null;
            if (! is_string($lyrics) || trim($lyrics) === '') {
                continue;
            }
            $score = $this->score($song, $result);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $lyrics;
            }
        }

        return $bestScore >= self::MIN_SCORE ? $best : null;
    }

    /**
     * How well one lrclib result matches the CSV entry.
     *
     * @param  array<string, mixed>  $result
     */
    public function score(Song $song, array $result): int
    {
        $score = 0;

        $track = Text::normalize((string) ($result['trackName'] ?? ''));
        $title = Text::normalize($song->title);
        if ($track !== '' && $track === $title) {
            $score += 60;
        } elseif ($track !== '' && $title !== '' && (str_contains($track, $title) || str_contains($title, $track))) {
            $score += 30;
        }

        $artistText = Text::normalize((string) ($result['artistName'] ?? ''));
        foreach ($song->artists as $artist) {
            $normalized = Text::normalize($artist);
            if ($normalized !== '' && $artistText !== '' && str_contains($artistText, $normalized)) {
                $score += 30;
                break;
            }
        }

        if ($song->album !== '' && Text::normalize($song->album) === Text::normalize((string) ($result['albumName'] ?? ''))) {
            $score += 20;
        }

        if (is_string($result['syncedLyrics'] ?? null) && $result['syncedLyrics'] !== '') {
            $score += 5;
        }

        return $score;
    }
}
