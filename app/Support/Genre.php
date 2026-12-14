<?php

namespace App\Support;

/**
 * Genre from the iTunes Search API (free, no key).
 *
 * A non-empty Genre column in the CSV wins; otherwise the album (or the track
 * when the album is unknown) is looked up and cached in .songbook/genres.json, so
 * repeated albums cost one request.
 */
final class Genre
{
    private const ENDPOINT = 'https://itunes.apple.com/search';

    private const USER_AGENT = 'songbook/1.0 (Laravel Zero music tagger)';

    /** Below this score a result is not trusted. */
    public const MIN_SCORE = 50;

    /** @var array<string, string|null>|null */
    private ?array $cache = null;

    public function __construct(private readonly string $cachePath = '.songbook/genres.json') {}

    public function find(Song $song): ?string
    {
        if ($song->genre !== '') {
            return $song->genre;
        }

        $key = self::cacheKey($song);
        $cache = $this->cache();
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $genre = $this->lookup($song);
        $cache[$key] = $genre;
        $this->save($cache);

        return $genre;
    }

    public static function cacheKey(Song $song): string
    {
        $artist = Text::normalize($song->artists[0] ?? '');
        $name = Text::normalize($song->album !== '' ? $song->album : $song->title);

        return $name.'|'.$artist;
    }

    private function lookup(Song $song): ?string
    {
        $artist = $song->artists[0] ?? '';
        $term = trim(($song->album !== '' ? $song->album : $song->title).' '.$artist);
        if ($term === '') {
            return null;
        }

        $url = self::ENDPOINT.'?'.http_build_query([
            'term' => $term,
            'entity' => $song->album !== '' ? 'album' : 'song',
            'limit' => 10,
        ]);
        $json = $this->get($url);

        $best = null;
        $bestScore = 0;
        foreach ($json['results'] ?? [] as $result) {
            $genre = trim((string) ($result['primaryGenreName'] ?? ''));
            if ($genre === '') {
                continue;
            }
            $score = $this->score($song, $result);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $genre;
            }
        }

        return $bestScore >= self::MIN_SCORE ? $best : null;
    }

    /**
     * How well one iTunes result matches the CSV entry.
     *
     * @param  array<string, mixed>  $result
     */
    public function score(Song $song, array $result): int
    {
        $score = 0;

        $name = Text::normalize((string) ($result['collectionName'] ?? $result['trackName'] ?? ''));
        $target = Text::normalize($song->album !== '' ? $song->album : $song->title);
        if ($name !== '' && $target !== '') {
            if ($name === $target) {
                $score += 50;
            } elseif (str_contains($name, $target) || str_contains($target, $name)) {
                $score += 30;
            }
        }

        $artist = Text::normalize((string) ($result['artistName'] ?? ''));
        foreach ($song->artists as $name) {
            $name = Text::normalize($name);
            if ($name !== '' && $artist !== '' && str_contains($artist, $name)) {
                $score += 20;
                break;
            }
        }

        return $score;
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $url): array
    {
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
     * @return array<string, string|null>
     */
    private function cache(): array
    {
        if ($this->cache === null) {
            $json = is_file($this->cachePath)
                ? json_decode((string) file_get_contents($this->cachePath), true)
                : [];
            $this->cache = is_array($json) ? $json : [];
        }

        return $this->cache;
    }

    /**
     * @param  array<string, string|null>  $cache
     */
    private function save(array $cache): void
    {
        $directory = dirname($this->cachePath);
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents(
            $this->cachePath,
            json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n",
        );
    }
}
