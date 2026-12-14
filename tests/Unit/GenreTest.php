<?php

use App\Support\Genre;
use App\Support\Song;

it('prefers the CSV genre and never hits the network for it', function () {
    $genre = new Genre('/nonexistent/cache.json');
    $song = new Song(2, 'vid1', 'Title', 'Album', ['Artist'], 'Rock');

    expect($genre->find($song))->toBe('Rock');
});

it('scores album and artist matches', function () {
    $genre = new Genre;
    $song = new Song(2, 'vid1', 'The Winner Takes It All', 'ABBA Gold', ['ABBA']);

    expect($genre->score($song, ['collectionName' => 'ABBA Gold', 'artistName' => 'ABBA']))->toBe(70)
        ->and($genre->score($song, ['collectionName' => 'ABBA Gold: Greatest Hits (40th Anniversary Edition)', 'artistName' => 'ABBA']))->toBe(50)
        ->and($genre->score($song, ['collectionName' => 'Mamma Mia', 'artistName' => 'ABBA']))->toBe(20)
        ->and($genre->score($song, ['collectionName' => 'Something Else', 'artistName' => 'Other']))->toBe(0);
});
