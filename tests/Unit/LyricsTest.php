<?php

use App\Support\Lyrics;
use App\Support\Song;

function lyricsSong(): Song
{
    return new Song(2, 'vid1', 'The Winner Takes It All', 'ABBA Gold', ['ABBA']);
}

it('scores exact title and artist matches highest', function () {
    $lyrics = new Lyrics;
    $song = lyricsSong();

    expect($lyrics->score($song, ['trackName' => 'The Winner Takes It All', 'artistName' => 'ABBA']))
        ->toBe(90)
        ->and($lyrics->score($song, [
            'trackName' => 'The Winner Takes It All',
            'artistName' => 'ABBA',
            'albumName' => 'ABBA Gold',
            'syncedLyrics' => '[00:01.00] x',
        ]))->toBe(115)
        ->and($lyrics->score($song, ['trackName' => 'Mamma Mia', 'artistName' => 'ABBA']))
        ->toBe(30);
});

it('prefers synced lyrics and skips instrumentals', function () {
    $lyrics = new Lyrics;
    $song = lyricsSong();

    $results = [
        ['trackName' => 'The Winner Takes It All', 'artistName' => 'ABBA', 'plainLyrics' => 'plain'],
        ['trackName' => 'The Winner Takes It All', 'artistName' => 'ABBA', 'syncedLyrics' => '[00:01.00] synced', 'plainLyrics' => 'plain'],
        ['trackName' => 'The Winner Takes It All', 'artistName' => 'ABBA', 'instrumental' => true, 'plainLyrics' => 'nope'],
    ];

    expect($lyrics->best($song, $results))->toBe('[00:01.00] synced');
});

it('rejects weak matches', function () {
    $lyrics = new Lyrics;
    $song = lyricsSong();

    expect($lyrics->best($song, [
        ['trackName' => 'Something Else', 'artistName' => 'Someone', 'plainLyrics' => 'x'],
    ]))->toBeNull();
});
