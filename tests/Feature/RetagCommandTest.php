<?php

function withRetagDir(callable $test): void
{
    $dir = sys_get_temp_dir().'/songbook-retag-'.uniqid();
    mkdir($dir.'/.songbook', 0777, true);
    file_put_contents($dir.'/.songbook/music.csv', "Video ID,Song Title,Album Title,Artist Name 1\nvid1,Some Title,Some Album,Some Artist\n");

    $cwd = getcwd();
    chdir($dir);

    try {
        $test($dir);
    } finally {
        chdir($cwd);
        foreach (glob($dir.'/.songbook/*') ?: [] as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        foreach (glob($dir.'/*.*') ?: [] as $path) {
            unlink($path);
        }
        rmdir($dir.'/.songbook');
        rmdir($dir);
    }
}

it('lists processed files in a retag dry run', function () {
    withRetagDir(function (string $dir): void {
        file_put_contents($dir.'/.songbook/processed.tsv', "vid1\tSome Title.m4a\n");
        file_put_contents($dir.'/Some Title.m4a', 'not really audio');

        $this->artisan('retag', ['--dry-run' => true])
            ->expectsOutputToContain('Some Title.m4a')
            ->expectsOutputToContain('retagged 1 file(s)')
            ->assertSuccessful();
    });
});

it('matches existing files by their name without processed.tsv', function () {
    withRetagDir(function (string $dir): void {
        file_put_contents($dir.'/Some Title (Some Album).m4a', 'not really audio');

        $this->artisan('retag', ['--dry-run' => true])
            ->expectsOutputToContain('Some Title (Some Album).m4a')
            ->expectsOutputToContain('retagged 1 file(s)')
            ->assertSuccessful();
    });
});
