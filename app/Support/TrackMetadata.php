<?php

namespace App\Support;

/**
 * Extra track tags that the CSV does not carry, filled from upstream
 * metadata lookups. Every field is optional: a missing value is simply not
 * written to the file.
 */
final readonly class TrackMetadata
{
    private const FIELDS = [
        'date', 'originalDate', 'track', 'disc', 'discSubtitle', 'copyright',
        'isrc', 'label', 'bpm', 'composer', 'lyricist', 'producer',
        'sortName', 'sortArtist', 'sortAlbum', 'sortAlbumArtist',
        'language', 'releaseType', 'compilation', 'advisory',
        'iswc', 'barcode', 'catalogNumber', 'releaseCountry', 'releaseStatus',
        'mediaFormat', 'replayGain', 'mbRecordingId', 'mbReleaseId',
        'mbReleaseGroupId', 'mbArtistId', 'mbWorkId',
    ];

    public function __construct(
        public ?string $date = null,
        public ?string $originalDate = null,
        public ?string $track = null,
        public ?string $disc = null,
        public ?string $discSubtitle = null,
        public ?string $copyright = null,
        public ?string $isrc = null,
        public ?string $label = null,
        public ?string $bpm = null,
        public ?string $composer = null,
        public ?string $lyricist = null,
        public ?string $producer = null,
        public ?string $sortName = null,
        public ?string $sortArtist = null,
        public ?string $sortAlbum = null,
        public ?string $sortAlbumArtist = null,
        public ?string $language = null,
        public ?string $releaseType = null,
        public ?string $compilation = null,
        public ?string $advisory = null,
        public ?string $iswc = null,
        public ?string $barcode = null,
        public ?string $catalogNumber = null,
        public ?string $releaseCountry = null,
        public ?string $releaseStatus = null,
        public ?string $mediaFormat = null,
        public ?string $replayGain = null,
        public ?string $mbRecordingId = null,
        public ?string $mbReleaseId = null,
        public ?string $mbReleaseGroupId = null,
        public ?string $mbArtistId = null,
        public ?string $mbWorkId = null,
    ) {}

    /**
     * Read the tags out of an iTunes song result (and its album result).
     *
     * @param  array<string, mixed>  $songResult
     * @param  array<string, mixed>  $albumResult
     */
    public static function fromItunes(array $songResult, array $albumResult = []): self
    {
        $explicitness = strtolower((string) ($songResult['trackExplicitness'] ?? $albumResult['collectionExplicitness'] ?? ''));

        return new self(
            date: self::date($songResult['releaseDate'] ?? $albumResult['releaseDate'] ?? null),
            track: self::position($songResult['trackNumber'] ?? null, $songResult['trackCount'] ?? null),
            disc: self::position($songResult['discNumber'] ?? null, $songResult['discCount'] ?? null),
            copyright: self::text($albumResult['copyright'] ?? null),
            advisory: match ($explicitness) {
                'explicit' => 'explicit',
                'clean' => 'clean',
                default => null,
            },
        );
    }

    /**
     * Read the tags out of a Deezer track result, its album and search row.
     *
     * @param  array<string, mixed>  $track
     * @param  array<string, mixed>  $album
     * @param  array<string, mixed>  $searchResult
     */
    public static function fromDeezer(array $track, array $album = [], array $searchResult = []): self
    {
        $contributors = array_merge(
            is_array($track['contributors'] ?? null) ? $track['contributors'] : [],
            is_array($album['contributors'] ?? null) ? $album['contributors'] : [],
        );
        $recordType = strtolower((string) ($album['record_type'] ?? ''));
        $bpm = $track['bpm'] ?? null;
        $gain = $track['gain'] ?? null;
        $explicit = ($track['explicit_lyrics'] ?? $searchResult['explicit_lyrics'] ?? false) === true;

        return new self(
            date: self::date($track['release_date'] ?? $album['release_date'] ?? null),
            track: self::singlePosition($track['track_position'] ?? null),
            disc: self::singlePosition($track['disk_number'] ?? null),
            isrc: self::text($track['isrc'] ?? $searchResult['isrc'] ?? null),
            label: self::text($album['label'] ?? null),
            bpm: is_numeric($bpm) && (float) $bpm > 0 ? (string) (int) round((float) $bpm) : null,
            composer: self::roles($contributors, ['composer', 'writer']),
            lyricist: self::roles($contributors, ['lyricist']),
            producer: self::roles($contributors, ['producer']),
            releaseType: match ($recordType) {
                'album' => 'Album',
                'single' => 'Single',
                'ep' => 'EP',
                'compile' => 'Compilation',
                '' => null,
                default => ucfirst($recordType),
            },
            compilation: $recordType === 'compile' ? '1' : null,
            advisory: $explicit ? 'explicit' : null,
            replayGain: is_numeric($gain) && (float) $gain !== 0.0 ? trim((string) $gain) : null,
        );
    }

    /**
     * Read the tags out of a MusicBrainz recording, its work and release.
     *
     * @param  array<string, mixed>  $recording
     * @param  array<string, mixed>  $work
     * @param  array<string, mixed>|null  $release
     */
    public static function fromMusicBrainz(array $recording, array $work = [], ?array $release = null): self
    {
        $relations = is_array($recording['relations'] ?? null) ? $recording['relations'] : [];
        $workRelations = is_array($work['relations'] ?? null) ? $work['relations'] : [];
        $languages = is_array($work['languages'] ?? null) ? $work['languages'] : [];
        $iswcs = is_array($work['iswcs'] ?? null) ? $work['iswcs'] : [];

        $sortNames = [];
        $artistIds = [];
        foreach ($recording['artist-credit'] ?? [] as $credit) {
            $name = self::text($credit['artist']['sort-name'] ?? $credit['name'] ?? null);
            if ($name !== null && ! in_array($name, $sortNames, true)) {
                $sortNames[] = $name;
            }
            $artistId = self::text($credit['artist']['id'] ?? null);
            if ($artistId !== null && ! in_array($artistId, $artistIds, true)) {
                $artistIds[] = $artistId;
            }
        }

        $releaseType = null;
        $compilation = null;
        $discSubtitles = [];
        $labels = [];
        $catalogs = [];
        $mediaFormats = [];
        $releaseDate = null;
        $barcode = null;
        $releaseCountry = null;
        $releaseStatus = null;
        $releaseId = null;
        $releaseGroupId = null;

        if ($release !== null) {
            $releaseId = self::text($release['id'] ?? null);
            $releaseDate = self::date($release['date'] ?? null);
            $barcode = self::text($release['barcode'] ?? null);
            $releaseCountry = self::text($release['country'] ?? null);
            $releaseStatus = self::text($release['status'] ?? null);

            $group = is_array($release['release-group'] ?? null) ? $release['release-group'] : [];
            $releaseType = self::text($group['primary-type'] ?? null);
            $releaseGroupId = self::text($group['id'] ?? null);
            foreach (is_array($group['secondary-types'] ?? null) ? $group['secondary-types'] : [] as $type) {
                if (is_string($type) && strtolower($type) === 'compilation') {
                    $compilation = '1';
                }
            }

            foreach (is_array($release['label-info'] ?? null) ? $release['label-info'] : [] as $info) {
                $label = self::text($info['label']['name'] ?? null);
                if ($label !== null) {
                    $labels[$label] = true;
                }
                $catalog = self::text($info['catalog-number'] ?? null);
                if ($catalog !== null) {
                    $catalogs[$catalog] = true;
                }
            }

            foreach (is_array($release['media'] ?? null) ? $release['media'] : [] as $medium) {
                $format = self::text($medium['format'] ?? null);
                if ($format !== null) {
                    $mediaFormats[$format] = true;
                }
                $title = self::text($medium['title'] ?? null);
                if ($title !== null && ! in_array($title, $discSubtitles, true)) {
                    $discSubtitles[] = $title;
                }
            }
        }

        $isrcs = is_array($recording['isrcs'] ?? null) ? $recording['isrcs'] : [];

        return new self(
            date: $releaseDate,
            originalDate: self::date($recording['first-release-date'] ?? null),
            discSubtitle: $discSubtitles !== [] ? implode('; ', $discSubtitles) : null,
            isrc: self::text($isrcs[0] ?? null),
            label: $labels !== [] ? implode('; ', array_keys($labels)) : null,
            composer: self::relations($workRelations, ['composer', 'writer'])
                ?? self::relations($relations, ['composer', 'writer']),
            lyricist: self::relations($workRelations, ['lyricist'])
                ?? self::relations($relations, ['lyricist']),
            producer: self::relations($relations, ['producer']),
            sortArtist: $sortNames !== [] ? implode('; ', $sortNames) : null,
            sortAlbumArtist: $sortNames[0] ?? null,
            language: self::text($languages[0] ?? null),
            releaseType: $releaseType,
            compilation: $compilation,
            iswc: self::text($iswcs[0] ?? null),
            barcode: $barcode,
            catalogNumber: $catalogs !== [] ? implode('; ', array_keys($catalogs)) : null,
            releaseCountry: $releaseCountry,
            releaseStatus: $releaseStatus,
            mediaFormat: $mediaFormats !== [] ? implode('; ', array_keys($mediaFormats)) : null,
            mbRecordingId: self::text($recording['id'] ?? null),
            mbReleaseId: $releaseId,
            mbReleaseGroupId: $releaseGroupId,
            mbArtistId: $artistIds !== [] ? implode('; ', $artistIds) : null,
            mbWorkId: self::text($work['id'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = self::text($data[$field] ?? null);
        }

        return new self(...$values);
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            $data[$field] = $this->{$field};
        }

        return $data;
    }

    /**
     * Merge sources in priority order: the first non-empty value wins.
     */
    public static function merge(self ...$sources): self
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = null;
            foreach ($sources as $source) {
                $value = $source->{$field};
                if ($value !== null && $value !== '') {
                    $values[$field] = $value;
                    break;
                }
            }
        }

        return new self(...$values);
    }

    /**
     * Keep the full YYYY, YYYY-MM or YYYY-MM-DD part of a date or timestamp.
     */
    private static function date(mixed $releaseDate): ?string
    {
        if (! is_string($releaseDate) || preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?/', trim($releaseDate), $matches) !== 1) {
            return null;
        }
        $date = $matches[1];
        if (! empty($matches[2])) {
            $date .= '-'.$matches[2];
            if (! empty($matches[3])) {
                $date .= '-'.$matches[3];
            }
        }

        return $date;
    }

    private static function position(mixed $number, mixed $total): ?string
    {
        if (! is_numeric($number) || (int) $number < 1) {
            return null;
        }

        return is_numeric($total) && (int) $total > 0
            ? (int) $number.'/'.(int) $total
            : (string) (int) $number;
    }

    private static function singlePosition(mixed $number): ?string
    {
        return is_numeric($number) && (int) $number > 0 ? (string) (int) $number : null;
    }

    /**
     * @param  list<array<string, mixed>>  $contributors
     * @param  list<string>  $needles
     */
    private static function roles(array $contributors, array $needles): ?string
    {
        $names = [];
        foreach ($contributors as $contributor) {
            if (! is_array($contributor)) {
                continue;
            }
            $role = strtolower((string) ($contributor['role'] ?? ''));
            $name = self::text($contributor['name'] ?? null);
            if ($role === '' || $name === null) {
                continue;
            }
            foreach ($needles as $needle) {
                if (str_contains($role, $needle)) {
                    $names[$name] = true;
                    break;
                }
            }
        }

        return $names !== [] ? implode('; ', array_keys($names)) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $relations
     * @param  list<string>  $types
     */
    private static function relations(array $relations, array $types): ?string
    {
        $names = [];
        foreach ($relations as $relation) {
            if (! is_array($relation)) {
                continue;
            }
            $type = strtolower((string) ($relation['type'] ?? ''));
            if (! in_array($type, $types, true)) {
                continue;
            }
            $name = self::text($relation['artist']['name'] ?? null);
            if ($name !== null) {
                $names[$name] = true;
            }
        }

        return $names !== [] ? implode('; ', array_keys($names)) : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
