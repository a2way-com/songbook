<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

final class Tagger
{
    public function __construct(private readonly ?string $ffmpegLocation = null) {}

    /**
     * Write the CSV metadata (and, when available, the cover) into a copy of
     * the audio file at $target, without re-encoding the audio.
     */
    public function tag(string $audio, ?string $image, Song $song, string $target, ?string $lyrics = null, ?string $genre = null): void
    {
        $command = [$this->ffmpeg(), '-v', 'error', '-y', '-i', $audio];
        if ($image !== null) {
            array_push($command, '-i', $image);
        }

        $command = array_merge($command, ['-map', $image !== null ? '0:a' : '0']);
        if ($image !== null) {
            array_push($command, '-map', '1');
        }

        $command = array_merge($command, ['-c', 'copy', '-metadata', 'title='.$song->title]);
        if ($song->album !== '') {
            array_push($command, '-metadata', 'album='.$song->album);
        }
        if ($song->artists !== []) {
            array_push(
                $command,
                '-metadata', 'artist='.implode('; ', $song->artists),
                '-metadata', 'album_artist='.$song->artists[0],
            );
        }
        if ($genre !== null && $genre !== '') {
            array_push($command, '-metadata', 'genre='.$genre);
        }
        array_push($command, '-metadata', 'comment='.$song->url());
        if ($lyrics !== null && $lyrics !== '') {
            array_push($command, '-metadata', 'lyrics='.$lyrics);
        }

        if ($image !== null) {
            array_push($command, '-c:v', 'mjpeg', '-disposition:v', 'attached_pic');
        }
        array_push($command, $target);

        $process = new Process($command);
        $process->setTimeout(null);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('ffmpeg: '.trim($process->getErrorOutput()));
        }
    }

    private function ffmpeg(): string
    {
        $location = $this->ffmpegLocation;
        if ($location === null || $location === '') {
            return 'ffmpeg';
        }

        return is_dir($location) ? rtrim($location, '/').'/ffmpeg' : $location;
    }
}
