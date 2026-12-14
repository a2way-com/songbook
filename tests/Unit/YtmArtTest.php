<?php

use App\Support\Song;
use App\Support\YtmArt;

function ytmSong(string $title, string $album = '', array $artists = []): Song
{
    return new Song(2, 'vid1', $title, $album, $artists);
}

it('normalizes text for matching', function () {
    expect(YtmArt::normalize('The Winner Takes It All'))->toBe('the winner takes it all')
        ->and(YtmArt::normalize('Tu Hi Meri Shab Hai (From "Gangster")'))
        ->toBe('tu hi meri shab hai from gangster');
});

it('scores title, album and artist matches', function () {
    $art = new YtmArt;
    $song = ytmSong('The Winner Takes It All', 'ABBA Gold', ['ABBA', 'Björn Ulvaeus']);

    expect($art->score($song, 'The Winner Takes It All Song ABBA'))->toBe(80)
        ->and($art->score($song, 'ABBA Gold The Winner Takes It All ABBA'))->toBe(120)
        ->and($art->score($song, 'Mamma Mia ABBA'))->toBe(20)
        ->and($art->score($song, 'The Winner Takes It All Song ABBA'))->toBeGreaterThanOrEqual(YtmArt::MIN_SCORE);
});

it('rejects a title match from a different artist', function () {
    $art = new YtmArt;
    $song = ytmSong('The Winner Takes It All', 'Super Trouper', ['ABBA']);

    expect($art->score($song, 'The Winner Takes It All Song Susan Boyle'))->toBe(0)
        ->and($art->score($song, 'Super Trouper Album ABBA 2001'))->toBe(60);
});

it('extracts song rows and ignores video thumbnails', function () {
    $response = ['contents' => ['musicResponsiveListItemRenderer' => [
        'flexColumns' => [
            ['musicResponsiveListItemFlexColumnRenderer' => ['text' => ['runs' => [
                ['text' => 'The Winner Takes It All'],
                ['text' => 'Song'],
                ['text' => 'ABBA'],
            ]]]],
        ],
        'thumbnail' => ['musicThumbnailRenderer' => ['thumbnail' => ['thumbnails' => [
            ['url' => 'https://yt3.googleusercontent.com/art=w60-h60-l90-rj'],
            ['url' => 'https://yt3.googleusercontent.com/art=w120-h120-l90-rj'],
        ]]]],
    ]]];

    $rows = (new YtmArt)->rows($response);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['text'])->toBe('The Winner Takes It All Song ABBA')
        ->and($rows[0]['thumbnails'])->toHaveCount(2);
});

it('extracts the top result card row', function () {
    $response = ['contents' => ['musicCardShelfRenderer' => [
        'title' => ['runs' => [['text' => 'The Winner Takes It All']]],
        'subtitle' => ['runs' => [['text' => 'Song'], ['text' => ' • '], ['text' => 'ABBA']]],
        'thumbnail' => ['musicThumbnailRenderer' => ['thumbnail' => ['thumbnails' => [
            ['url' => 'https://yt3.googleusercontent.com/art=w60-h60-l90-rj'],
            ['url' => 'https://yt3.googleusercontent.com/art=w120-h120-l90-rj'],
        ]]]],
    ]]];

    $rows = (new YtmArt)->rows($response);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['text'])->toBe('The Winner Takes It All Song • ABBA')
        ->and($rows[0]['thumbnails'])->toHaveCount(2);
});

it('requests a large version of the largest thumbnail', function () {
    $art = new YtmArt;

    expect($art->largest([
        'https://yt3.googleusercontent.com/x=w60-h60-l90-rj',
        'https://yt3.googleusercontent.com/x=w120-h120-l90-rj',
    ]))->toBe('https://yt3.googleusercontent.com/x=w544-h544-l90-rj')
        ->and($art->largest([]))->toBeNull();
});
