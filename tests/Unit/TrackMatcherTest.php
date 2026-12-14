<?php

use App\Support\Song;
use App\Support\TrackMatcher;

it('matches processed names, filename candidates and video IDs', function () {
    $song = new Song(2, 'vid1', 'Some Title', 'Some Album', ['Some Artist']);
    $matcher = new TrackMatcher([$song], ['vid1' => 'Some Title.m4a']);

    expect($matcher->match('Some Title.m4a')?->videoId)->toBe('vid1')
        ->and($matcher->match('Some Title (Some Album).m4a')?->videoId)->toBe('vid1')
        ->and($matcher->match('Some Title (Some Album) [vid1] 2.m4a')?->videoId)->toBe('vid1')
        ->and($matcher->match('vid1.m4a')?->videoId)->toBe('vid1')
        ->and($matcher->match('Other.m4a'))->toBeNull();
});
