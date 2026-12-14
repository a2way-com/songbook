<?php

namespace App\Support;

/**
 * Album art from YouTube Music's search endpoint.
 *
 * yt-dlp only exposes the video thumbnail, so we query YTM directly and use
 * the square artwork of the best matching song row. It is a public,
 * unauthenticated endpoint, but it is not an official API: on any failure the
 * caller falls back to the video thumbnail.
 */
final class YtmArt
{
    private const ENDPOINT = 'https://music.youtube.com/youtubei/v1/search?prettyPrint=false';

    private const CLIENT_VERSION = '1.20241201.01.00';

    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    /** Rows below this score are not trusted. */
    public const MIN_SCORE = 60;

    /**
     * Find the best artwork URL for a song, or null when nothing matches.
     */
    public function find(Song $song): ?string
    {
        $query = trim($song->title.' '.($song->artists[0] ?? ''));
        $json = $this->search($query);
        if ($json === null) {
            return null;
        }

        $best = [];
        $bestScore = 0;
        foreach ($this->rows($json) as $row) {
            $score = $this->score($song, $row['text']);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $row['thumbnails'];
            }
        }

        if ($bestScore < self::MIN_SCORE) {
            return null;
        }

        return $this->largest($best);
    }

    /**
     * Download an image URL to a local file.
     */
    public function download(string $url, string $path): bool
    {
        $data = @file_get_contents($url, false, $this->httpContext('GET'));
        if ($data === false || $data === '') {
            return false;
        }

        return file_put_contents($path, $data) !== false;
    }

    /**
     * Collect the song rows of a search response: their text and thumbnail URLs.
     *
     * @return list<array{text: string, thumbnails: list<string>}>
     */
    public function rows(array $node): array
    {
        $rows = [];
        $walk = function (array $current) use (&$walk, &$rows): void {
            if (isset($current['musicCardShelfRenderer'])) {
                $card = $current['musicCardShelfRenderer'];
                $text = [];
                foreach (['title', 'subtitle'] as $field) {
                    $part = '';
                    foreach ($card[$field]['runs'] ?? [] as $run) {
                        $part .= $run['text'] ?? '';
                    }
                    if (trim($part) !== '') {
                        $text[] = trim($part);
                    }
                }

                $thumbnails = $this->thumbnails($card);
                if ($text !== [] && $thumbnails !== []) {
                    $rows[] = ['text' => implode(' ', $text), 'thumbnails' => $thumbnails];
                }
            }
            if (isset($current['musicResponsiveListItemRenderer'])) {
                $row = $current['musicResponsiveListItemRenderer'];

                $text = [];
                foreach ($row['flexColumns'] ?? [] as $column) {
                    foreach ($column['musicResponsiveListItemFlexColumnRenderer']['text']['runs'] ?? [] as $run) {
                        $text[] = $run['text'];
                    }
                }

                $thumbnails = $this->thumbnails($row);
                if ($text !== [] && $thumbnails !== []) {
                    $rows[] = ['text' => implode(' ', $text), 'thumbnails' => $thumbnails];
                }
            }
            foreach ($current as $value) {
                if (is_array($value)) {
                    $walk($value);
                }
            }
        };
        $walk($node);

        return $rows;
    }

    /**
     * Image URLs of a row, ignoring video thumbnails.
     *
     * @return list<string>
     */
    private function thumbnails(array $row): array
    {
        $thumbnails = [];
        foreach ($row['thumbnail']['musicThumbnailRenderer']['thumbnail']['thumbnails'] ?? [] as $thumb) {
            // i.ytimg.com URLs are video thumbnails, exactly what we want to replace.
            if (isset($thumb['url']) && ! str_contains($thumb['url'], 'i.ytimg.com')) {
                $thumbnails[] = $thumb['url'];
            }
        }

        return $thumbnails;
    }

    /**
     * How well a YTM result row matches the CSV entry.
     */
    public function score(Song $song, string $text): int
    {
        $text = self::normalize($text);
        $score = 0;

        $title = self::normalize($song->title);
        if ($title !== '' && str_contains($text, $title)) {
            $score += 60;
        }
        if ($song->album !== '' && str_contains($text, self::normalize($song->album))) {
            $score += 40;
        }
        $artistExpected = false;
        $artistMatched = false;
        foreach (array_slice($song->artists, 0, 3) as $artist) {
            $artist = self::normalize($artist);
            if ($artist === '') {
                continue;
            }
            $artistExpected = true;
            if (str_contains($text, $artist)) {
                $score += 20;
                $artistMatched = true;
                break;
            }
        }
        if ($artistExpected && ! $artistMatched) {
            return 0;
        }

        return $score;
    }

    public static function normalize(string $text): string
    {
        return Text::normalize($text);
    }

    /**
     * The biggest thumbnail, requesting a 544x544 version from Google's CDN.
     *
     * @param  list<string>  $thumbnails
     */
    public function largest(array $thumbnails): ?string
    {
        $url = end($thumbnails);
        if ($url === false) {
            return null;
        }

        return preg_replace('/=w\d+-h\d+/', '=w544-h544', $url) ?? $url;
    }

    private function search(string $query): ?array
    {
        $payload = [
            'context' => ['client' => [
                'clientName' => 'WEB_REMIX',
                'clientVersion' => self::CLIENT_VERSION,
                'hl' => 'en',
            ]],
            'query' => $query,
        ];
        $body = @file_get_contents(
            self::ENDPOINT,
            false,
            $this->httpContext('POST', json_encode($payload)),
        );
        if ($body === false) {
            return null;
        }
        $json = json_decode($body, true);

        return is_array($json) ? $json : null;
    }

    /**
     * @return resource
     */
    private function httpContext(string $method, ?string $body = null)
    {
        $options = [
            'method' => $method,
            'header' => 'User-Agent: '.self::USER_AGENT."\r\n",
            'timeout' => 15,
            'ignore_errors' => true,
        ];
        if ($body !== null) {
            $options['header'] .= "Content-Type: application/json\r\n";
            $options['content'] = $body;
        }

        return stream_context_create(['http' => $options]);
    }
}
