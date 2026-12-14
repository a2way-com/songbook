<?php

namespace App\Support;

/**
 * ISRC, label, BPM, advisory and contributor credits from the public
 * Deezer API (no key).
 *
 * Any failure simply leaves the fields out.
 */
final class Deezer
{
    private const ENDPOINT = 'https://api.deezer.com/';

    private const USER_AGENT = 'songbook/1.0 (Laravel Zero music tagger)';

    /** Below this score a result is not trusted. */
    public const MIN_SCORE = 50;

    /** @var array<string, array<string, mixed>> */
    private array $albums = [];

    public function find(Song $song): TrackMetadata
    {
        $term = trim($song->title.' '.($song->artists[0] ?? ''));
        if ($term === '') {
            return new TrackMetadata;
        }

        $json = $this->get('search?'.http_build_query([
            'q' => $term,
            'limit' => 10,
        ]));

        $best = null;
        $bestScore = 0;
        foreach (is_array($json['data'] ?? null) ? $json['data'] : [] as $result) {
            if (! is_array($result) || ! isset($result['id'])) {
                continue;
            }
            $score = $this->score($song, $result);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $result;
            }
        }
        if ($best === null || $bestScore < self::MIN_SCORE) {
            return new TrackMetadata;
        }

        $track = $this->get('track/'.$best['id']);
        if ($track === [] || isset($track['error'])) {
            $track = $best;
        }

        $albumId = $track['album']['id'] ?? $best['album']['id'] ?? null;
        $album = [];
        if (is_scalar($albumId) && ctype_digit((string) $albumId)) {
            $album = $this->album((string) $albumId);
        }

        return TrackMetadata::fromDeezer($track, $album, $best);
    }

    /**
     * How well one Deezer search result matches the CSV entry.
     *
     * @param  array<string, mixed>  $result
     */
    public function score(Song $song, array $result): int
    {
        $score = 0;

        $name = Text::normalize((string) ($result['title'] ?? ''));
        $target = Text::normalize($song->title);
        if ($name !== '' && $target !== '') {
            if ($name === $target) {
                $score += 50;
            } elseif (str_contains($name, $target) || str_contains($target, $name)) {
                $score += 30;
            }
        }

        $album = Text::normalize((string) ($result['album']['title'] ?? ''));
        if ($song->album !== '' && $album !== '') {
            $target = Text::normalize($song->album);
            if ($album === $target) {
                $score += 25;
            } elseif (str_contains($album, $target) || str_contains($target, $album)) {
                $score += 15;
            }
        }

        $artist = Text::normalize((string) ($result['artist']['name'] ?? ''));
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
    private function album(string $id): array
    {
        if (! array_key_exists($id, $this->albums)) {
            $this->albums[$id] = $this->get('album/'.$id);
        }

        return $this->albums[$id];
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path): array
    {
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => 'User-Agent: '.self::USER_AGENT."\r\n",
            'timeout' => 15,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents(self::ENDPOINT.$path, false, $context);
        if ($body === false) {
            return [];
        }
        $json = json_decode($body, true);

        return is_array($json) && ! isset($json['error']) ? $json : [];
    }
}
