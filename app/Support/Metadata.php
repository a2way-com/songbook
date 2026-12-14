<?php

namespace App\Support;

/**
 * Year, track/disc numbers, copyright and the other track tags the CSV does
 * not carry, merged from iTunes, Deezer and MusicBrainz and cached in
 * .songbook/metadata.json per song. Any failure just leaves the tags out.
 */
final class Metadata
{
    private const ENDPOINT = 'https://itunes.apple.com/search';

    private const USER_AGENT = 'songbook/1.0 (Laravel Zero music tagger)';

    /** Bump when the set of fetched fields changes, to refresh old caches. */
    private const CACHE_VERSION = 3;

    /** Below this score a result is not trusted. */
    public const MIN_SCORE = 50;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $cache = null;

    private readonly Deezer $deezer;

    private readonly MusicBrainz $musicBrainz;

    public function __construct(
        private readonly string $cachePath = '.songbook/metadata.json',
        ?Deezer $deezer = null,
        ?MusicBrainz $musicBrainz = null,
    ) {
        $this->deezer = $deezer ?? new Deezer;
        $this->musicBrainz = $musicBrainz ?? new MusicBrainz;
    }

    public function find(Song $song): TrackMetadata
    {
        $key = self::cacheKey($song);
        $cache = $this->cache();
        if (! array_key_exists($key, $cache)) {
            $cache[$key] = $this->lookup($song)->toArray();
            $this->save($cache);
        }

        $entry = $cache[$key] ?? [];

        return TrackMetadata::fromArray(is_array($entry) ? $entry : []);
    }

    public static function cacheKey(Song $song): string
    {
        $artist = Text::normalize($song->artists[0] ?? '');

        return self::CACHE_VERSION.'|'.Text::normalize($song->title).'|'.$artist.'|'.Text::normalize($song->album);
    }

    private function lookup(Song $song): TrackMetadata
    {
        $sources = [];
        foreach ([
            fn (): TrackMetadata => $this->lookupItunes($song),
            fn (): TrackMetadata => $this->deezer->find($song),
            fn (): TrackMetadata => $this->musicBrainz->find($song),
        ] as $source) {
            try {
                $sources[] = $source();
            } catch (\Throwable) {
                // An upstream failure just leaves its fields out.
            }
        }

        $merged = $sources === [] ? new TrackMetadata : TrackMetadata::merge(...$sources);
        $values = $merged->toArray();
        if ($values['date'] === null) {
            $values['date'] = $values['originalDate'];
        }
        $values['sortName'] ??= Text::sortName($song->title);
        if ($song->album !== '') {
            $values['sortAlbum'] ??= Text::sortName($song->album);
        }
        if ($song->artists !== []) {
            $values['sortArtist'] ??= implode('; ', array_map([Text::class, 'sortName'], $song->artists));
            $values['sortAlbumArtist'] ??= Text::sortName($song->artists[0]);
        }

        return TrackMetadata::fromArray($values);
    }

    private function lookupItunes(Song $song): TrackMetadata
    {
        $artist = $song->artists[0] ?? '';

        $songResult = $this->best(
            trim($song->title.' '.$artist),
            'song',
            fn (array $result): int => $this->score($song, $result),
        );

        $albumResult = $song->album === '' ? null : $this->best(
            trim($song->album.' '.$artist),
            'album',
            fn (array $result): int => $this->scoreAlbum($song, $result),
        );

        return TrackMetadata::fromItunes($songResult ?? [], $albumResult ?? []);
    }

    /**
     * How well one iTunes song result matches the CSV entry.
     *
     * @param  array<string, mixed>  $result
     */
    public function score(Song $song, array $result): int
    {
        $score = 0;

        $name = Text::normalize((string) ($result['trackName'] ?? ''));
        $target = Text::normalize($song->title);
        if ($name !== '' && $target !== '') {
            if ($name === $target) {
                $score += 50;
            } elseif (str_contains($name, $target) || str_contains($target, $name)) {
                $score += 30;
            }
        }

        $album = Text::normalize((string) ($result['collectionName'] ?? ''));
        if ($song->album !== '' && $album !== '') {
            $target = Text::normalize($song->album);
            if ($album === $target) {
                $score += 25;
            } elseif (str_contains($album, $target) || str_contains($target, $album)) {
                $score += 15;
            }
        }

        $score += $this->artistScore($song, $result);

        return $score;
    }

    /**
     * How well one iTunes album result matches the CSV entry.
     *
     * @param  array<string, mixed>  $result
     */
    public function scoreAlbum(Song $song, array $result): int
    {
        $score = 0;

        $album = Text::normalize((string) ($result['collectionName'] ?? ''));
        $target = Text::normalize($song->album);
        if ($album !== '' && $target !== '') {
            if ($album === $target) {
                $score += 50;
            } elseif (str_contains($album, $target) || str_contains($target, $album)) {
                $score += 30;
            }
        }

        return $score + $this->artistScore($song, $result);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function artistScore(Song $song, array $result): int
    {
        $artist = Text::normalize((string) ($result['artistName'] ?? ''));
        foreach ($song->artists as $name) {
            $name = Text::normalize($name);
            if ($name !== '' && $artist !== '' && str_contains($artist, $name)) {
                return 20;
            }
        }

        return 0;
    }

    /**
     * The best trusted result for a query, or null.
     *
     * @param  callable(array<string, mixed>): int  $score
     * @return array<string, mixed>|null
     */
    private function best(string $term, string $entity, callable $score): ?array
    {
        if ($term === '') {
            return null;
        }

        $best = null;
        $bestScore = 0;
        foreach ($this->search($term, $entity) as $result) {
            $current = $score($result);
            if ($current > $bestScore) {
                $bestScore = $current;
                $best = $result;
            }
        }

        return $bestScore >= self::MIN_SCORE ? $best : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function search(string $term, string $entity): array
    {
        $url = self::ENDPOINT.'?'.http_build_query([
            'term' => $term,
            'entity' => $entity,
            'limit' => 10,
        ]);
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

        $results = is_array($json) ? ($json['results'] ?? []) : [];

        return array_values(array_filter(is_array($results) ? $results : [], 'is_array'));
    }

    /**
     * @return array<string, array<string, mixed>>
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
     * @param  array<string, array<string, mixed>>  $cache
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
