<?php

use App\Support\Filename;

it('sanitizes characters that are illegal in file names', function () {
    expect(Filename::sanitize('What Is Love (12" Mix)'))->toBe("What Is Love (12' Mix)")
        ->and(Filename::sanitize('A/B: C?'))->toBe('A-B - C')
        ->and(Filename::sanitize('..'))->toBe('untitled');
});

it('keeps a leading dash from looking like a flag', function () {
    expect(Filename::sanitize('-DUoP6iDr6E'))->toBe('_-DUoP6iDr6E');
});

it('caps very long names at a UTF-8 character boundary', function () {
    $name = Filename::sanitize(str_repeat('දියවන්නා ', 30));

    expect(strlen($name))->toBeLessThanOrEqual(Filename::MAX_BYTES)
        ->and(mb_check_encoding($name, 'UTF-8'))->toBeTrue();
});

it('disambiguates duplicates by album, then video ID, then counter', function () {
    $used = [];
    $pick = function (string $album, string $id) use (&$used): string {
        $name = Filename::pick('Unstoppable', $album, $id, $used);
        $used[mb_strtolower($name)] = true;

        return $name;
    };

    expect($pick('Unstoppable', 'id1'))->toBe('Unstoppable')
        ->and($pick('This Is Acting (Deluxe Version)', 'id2'))
        ->toBe('Unstoppable (This Is Acting (Deluxe Version))')
        ->and($pick('Unstoppable', 'id3'))->toBe('Unstoppable (Unstoppable)')
        ->and($pick('Unstoppable', 'id4'))->toBe('Unstoppable (Unstoppable) [id4]')
        ->and($pick('Unstoppable', 'id4'))->toBe('Unstoppable (Unstoppable) [id4] 2');
});

it('falls back to the video ID when there is no album', function () {
    $used = ['some title' => true];

    expect(Filename::pick('Some Title', '', 'vid1', $used))->toBe('Some Title [vid1]');
});
