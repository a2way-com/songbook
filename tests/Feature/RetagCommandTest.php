<?php

it('lists processed files in a retag dry run', function () {
    $dir = sys_get_temp_dir().'/songbook-retag-'.uniqid();
    mkdir($dir.'/.songbook', 0777, true);
    file_put_contents($dir.'/.songbook/music.csv', "Video ID,Song Title,Album Title,Artist Name 1\nvid1,Some Title,Some Album,Some Artist\n");
    file_put_contents($dir.'/.songbook/processed.tsv', "vid1\tSome Title.m4a\n");
    file_put_contents($dir.'/Some Title.m4a', 'not really audio');

    $cwd = getcwd();
    chdir($dir);

    try {
        $this->artisan('download', ['--retag' => true, '--dry-run' => true])
            ->expectsOutputToContain('Some Title.m4a')
            ->assertSuccessful();
    } finally {
        chdir($cwd);
        unlink($dir.'/Some Title.m4a');
        unlink($dir.'/.songbook/music.csv');
        unlink($dir.'/.songbook/processed.tsv');
        rmdir($dir.'/.songbook/tmp');
        rmdir($dir.'/.songbook');
        rmdir($dir);
    }
});
