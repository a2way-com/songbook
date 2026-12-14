<?php

namespace App\Support;

/**
 * Original release date, writers/lyricists, producer, release type, language
 * and sort names from MusicBrainz.
 *
 * The API is free and keyless but rate-limited to one request per second;
 * requests are paced globally and anything that fails just leaves the fields out.
 */
final class MusicBrainz
{
    private const ENDPOINT = 'https://musicbrainz.org/ws/2/';

    private const USER_AGENT = 'songbook/1.0 (Laravel Zero music tagger)';

    /** Below this score a result is not trusted. */
    public const MIN_SCORE = 50;

    private static float $lastRequest = 0.0;

    public function find(Song $song): TrackMetadata
    {
        $queries = [];
        if ($song->album !== '') {
            $queries[] = $this->query($song, true);
        }
        $queries[] = $this->query($song, false);
        $queries = array_values(array_unique($queries));

        $best = null;
        foreach ($queries as $query) {
            if ($query === '') {
                continue;
            }
            $json = $this->request('recording', [
                'query' => $query,
                'fmt' => 'json',
                'limit' => 10,
            ]);
            $bestScore = 0;
            foreach (is_array($json['recordings'] ?? null) ? $json['recordings'] : [] as $recording) {
                if (! is_array($recording) || ! isset($recording['id'])) {
                    continue;
                }
                $score = $this->score($song, $recording);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $recording;
                }
            }
            if ($best !== null && $bestScore >= self::MIN_SCORE) {
                break;
            }
            $best = null;
        }
        if ($best === null) {
            return new TrackMetadata;
        }

        $detail = $this->request('recording/'.$best['id'], [
            'inc' => 'work-rels artist-rels isrcs releases release-groups artist-credits',
            'fmt' => 'json',
        ]);
        if ($detail === [] || isset($detail['error'])) {
            return TrackMetadata::fromMusicBrainz($best, [], $this->bestRelease($song, $best['releases'] ?? []));
        }

        $workId = null;
        foreach (is_array($detail['relations'] ?? null) ? $detail['relations'] : [] as $relation) {
            if (! is_array($relation)) {
                continue;
            }
            if (strtolower((string) ($relation['type'] ?? '')) === 'performance' && isset($relation['work']['id'])) {
                $workId = (string) $relation['work']['id'];
                break;
            }
        }

        $work = [];
        if ($workId !== null) {
            $work = $this->request('work/'.$workId, [
                'inc' => 'artist-rels',
                'fmt' => 'json',
            ]);
        }

        $release = $this->bestRelease($song, $detail['releases'] ?? []);
        if ($release !== null && isset($release['id'])) {
            $releaseDetail = $this->request('release/'.$release['id'], [
                'inc' => 'labels media release-groups artist-credits',
                'fmt' => 'json',
            ]);
            if ($releaseDetail !== [] && ! isset($releaseDetail['error'])) {
                $release = array_merge($release, $releaseDetail);
            }
        }

        return TrackMetadata::fromMusicBrainz($detail, $work, $release);
    }

    /**
     * How well one MusicBrainz recording matches the CSV entry.
     *
     * @param  array<string, mixed>  $recording
     */
    public function score(Song $song, array $recording): int
    {
        $score = 0;

        $title = Text::normalize((string) ($recording['title'] ?? ''));
        $target = Text::normalize($song->title);
        if ($title !== '' && $target !== '') {
            if ($title === $target) {
                $score += 50;
            } elseif (str_contains($title, $target) || str_contains($target, $title)) {
                $score += 30;
            }
        }

        $artist = Text::normalize($this->artistCredit($recording));
        foreach ($song->artists as $name) {
            $name = Text::normalize($name);
            if ($name !== '' && $artist !== '' && str_contains($artist, $name)) {
                $score += 20;
                break;
            }
        }

        if ($song->album !== '') {
            $target = Text::normalize($song->album);
            foreach (is_array($recording['releases'] ?? null) ? $recording['releases'] : [] as $release) {
                $name = Text::normalize((string) ($release['title'] ?? ''));
                if ($name !== '' && $target !== '' && $name === $target) {
                    $score += 20;
                    break;
                }
                if ($name !== '' && $target !== '' && (str_contains($name, $target) || str_contains($target, $name))) {
                    $score += 10;
                    break;
                }
            }
        }

        return $score;
    }

    /**
     * @param  array<string, mixed>  $recording
     */
    private function artistCredit(array $recording): string
    {
        $names = [];
        foreach (is_array($recording['artist-credit'] ?? null) ? $recording['artist-credit'] : [] as $credit) {
            $name = $credit['name'] ?? $credit['artist']['name'] ?? null;
            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }

        return implode(' ', $names);
    }

    /**
     * @param  array<string, mixed>|mixed  $releases
     * @return array<string, mixed>|null
     */
    private function bestRelease(Song $song, mixed $releases): ?array
    {
        if (! is_array($releases) || $releases === []) {
            return null;
        }

        $best = null;
        $bestScore = 0;
        $target = Text::normalize($song->album);
        foreach ($releases as $release) {
            if (! is_array($release)) {
                continue;
            }
            $score = 0;
            $title = Text::normalize((string) ($release['title'] ?? ''));
            if ($song->album !== '' && $title !== '' && $target !== '') {
                if ($title === $target) {
                    $score += 50;
                } elseif (str_contains($title, $target) || str_contains($target, $title)) {
                    $score += 30;
                }
            }
            if ($best === null || $score > $bestScore) {
                $bestScore = $score;
                $best = $release;
            }
        }

        if ($song->album !== '' && $bestScore === 0) {
            return null;
        }

        return is_array($best) ? $best : null;
    }

    private function query(Song $song, bool $includeAlbum): string
    {
        $escape = static fn (string $value): string => str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
        $parts = ['recording:"'.$escape($song->title).'"'];
        if (($song->artists[0] ?? '') !== '') {
            $parts[] = 'artist:"'.$escape($song->artists[0]).'"';
        }
        if ($includeAlbum && $song->album !== '') {
            $parts[] = 'release:"'.$escape($song->album).'"';
        }

        return implode(' AND ', $parts);
    }

    /**
     * @param  array<string, string|int>  $params
     * @return array<string, mixed>
     */
    private function request(string $path, array $params): array
    {
        $url = self::ENDPOINT.$path.'?'.http_build_query($params);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->pace();
            $context = stream_context_create(['http' => [
                'method' => 'GET',
                'header' => 'User-Agent: '.self::USER_AGENT."\r\n",
                'timeout' => 15,
                'ignore_errors' => true,
            ]]);
            $body = @file_get_contents($url, false, $context);
            $status = $http_response_header[0] ?? '';
            if ($body !== false && ! str_contains($status, '503') && ! str_contains($status, '429')) {
                $json = json_decode($body, true);

                return is_array($json) ? $json : [];
            }
            if ($attempt < 2) {
                usleep(1_500_000);
            }
        }

        return [];
    }

    /**
     * MusicBrainz allows one request per second; pace every call.
     */
    private function pace(): void
    {
        $wait = 1_200_000 - (int) ((microtime(true) - self::$lastRequest) * 1_000_000);
        if (self::$lastRequest > 0.0 && $wait > 0) {
            usleep($wait);
        }
        self::$lastRequest = microtime(true);
    }
}
