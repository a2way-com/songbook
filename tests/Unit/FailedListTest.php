<?php

use App\Support\FailedList;

it('records, deduplicates and removes failed rows', function () {
    $path = tempnam(sys_get_temp_dir(), 'failed').'.tsv';
    $list = new FailedList($path);

    expect($list->ids())->toBe([]);

    $list->record('abc', 'first error');
    $list->record('def', "second\nerror");
    $list->record('abc', 'retried error');

    expect(array_keys($list->ids()))->toBe(['def', 'abc'])
        ->and(file_get_contents($path))->toBe("def\tsecond error\nabc\tretried error\n");

    $list->remove('abc');

    expect(array_keys($list->ids()))->toBe(['def']);

    $list->remove('def');

    expect($list->ids())->toBe([])
        ->and(is_file($path))->toBeFalse();
});
