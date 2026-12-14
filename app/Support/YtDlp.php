<?php

namespace App\Support;

use Symfony\Component\Process\Process;

final class YtDlp
{
    public function __construct(
        private readonly ?string $cookies = null,
        private readonly ?string $ffmpegLocation = null,
        private readonly float $sleep = 1.0,
    ) {}

    /**
     * Download the best audio stream as M4A, keeping YouTube's AAC stream
     * untouched when it is available. Resumable through the download archive.
     */
    public function download(Song $song, string $out, string $archive): Process
    {
        return $this->run(array_merge($this->prefix(), [
            '--no-playlist',
            '--no-progress',
            '--download-archive', $archive,
            '-f', 'bestaudio[ext=m4a]/bestaudio/best',
            '-x', '--audio-format', 'm4a',
            '-o', $out.'/%(id)s.%(ext)s',
            '--sleep-requests', '0.5',
            '--sleep-interval', (string) $this->sleep,
            '--retries', '5',
            '--fragment-retries', '5',
            '--no-warnings',
            $song->url(),
        ]));
    }

    /**
     * Fetch just the thumbnail, as a JPG, for songs downloaded earlier.
     */
    public function thumbnail(Song $song, string $directory): Process
    {
        return $this->run(array_merge($this->prefix(), [
            '--no-playlist',
            '--skip-download',
            '--no-progress',
            '--no-warnings',
            '--write-thumbnail',
            '--convert-thumbnails', 'jpg',
            '-o', $directory.'/%(id)s.%(ext)s',
            $song->url(),
        ]));
    }

    /**
     * @return string[]
     */
    private function prefix(): array
    {
        $command = ['yt-dlp'];
        if ($this->cookies !== null && $this->cookies !== '') {
            array_push($command, '--cookies', $this->cookies);
        }
        if ($this->ffmpegLocation !== null && $this->ffmpegLocation !== '') {
            array_push($command, '--ffmpeg-location', $this->ffmpegLocation);
        }

        return $command;
    }

    /**
     * @param  string[]  $command
     */
    private function run(array $command): Process
    {
        $process = new Process($command);
        $process->setTimeout(null);
        $process->run();

        return $process;
    }
}
