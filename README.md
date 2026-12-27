# Songbook

Download, tag and rename the songs listed in `music.csv`. This is a
[Laravel Zero](https://laravel-zero.com) console app that runs inside a Podman
container, so nothing but Podman is needed on the host.

## Usage

Run it from the directory you want it to work on (`songbook` below is
`bin/songbook` from this checkout, or the PATH symlink from the next section):

```bash
cd ~/Music
songbook download --limit 3   # smoke test: first 3 rows
songbook download --dry-run   # print the planned names, download nothing
songbook download            # all rows
```

The current directory is mounted at `/work` and is the one the command works
on: it reads `music.csv` from there, writes the finished songs there, and keeps
all of its internal state in `./.songbook`. Running `bin/songbook ...` from inside the
Songbook project itself works the same way.

`bin/songbook test` runs the Pest test suite.

## Install with relget

Releases publish a source archive ready for [relget](https://github.com/a2way-com/relget):

```bash
relget install github.com/a2way-com/songbook
```

relget extracts the wrapper and its build context into its store and links
`songbook` into `~/.local/bin`. The `gh` CLI must be authenticated; Podman is
still required, and the image is built on first run.

## Install in PATH

`bin/songbook` is a small wrapper that runs the containerized app against the
current directory. Symlink it somewhere on your `PATH`:

```bash
ln -sf "$PWD/bin/songbook" ~/.local/bin/songbook   # ~/.local/bin must be on PATH
```

Then, from any music folder:

```bash
songbook download --limit 3
songbook download --dry-run
songbook retag          # re-tag existing files, no downloads
songbook test           # any artisan command still works
```

## The download command

```bash
bin/songbook download [options]
```

The command is always invoked by name: `songbook download`.

| option | default | meaning |
|---|---|---|
| `--csv=` | `.songbook/music.csv` | CSV file to read |
| `--out=` | `.` | output directory for the songs |
| `--limit=` | `0` (all) | process at most N rows |
| `--offset=` | `0` | skip the first N rows |
| `--dry-run` | – | only print the planned names |
| `--skip-download` | – | only tag/rename files already present |
| `--retry-failed` | – | only retry video IDs listed in `.songbook/failed.tsv` |
| `--retag` | – | removed; use `songbook retag` |
| `--cookies=` | `.songbook/cookies.txt` if present | cookies.txt passed to yt-dlp |
| `--ffmpeg-location=` | – | ffmpeg binary or directory |
| `--atomicparsley-location=` | `AtomicParsley` | AtomicParsley binary or directory |
| `--sleep=` | `1` | seconds between downloads |

For every row (empty rows dropped, IDs and titles trimmed):

1. downloads the audio from `https://www.youtube.com/watch?v=<Video ID>`
   as M4A. YouTube's AAC stream is kept as-is when available, so there is no
   re-encoding; the download is resumable through yt-dlp's archive.
2. tags it with the CSV data (title, album, all artists, album artist, the
   YouTube URL as comment) and fills the rest upstream:
   - iTunes: genre (unless the CSV has a `Genre` column), full release date,
     track and disc numbers, copyright, cover art, advisory
   - Deezer: ISRC, label, BPM, ReplayGain (`gain`), contributors (composer,
     lyricist, producer), release type, compilation
   - MusicBrainz: original release date, writers/lyricists, producer, release
     type, compilation, language, disc subtitle, sort names, ISWC, barcode,
     catalog number, release country/status/media format, and MusicBrainz IDs
     (recording, release, release group, artist, work)
   - lrclib: lyrics
   Everything is cached in `.songbook/genres.json` and
   `.songbook/metadata.json`.
3. embeds cover art: the square album artwork from a YouTube Music search
   when a confident match is found, otherwise the video thumbnail.
4. embeds lyrics from [lrclib.net](https://lrclib.net) when a match is found
   (synced LRC preferred over plain text).
5. writes the extended MP4 tags with AtomicParsley (BPM, advisory,
   compilation, sort order, and reverse-DNS atoms for ISRC, label, original
   date, lyricist, producer, language, release type, disc subtitle, ISWC,
   barcode, catalog number, release country/status, media format, ReplayGain
   and MusicBrainz IDs). Non-MP4 files skip the AtomicParsley pass and keep the
   tags ffmpeg can write directly.
6. renames it to the song title.

Duplicate titles are disambiguated in this order:

```
Title
Title (Album)
Title (Album) [VideoID]
Title (Album) [VideoID] 2      # last-resort counter
```

File names are sanitized for `/`, `:`, `?`, `"`, `*` and the other troublesome
characters, and capped at 180 UTF-8 bytes.

## Re-tagging existing files

```bash
bin/songbook retag [options]
```

`retag` scans the output directory for audio files, matches each one to a CSV
row (through `processed.tsv`, the file name, or a video-ID file name) and
rewrites its tags in place — no downloads. Options: `--csv=`, `--out=`,
`--limit=`, `--dry-run`, `--cookies=`, `--ffmpeg-location=`,
`--atomicparsley-location=`.

## Output and state

Finished songs land in the working directory (or `--out`). Everything the tool
needs for itself lives in `./.songbook`:

| file | meaning |
|---|---|
| `.songbook/archive.txt` | yt-dlp download archive (finished downloads) |
| `.songbook/processed.tsv` | video ID → final file name, tagged and renamed |
| `.songbook/failed.tsv` | video ID and error for rows to retry |
| `.songbook/genres.json` | iTunes genre cache |
| `.songbook/metadata.json` | iTunes, Deezer and MusicBrainz metadata cache |
| `.songbook/tmp/` | temporary thumbnails and tag files |

Interrupt and rerun freely: downloads resume from `archive.txt`, rows already
tagged are skipped through `processed.tsv`, and failed rows are retried on the
next run (or right away with `--retry-failed`, which drops each row from
`failed.tsv` once it succeeds).

If YouTube asks for a bot check, export cookies and pass them:

```bash
bin/songbook download --cookies=cookies.txt
```

## Development

- `application` – CLI entry point
- `app/Commands/DownloadCommand.php` – the download command (CSV parsing, retries, `.songbook` state)
- `app/Commands/RetagCommand.php` – re-tag existing files in place
- `songbook/engine` – the reusable pipeline, installed from
  [a2way-com/songbook-engine](https://github.com/a2way-com/songbook-engine) as
  a Composer VCS dependency. It provides
  `TrackProcessor` (one song end to end), `Song` (seed metadata), `Filename`
  (sanitize + duplicate naming), `YtDlp` (downloads), `YtmArt` (album art),
  `Lyrics` (lrclib), `Genre` (iTunes genre), `Metadata` (iTunes/Deezer/MusicBrainz
  aggregator), `Deezer`, `MusicBrainz`, `TrackMetadata` (the extra tags),
  `TrackMatcher` (existing files → CSV rows), `FailedList` (retry bookkeeping),
  `Text` (matching and sort names) and `Tagger` (ffmpeg + AtomicParsley
  metadata, cover and lyrics). Its tests live in that repository.
- `tests/Feature/` and `tests/Unit/` – Pest tests for the commands and plumbing
- `Containerfile` – builds the app into the image; `bin/songbook` mounts the
  directory you run it from

## License

MIT. See [LICENSE](LICENSE).
