<?php

use App\Support\Deezer;
use App\Support\Metadata;
use App\Support\MusicBrainz;
use App\Support\Song;
use App\Support\Text;
use App\Support\TrackMetadata;

it('reads the full date, positions and copyright out of iTunes results', function () {
    $metadata = TrackMetadata::fromItunes([
        'releaseDate' => '1980-11-03T08:00:00Z',
        'trackNumber' => 2,
        'trackCount' => 11,
        'discNumber' => 1,
        'discCount' => 2,
    ], [
        'copyright' => '℗ 1980 Polar Music International AB',
    ]);

    expect($metadata->date)->toBe('1980-11-03')
        ->and($metadata->track)->toBe('2/11')
        ->and($metadata->disc)->toBe('1/2')
        ->and($metadata->copyright)->toBe('℗ 1980 Polar Music International AB');
});

it('leaves the tags it cannot find empty', function () {
    $metadata = TrackMetadata::fromItunes(['trackNumber' => 3]);

    expect($metadata->date)->toBeNull()
        ->and($metadata->track)->toBe('3')
        ->and($metadata->disc)->toBeNull()
        ->and($metadata->copyright)->toBeNull();
});

it('scores song results by title, album and artist', function () {
    $metadata = new Metadata('/nonexistent/cache.json');
    $song = new Song(2, 'vid1', 'The Winner Takes It All', 'Super Trouper', ['ABBA']);

    expect($metadata->score($song, ['trackName' => 'The Winner Takes It All', 'collectionName' => 'Super Trouper', 'artistName' => 'ABBA']))->toBe(95)
        ->and($metadata->score($song, ['trackName' => 'The Winner Takes It All', 'artistName' => 'ABBA']))->toBe(70)
        ->and($metadata->score($song, ['trackName' => 'Mamma Mia', 'artistName' => 'Other']))->toBe(0);
});

it('scores album results by album and artist', function () {
    $metadata = new Metadata('/nonexistent/cache.json');
    $song = new Song(2, 'vid1', 'The Winner Takes It All', 'Super Trouper', ['ABBA']);

    expect($metadata->scoreAlbum($song, ['collectionName' => 'Super Trouper', 'artistName' => 'ABBA']))->toBe(70)
        ->and($metadata->scoreAlbum($song, ['collectionName' => 'Arrival', 'artistName' => 'ABBA']))->toBe(20);
});

it('reads Deezer track and album fields', function () {
    $metadata = TrackMetadata::fromDeezer([
        'isrc' => 'SEAYD8001020',
        'bpm' => 127.2,
        'release_date' => '1980-11-03',
        'track_position' => 2,
        'disk_number' => 1,
        'explicit_lyrics' => true,
        'contributors' => [
            ['name' => 'Benny Andersson', 'role' => 'Composer'],
            ['name' => 'Björn Ulvaeus', 'role' => 'Lyricist'],
            ['name' => 'Benny Andersson', 'role' => 'Producer'],
        ],
    ], [
        'label' => 'Polar Music International AB',
        'record_type' => 'album',
        'contributors' => [['name' => 'Agnetha Fältskog', 'role' => 'Producer']],
    ]);

    expect($metadata->isrc)->toBe('SEAYD8001020')
        ->and($metadata->label)->toBe('Polar Music International AB')
        ->and($metadata->bpm)->toBe('127')
        ->and($metadata->date)->toBe('1980-11-03')
        ->and($metadata->track)->toBe('2')
        ->and($metadata->disc)->toBe('1')
        ->and($metadata->composer)->toBe('Benny Andersson')
        ->and($metadata->lyricist)->toBe('Björn Ulvaeus')
        ->and($metadata->producer)->toBe('Benny Andersson; Agnetha Fältskog')
        ->and($metadata->releaseType)->toBe('Album')
        ->and($metadata->advisory)->toBe('explicit');
});

it('reads replay gain from Deezer', function () {
    $metadata = TrackMetadata::fromDeezer(['gain' => -12.4, 'bpm' => 0]);

    expect($metadata->replayGain)->toBe('-12.4')
        ->and($metadata->bpm)->toBeNull();
});

it('reads MusicBrainz recording, work and release fields', function () {
    $metadata = TrackMetadata::fromMusicBrainz([
        'id' => 'rec-1',
        'first-release-date' => '1980-07-25',
        'isrcs' => ['SEAYD8001020'],
        'artist-credit' => [['artist' => ['id' => 'artist-1', 'sort-name' => 'ABBA']]],
        'relations' => [
            ['type' => 'producer', 'artist' => ['name' => 'Benny Andersson']],
        ],
    ], [
        'id' => 'work-1',
        'iswcs' => ['T-000.006.419-6'],
        'languages' => ['eng'],
        'relations' => [
            ['type' => 'writer', 'artist' => ['name' => 'Benny Andersson']],
            ['type' => 'writer', 'artist' => ['name' => 'Björn Ulvaeus']],
            ['type' => 'lyricist', 'artist' => ['name' => 'Björn Ulvaeus']],
        ],
    ], [
        'id' => 'release-1',
        'date' => '1980-11-03',
        'country' => 'SE',
        'status' => 'Official',
        'barcode' => '602517247321',
        'label-info' => [[
            'catalog-number' => 'POLS 348',
            'label' => ['name' => 'Polar Music International AB'],
        ]],
        'release-group' => [
            'id' => 'group-1',
            'primary-type' => 'Album',
            'secondary-types' => ['Compilation'],
        ],
        'media' => [['format' => 'CD', 'title' => 'Disc One']],
    ]);

    expect($metadata->date)->toBe('1980-11-03')
        ->and($metadata->originalDate)->toBe('1980-07-25')
        ->and($metadata->isrc)->toBe('SEAYD8001020')
        ->and($metadata->label)->toBe('Polar Music International AB')
        ->and($metadata->composer)->toBe('Benny Andersson; Björn Ulvaeus')
        ->and($metadata->lyricist)->toBe('Björn Ulvaeus')
        ->and($metadata->producer)->toBe('Benny Andersson')
        ->and($metadata->sortArtist)->toBe('ABBA')
        ->and($metadata->sortAlbumArtist)->toBe('ABBA')
        ->and($metadata->language)->toBe('eng')
        ->and($metadata->releaseType)->toBe('Album')
        ->and($metadata->compilation)->toBe('1')
        ->and($metadata->discSubtitle)->toBe('Disc One')
        ->and($metadata->iswc)->toBe('T-000.006.419-6')
        ->and($metadata->barcode)->toBe('602517247321')
        ->and($metadata->catalogNumber)->toBe('POLS 348')
        ->and($metadata->releaseCountry)->toBe('SE')
        ->and($metadata->releaseStatus)->toBe('Official')
        ->and($metadata->mediaFormat)->toBe('CD')
        ->and($metadata->mbRecordingId)->toBe('rec-1')
        ->and($metadata->mbReleaseId)->toBe('release-1')
        ->and($metadata->mbReleaseGroupId)->toBe('group-1')
        ->and($metadata->mbArtistId)->toBe('artist-1')
        ->and($metadata->mbWorkId)->toBe('work-1');
});

it('merges upstream metadata in priority order', function () {
    $merged = TrackMetadata::merge(
        new TrackMetadata(date: '1980-11-03', advisory: 'explicit'),
        new TrackMetadata(date: '1992-09-21', isrc: 'SEAYD8001020', label: 'Polar'),
        new TrackMetadata(isrc: 'OTHER', bpm: '127'),
    );

    expect($merged->date)->toBe('1980-11-03')
        ->and($merged->isrc)->toBe('SEAYD8001020')
        ->and($merged->label)->toBe('Polar')
        ->and($merged->bpm)->toBe('127')
        ->and($merged->advisory)->toBe('explicit');
});

it('scores Deezer and MusicBrainz results and derives sort names', function () {
    $song = new Song(2, 'vid1', 'The Winner Takes It All', 'Super Trouper', ['ABBA']);

    expect((new Deezer)->score($song, [
        'title' => 'The Winner Takes It All',
        'album' => ['title' => 'Super Trouper'],
        'artist' => ['name' => 'ABBA'],
    ]))->toBe(95)
        ->and((new MusicBrainz)->score($song, [
            'title' => 'The Winner Takes It All',
            'artist-credit' => [['name' => 'ABBA']],
            'releases' => [['title' => 'Super Trouper']],
        ]))->toBe(90)
        ->and(Text::sortName('The Winner Takes It All'))->toBe('Winner Takes It All, The')
        ->and(Text::sortName('ABBA'))->toBe('ABBA');
});
