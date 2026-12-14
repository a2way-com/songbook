<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

final class Tagger
{
    public function __construct(
        private readonly ?string $ffmpegLocation = null,
        private readonly ?string $atomicParsleyLocation = null,
    ) {}

    /**
     * Write the CSV metadata (and, when available, the cover) into a copy of
     * the audio file at $target, without re-encoding the audio.
     */
    public function tag(string $audio, ?string $image, Song $song, string $target, ?string $lyrics = null, ?string $genre = null, ?TrackMetadata $metadata = null): void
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
        if ($metadata !== null) {
            foreach ($this->metadataFields($metadata) as $key => $value) {
                array_push($command, '-metadata', $key.'='.$value);
            }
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

        if ($metadata !== null && $this->isMp4($target)) {
            $this->tagExtended($target, $metadata);
        }
    }

    /**
     * @return array<string, string>
     */
    private function metadataFields(TrackMetadata $metadata): array
    {
        $fields = [
            'date' => $metadata->date,
            'track' => $metadata->track,
            'disc' => $metadata->disc,
            'copyright' => $metadata->copyright,
            'composer' => $metadata->composer,
            'originaldate' => $metadata->originalDate,
            'disc_subtitle' => $metadata->discSubtitle,
            'isrc' => $metadata->isrc,
            'label' => $metadata->label,
            'publisher' => $metadata->label,
            'bpm' => $metadata->bpm,
            'tmpo' => $metadata->bpm,
            'lyricist' => $metadata->lyricist,
            'producer' => $metadata->producer,
            'sort_name' => $metadata->sortName,
            'sort_artist' => $metadata->sortArtist,
            'sort_album' => $metadata->sortAlbum,
            'sort_album_artist' => $metadata->sortAlbumArtist,
            'language' => $metadata->language,
            'release_type' => $metadata->releaseType,
            'compilation' => $metadata->compilation,
            'advisory' => $metadata->advisory,
            'iswc' => $metadata->iswc,
            'barcode' => $metadata->barcode,
            'catalognumber' => $metadata->catalogNumber,
            'releasecountry' => $metadata->releaseCountry,
            'releasestatus' => $metadata->releaseStatus,
            'media' => $metadata->mediaFormat,
            'replaygain_track_gain' => $metadata->replayGain !== null ? $metadata->replayGain.' dB' : null,
            'musicbrainz_trackid' => $metadata->mbRecordingId,
            'musicbrainz_albumid' => $metadata->mbReleaseId,
            'musicbrainz_releasegroupid' => $metadata->mbReleaseGroupId,
            'musicbrainz_artistid' => $metadata->mbArtistId,
            'musicbrainz_workid' => $metadata->mbWorkId,
        ];

        return array_filter($fields, static fn (?string $value): bool => $value !== null && $value !== '');
    }

    private function isMp4(string $target): bool
    {
        return in_array(strtolower(pathinfo($target, PATHINFO_EXTENSION)), ['m4a', 'mp4', 'm4b', 'mov', '3gp', '3g2'], true);
    }

    /**
     * Write the tags ffmpeg's MP4 muxer does not expose through AtomicParsley.
     */
    private function tagExtended(string $target, TrackMetadata $metadata): void
    {
        $command = [$this->atomicParsley(), $target];

        if ($metadata->bpm !== null) {
            array_push($command, '--bpm', $metadata->bpm);
        }
        if ($metadata->advisory !== null) {
            array_push($command, '--advisory', $metadata->advisory);
        }
        if ($metadata->compilation === '1') {
            array_push($command, '--compilation', 'true');
        }
        foreach ([
            'name' => $metadata->sortName,
            'artist' => $metadata->sortArtist,
            'album' => $metadata->sortAlbum,
            'albumartist' => $metadata->sortAlbumArtist,
        ] as $type => $value) {
            if ($value !== null && $value !== '') {
                array_push($command, '--sortOrder', $type, $value);
            }
        }
        foreach ([
            'ISRC' => $metadata->isrc,
            'LABEL' => $metadata->label,
            'ORIGINALDATE' => $metadata->originalDate,
            'LYRICIST' => $metadata->lyricist,
            'PRODUCER' => $metadata->producer,
            'LANGUAGE' => $metadata->language,
            'RELEASE_TYPE' => $metadata->releaseType,
            'DISCSUBTITLE' => $metadata->discSubtitle,
            'ISWC' => $metadata->iswc,
            'BARCODE' => $metadata->barcode,
            'CATALOGNUMBER' => $metadata->catalogNumber,
            'RELEASECOUNTRY' => $metadata->releaseCountry,
            'RELEASESTATUS' => $metadata->releaseStatus,
            'MEDIA' => $metadata->mediaFormat,
            'REPLAYGAIN_TRACK_GAIN' => $metadata->replayGain !== null ? $metadata->replayGain.' dB' : null,
            'MUSICBRAINZ_TRACKID' => $metadata->mbRecordingId,
            'MUSICBRAINZ_ALBUMID' => $metadata->mbReleaseId,
            'MUSICBRAINZ_RELEASEGROUPID' => $metadata->mbReleaseGroupId,
            'MUSICBRAINZ_ARTISTID' => $metadata->mbArtistId,
            'MUSICBRAINZ_WORKID' => $metadata->mbWorkId,
        ] as $name => $value) {
            if ($value !== null && $value !== '') {
                array_push($command, '--rDNSatom', $value, 'name='.$name, 'domain=com.apple.iTunes');
            }
        }

        if (count($command) === 2) {
            return;
        }

        array_push($command, '--overWrite');
        $process = new Process($command);
        $process->setTimeout(null);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('AtomicParsley: '.trim($process->getErrorOutput() ?: $process->getOutput()));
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

    private function atomicParsley(): string
    {
        $location = $this->atomicParsleyLocation;
        if ($location === null || $location === '') {
            return 'AtomicParsley';
        }

        return is_dir($location) ? rtrim($location, '/').'/AtomicParsley' : $location;
    }
}
