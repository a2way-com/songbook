<?php

namespace App\Support;

/**
 * failed.tsv: one "video ID<TAB>error" line per row that still needs a retry.
 *
 * Keeping it a set (rather than an append-only log) means a successful retry
 * removes the row, and a repeated failure does not pile up duplicates.
 */
final class FailedList
{
    public function __construct(private readonly string $path) {}

    /**
     * @return array<string, true>
     */
    public function ids(): array
    {
        $ids = [];
        foreach ($this->lines() as $line) {
            $ids[explode("\t", $line)[0]] = true;
        }

        return $ids;
    }

    public function record(string $videoId, string $error): void
    {
        $this->remove($videoId);
        $error = str_replace(["\r", "\n", "\t"], ' ', $error);
        file_put_contents($this->path, "{$videoId}\t{$error}\n", FILE_APPEND);
    }

    public function remove(string $videoId): void
    {
        $lines = $this->lines();
        $kept = array_values(array_filter(
            $lines,
            fn (string $line): bool => explode("\t", $line)[0] !== $videoId,
        ));
        if (count($kept) === count($lines)) {
            return;
        }
        if ($kept === []) {
            @unlink($this->path);

            return;
        }
        file_put_contents($this->path, implode("\n", $kept)."\n");
    }

    /**
     * @return list<string>
     */
    private function lines(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        return file($this->path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    }
}
