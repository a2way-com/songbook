<?php

namespace App\Support;

/**
 * Match existing audio file names to the rows of the CSV.
 *
 * Exact names recorded in processed.tsv win, then the name the download
 * pipeline would have picked (including its duplicate counter), then raw
 * video-ID file names.
 */
final class TrackMatcher
{
    /** @var array<string, Song> */
    private array $byFilename = [];

    /** @var array<string, Song> */
    private array $byVideoId = [];

    /** @var array<string, Song> */
    private array $byStem = [];

    /**
     * @param  Song[]  $songs
     * @param  array<string, string>  $processed  video ID => final file name
     */
    public function __construct(array $songs, array $processed = [])
    {
        foreach ($songs as $song) {
            $this->byVideoId[$song->videoId] = $song;
        }

        foreach ($processed as $videoId => $final) {
            if (isset($this->byVideoId[$videoId])) {
                $this->byFilename[mb_strtolower($final)] = $this->byVideoId[$videoId];
            }
        }

        foreach ($songs as $song) {
            foreach (self::candidates($song) as $candidate) {
                $this->byStem[mb_strtolower($candidate)] = $song;
            }
        }
    }

    /**
     * The CSV row an existing file belongs to, or null when none matches.
     */
    public function match(string $filename): ?Song
    {
        $lower = mb_strtolower($filename);
        if (isset($this->byFilename[$lower])) {
            return $this->byFilename[$lower];
        }

        $stem = mb_strtolower(pathinfo($filename, PATHINFO_FILENAME));
        if (isset($this->byStem[$stem])) {
            return $this->byStem[$stem];
        }
        if (preg_match('/^(.*) \d+$/', $stem, $matches) === 1 && isset($this->byStem[$matches[1]])) {
            return $this->byStem[$matches[1]];
        }

        foreach ($this->byVideoId as $videoId => $song) {
            $id = mb_strtolower($videoId);
            if ($stem === $id || str_starts_with($stem, $id.'.')) {
                return $song;
            }
        }

        return null;
    }

    /**
     * File name stems the download pipeline may have produced for a song.
     *
     * @return list<string>
     */
    public static function candidates(Song $song): array
    {
        $candidates = [Filename::sanitize($song->title)];
        if ($song->album !== '') {
            $candidates[] = Filename::sanitize("{$song->title} ({$song->album})");
            $candidates[] = Filename::sanitize("{$song->title} ({$song->album}) [{$song->videoId}]");
        } else {
            $candidates[] = Filename::sanitize("{$song->title} [{$song->videoId}]");
        }

        return array_values(array_unique($candidates));
    }
}
