<?php

namespace App\Commands;

use Illuminate\Console\Command;
use Songbook\Engine\Genre;
use Songbook\Engine\Lyrics;
use Songbook\Engine\Metadata;
use Songbook\Engine\Song;
use Songbook\Engine\Tagger;
use Songbook\Engine\TrackMatcher;
use Songbook\Engine\YtDlp;
use Songbook\Engine\YtmArt;

class RetagCommand extends Command
{
    /**
     * Extensions we accept as an audio file.
     */
    private const AUDIO_EXTENSIONS = ['m4a', 'mp3', 'webm', 'opus', 'ogg', 'flac', 'wav', 'aac', 'mp4'];

    protected $signature = 'retag
        {--csv= : CSV file to read (default: .songbook/music.csv)}
        {--out=. : Directory with the songs}
        {--limit=0 : Process at most N files (0 = all)}
        {--dry-run : Only list the files that would be retagged}
        {--cookies= : cookies.txt passed to yt-dlp for thumbnails}
        {--ffmpeg-location= : ffmpeg binary or directory}
        {--atomicparsley-location= : AtomicParsley binary or directory}';

    protected $description = 'Re-tag existing audio files from music.csv without downloading';

    public function handle(): int
    {
        // Everything the tool needs for itself lives in ./.songbook.
        $state = '.songbook';
        $tmp = $state.'/tmp';
        foreach ([$state, $tmp] as $directory) {
            if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
                $this->error("cannot create {$directory}");

                return self::FAILURE;
            }
        }

        // Defaults come from .songbook only; anything else must be passed explicitly.
        $csv = (string) $this->option('csv');
        if ($csv === '') {
            $csv = $state.'/music.csv';
        }
        if (! is_file($csv)) {
            $this->error("CSV not found: {$csv}");

            return self::FAILURE;
        }
        $songs = Song::loadCsv($csv);
        if ($songs === []) {
            $this->error('no usable rows in '.$csv);

            return self::FAILURE;
        }

        $out = rtrim($this->option('out'), '/');
        $out = $out === '' ? '.' : $out;
        if (! is_dir($out)) {
            $this->error("directory not found: {$out}");

            return self::FAILURE;
        }

        $processed = [];
        $processedPath = $state.'/processed.tsv';
        if (is_file($processedPath)) {
            foreach (file($processedPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $parts = explode("\t", $line);
                $processed[$parts[0]] = $parts[1] ?? '';
            }
        }

        $matcher = new TrackMatcher($songs, $processed);
        $files = [];
        foreach (scandir($out) ?: [] as $entry) {
            if (is_file($out.'/'.$entry)
                && in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true)) {
                $files[] = $entry;
            }
        }
        sort($files);

        $cookies = (string) $this->option('cookies');
        if ($cookies === '' && is_file($state.'/cookies.txt')) {
            $cookies = $state.'/cookies.txt';
        }

        $ytdlp = new YtDlp($cookies !== '' ? $cookies : null, $this->option('ffmpeg-location'));
        $tagger = new Tagger($this->option('ffmpeg-location'), $this->option('atomicparsley-location'));
        $art = new YtmArt;
        $lyricsSource = new Lyrics;
        $genreSource = new Genre($state.'/genres.json');
        $metadataSource = new Metadata($state.'/metadata.json');

        $limit = (int) $this->option('limit');
        $count = 0;

        foreach ($files as $file) {
            if ($limit > 0 && $count >= $limit) {
                break;
            }
            $song = $matcher->match($file);
            if ($song === null) {
                $this->line("{$file} -> no matching CSV row, skipping");

                continue;
            }
            $path = $out.'/'.$file;
            if ($this->option('dry-run')) {
                $this->line("{$song->videoId} -> {$file}");
                $count++;

                continue;
            }

            $image = $this->existingImage($tmp, $song->videoId);
            if ($image === null) {
                $url = $art->find($song);
                if ($url !== null && $art->download($url, $tmp.'/'.$song->videoId.'.jpg')) {
                    $image = $tmp.'/'.$song->videoId.'.jpg';
                }
            }
            if ($image === null) {
                $ytdlp->thumbnail($song, $tmp);
                $image = $this->existingImage($tmp, $song->videoId);
            }
            if ($image === null) {
                // Without a new cover the rewrite would strip the existing one.
                $this->error("{$song->videoId} -> no cover art, skipping {$file}");

                continue;
            }

            $tagged = $tmp.'/'.$song->videoId.'.tagged.'.pathinfo($path, PATHINFO_EXTENSION);
            try {
                $tagger->tag($path, $image, $song, $tagged, $lyricsSource->find($song), $genreSource->find($song), $metadataSource->find($song));
            } catch (\RuntimeException $e) {
                $this->error('    '.$e->getMessage());

                continue;
            }
            unlink($path);
            rename($tagged, $path);
            unlink($image);
            $this->line("{$song->videoId} -> {$file}");
            $count++;
        }

        $this->info("retagged {$count} file(s)");

        return self::SUCCESS;
    }

    private function existingImage(string $out, string $videoId): ?string
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            $path = $out.'/'.$videoId.'.'.$extension;
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
