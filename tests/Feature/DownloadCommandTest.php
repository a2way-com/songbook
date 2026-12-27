<?php

function withDownloadDir(string $csv, callable $test): void
{
    $dir = sys_get_temp_dir().'/songbook-download-'.uniqid();
    mkdir($dir.'/.songbook', 0777, true);
    file_put_contents($dir.'/.songbook/music.csv', $csv);

    $cwd = getcwd();
    chdir($dir);

    try {
        $test($dir);
    } finally {
        chdir($cwd);
        foreach (scandir($dir.'/.songbook') ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                is_dir($dir.'/.songbook/'.$entry) ? rmdir($dir.'/.songbook/'.$entry) : unlink($dir.'/.songbook/'.$entry);
            }
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_file($dir.'/'.$entry)) {
                unlink($dir.'/'.$entry);
            }
        }
        rmdir($dir.'/.songbook');
        rmdir($dir);
    }
}

it('prints planned names in a download dry run', function () {
    $csv = "Video ID,Song Title,Album Title,Artist Name 1\n"
        ."vid1,Some Title,Some Album,Some Artist\n"
        ."vid2,Some Title,Some Album,Other Artist\n";

    withDownloadDir($csv, function (): void {
        $this->artisan('download', ['--dry-run' => true])
            ->expectsOutputToContain("vid1 'Some Title' -> Some Title.m4a (download)")
            ->expectsOutputToContain("vid2 'Some Title' -> Some Title (Some Album).m4a (download)")
            ->assertSuccessful();
    });
});

it('skips rows already recorded in processed.tsv', function () {
    $csv = "Video ID,Song Title,Album Title,Artist Name 1\n"
        ."vid1,Some Title,Some Album,Some Artist\n"
        ."vid2,Other Song,Other Album,Other Artist\n";

    withDownloadDir($csv, function (string $dir): void {
        file_put_contents($dir.'/.songbook/processed.tsv', "vid1\tSome Title.m4a\n");

        $this->artisan('download', ['--dry-run' => true])
            ->doesntExpectOutputToContain('vid1')
            ->expectsOutputToContain("vid2 'Other Song' -> Other Song.m4a (download)")
            ->assertSuccessful();
    });
});
