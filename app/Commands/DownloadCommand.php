<?php

namespace App\Commands;

use App\Support\FailedList;
use App\Support\Filename;
use App\Support\Genre;
use App\Support\Lyrics;
use App\Support\Metadata;
use App\Support\Song;
use App\Support\Tagger;
use App\Support\YtDlp;
use App\Support\YtmArt;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class DownloadCommand extends Command
{
    /**
     * Extensions we accept as an already downloaded audio file.
     */
    private const AUDIO_EXTENSIONS = ['m4a', 'mp3', 'webm', 'opus', 'ogg', 'flac', 'wav', 'aac', 'mp4'];

    protected $signature = 'download
        {--csv= : CSV file to read (default: .songbook/music.csv)}
        {--out=. : Output directory (default: current directory)}
        {--limit=0 : Process at most N rows (0 = all)}
        {--offset=0 : Skip the first N rows}
        {--dry-run : Only print the planned file names}
        {--skip-download : Only tag and rename files that are already present}
        {--retry-failed : Only retry video IDs listed in failed.tsv}
        {--retag : Re-tag finished files from processed.tsv (genre, lyrics, cover)}
        {--cookies= : cookies.txt passed to yt-dlp (default: .songbook/cookies.txt if present)}
        {--ffmpeg-location= : ffmpeg binary or directory}
        {--atomicparsley-location= : AtomicParsley binary or directory}
        {--sleep=1 : Seconds between downloads}';

    protected $description = 'Download, tag and rename the songs listed in music.csv';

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
        $songsById = [];
        foreach ($songs as $song) {
            $songsById[$song->videoId] = $song;
        }

        $out = rtrim($this->option('out'), '/');
        $out = $out === '' ? '.' : $out;
        if (! is_dir($out) && ! mkdir($out, 0777, true) && ! is_dir($out)) {
            $this->error("cannot create {$out}");

            return self::FAILURE;
        }

        $archive = $state.'/archive.txt';
        $processedPath = $state.'/processed.tsv';
        $failed = new FailedList($state.'/failed.tsv');

        if ($this->option('retry-failed')) {
            $failedIds = $failed->ids();
            if ($failedIds === []) {
                $this->info('no failed rows to retry');

                return self::SUCCESS;
            }
            $songs = array_values(array_filter($songs, fn (Song $song): bool => isset($failedIds[$song->videoId])));
        }

        $limit = (int) $this->option('limit');
        $songs = array_slice($songs, max(0, (int) $this->option('offset')), $limit > 0 ? $limit : null);
        if (! $this->option('retag')) {
            $this->info(count($songs).' row(s) to process');
        }

        $processed = [];
        if (is_file($processedPath)) {
            foreach (file($processedPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $parts = explode("\t", $line);
                $processed[$parts[0]] = $parts[1] ?? '';
            }
        }

        $used = [];
        foreach (scandir($out) ?: [] as $entry) {
            if (! is_file($out.'/'.$entry)
                || ! in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true)) {
                continue;
            }
            $used[mb_strtolower(pathinfo($entry, PATHINFO_FILENAME))] = true;
        }

        $cookies = (string) $this->option('cookies');
        if ($cookies === '' && is_file($state.'/cookies.txt')) {
            $cookies = $state.'/cookies.txt';
        }

        $ytdlp = new YtDlp($cookies !== '' ? $cookies : null, $this->option('ffmpeg-location'), (float) $this->option('sleep'));
        $tagger = new Tagger($this->option('ffmpeg-location'), $this->option('atomicparsley-location'));
        $art = new YtmArt;
        $lyricsSource = new Lyrics;
        $genreSource = new Genre($state.'/genres.json');
        $metadataSource = new Metadata($state.'/metadata.json');

        if ($this->option('retag')) {
            return $this->retag($songsById, $processed, $out, $tmp, $tagger, $art, $ytdlp, $lyricsSource, $genreSource);
        }

        foreach ($songs as $i => $song) {
            if (isset($processed[$song->videoId])) {
                continue;
            }
            $prefix = sprintf('[%d/%d] %s %s', $i + 1, count($songs), $song->videoId, "'".$song->title."'");

            $src = $this->existingAudio($out, $song->videoId);
            if ($src === null && ! $this->option('skip-download')) {
                if ($this->option('dry-run')) {
                    $stem = Filename::pick($song->title, $song->album, $song->videoId, $used);
                    $used[mb_strtolower($stem)] = true;
                    $this->line("{$prefix} -> {$stem}.m4a (download)");

                    continue;
                }

                $this->line("{$prefix} -> downloading");
                $process = $ytdlp->download($song, $out, $archive);
                if (! $process->isSuccessful()) {
                    $error = $this->lastError($process);
                    $failed->record($song->videoId, $error);
                    $this->error("    failed: {$error}");

                    continue;
                }
                $src = $this->existingAudio($out, $song->videoId);
            }
            if ($src === null) {
                $this->error("{$prefix} -> no audio file, skipping");

                continue;
            }

            $stem = Filename::pick($song->title, $song->album, $song->videoId, $used);
            if ($this->option('dry-run')) {
                $used[mb_strtolower($stem)] = true;
                $this->line("{$prefix} -> {$stem}.".pathinfo($src, PATHINFO_EXTENSION));

                continue;
            }

            $image = $this->existingImage($tmp, $song->videoId);
            if ($image === null) {
                // Prefer YouTube Music's album art over the video thumbnail.
                $url = $art->find($song);
                if ($url !== null && $art->download($url, $tmp.'/'.$song->videoId.'.jpg')) {
                    $image = $tmp.'/'.$song->videoId.'.jpg';
                }
            }
            if ($image === null) {
                $ytdlp->thumbnail($song, $tmp);
                $image = $this->existingImage($tmp, $song->videoId);
            }

            $tagged = $tmp.'/'.$song->videoId.'.tagged.'.pathinfo($src, PATHINFO_EXTENSION);
            try {
                $tagger->tag($src, $image, $song, $tagged, $lyricsSource->find($song), $genreSource->find($song), $metadataSource->find($song));
            } catch (\RuntimeException $e) {
                $failed->record($song->videoId, $e->getMessage());
                $this->error('    '.$e->getMessage());

                continue;
            }
            unlink($src);
            rename($tagged, $src);
            if ($image !== null) {
                unlink($image);
            }

            $final = $this->rename($src, $stem, $used);
            $failed->remove($song->videoId);
            file_put_contents($processedPath, "{$song->videoId}\t{$final}\n", FILE_APPEND);
            $this->line("{$prefix} -> {$final}");
        }

        return self::SUCCESS;
    }

    /**
     * Re-tag finished files listed in processed.tsv, filling in genre, lyrics
     * and cover art.
     *
     * @param  array<string, Song>  $songsById
     * @param  array<string, string>  $processed  video ID => final file name
     */
    private function retag(
        array $songsById,
        array $processed,
        string $out,
        string $tmp,
        Tagger $tagger,
        YtmArt $art,
        YtDlp $ytdlp,
        Lyrics $lyricsSource,
        Genre $genreSource,
    ): int {
        $limit = (int) $this->option('limit');
        $count = 0;

        foreach ($processed as $videoId => $final) {
            if ($limit > 0 && $count >= $limit) {
                break;
            }
            $song = $songsById[$videoId] ?? null;
            if ($song === null) {
                continue;
            }
            $path = $out.'/'.$final;
            if (! is_file($path)) {
                $this->error("{$videoId} -> missing {$final}");

                continue;
            }
            if ($this->option('dry-run')) {
                $this->line("{$videoId} -> {$final}");
                $count++;

                continue;
            }

            $image = $this->existingImage($tmp, $videoId);
            if ($image === null) {
                $url = $art->find($song);
                if ($url !== null && $art->download($url, $tmp.'/'.$videoId.'.jpg')) {
                    $image = $tmp.'/'.$videoId.'.jpg';
                }
            }
            if ($image === null) {
                $ytdlp->thumbnail($song, $tmp);
                $image = $this->existingImage($tmp, $videoId);
            }
            if ($image === null) {
                // Without a new cover the rewrite would strip the existing one.
                $this->error("{$videoId} -> no cover art, skipping {$final}");

                continue;
            }

            $tagged = $tmp.'/'.$videoId.'.tagged.'.pathinfo($path, PATHINFO_EXTENSION);
            try {
                $tagger->tag($path, $image, $song, $tagged, $lyricsSource->find($song), $genreSource->find($song));
            } catch (\RuntimeException $e) {
                $this->error('    '.$e->getMessage());

                continue;
            }
            unlink($path);
            rename($tagged, $path);
            unlink($image);
            $this->line("{$videoId} -> {$final}");
            $count++;
        }

        $this->info("retagged {$count} file(s)");

        return self::SUCCESS;
    }

    private function existingAudio(string $out, string $videoId): ?string
    {
        foreach (glob($out.'/'.$videoId.'.*') ?: [] as $path) {
            if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true)) {
                return $path;
            }
        }

        return null;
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

    /**
     * @param  array<string, true>  $used
     */
    private function rename(string $src, string $stem, array &$used): string
    {
        $directory = dirname($src);
        $extension = pathinfo($src, PATHINFO_EXTENSION);
        $final = "{$stem}.{$extension}";
        $counter = 2;
        while (is_file($directory.'/'.$final)) {
            $final = "{$stem} {$counter}.{$extension}";
            $counter++;
        }
        rename($src, $directory.'/'.$final);
        $used[mb_strtolower($stem)] = true;

        return $final;
    }

    private function lastError(Process $process): string
    {
        $output = trim($process->getErrorOutput() ?: $process->getOutput());
        $lines = array_values(array_filter(preg_split('/\R/', $output) ?: []));

        return implode(' | ', array_slice($lines, -2));
    }
}
