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
| `--cookies=` | `.songbook/cookies.txt` if present | cookies.txt passed to yt-dlp |
| `--ffmpeg-location=` | – | ffmpeg binary or directory |
| `--sleep=` | `1` | seconds between downloads |

For every row (empty rows dropped, IDs and titles trimmed):

1. downloads the audio from `https://www.youtube.com/watch?v=<Video ID>`
   as M4A. YouTube's AAC stream is kept as-is when available, so there is no
   re-encoding; the download is resumable through yt-dlp's archive.
2. tags it with the CSV data: title, album, all artists, album artist, genre
   (a `Genre` column wins, otherwise an iTunes lookup cached in
   `.songbook/genres.json`), and the YouTube URL as comment.
3. embeds cover art: the square album artwork from a YouTube Music search
   when a confident match is found, otherwise the video thumbnail.
4. embeds lyrics from [lrclib.net](https://lrclib.net) when a match is found
   (synced LRC preferred over plain text).
5. renames it to the song title.

Duplicate titles are disambiguated in this order:

```
Title
Title (Album)
Title (Album) [VideoID]
Title (Album) [VideoID] 2      # last-resort counter
```

File names are sanitized for `/`, `:`, `?`, `"`, `*` and the other troublesome
characters, and capped at 180 UTF-8 bytes.

## Output and state

Finished songs land in the working directory (or `--out`). Everything the tool
needs for itself lives in `./.songbook`:

| file | meaning |
|---|---|
| `.songbook/archive.txt` | yt-dlp download archive (finished downloads) |
| `.songbook/processed.tsv` | video ID → final file name, tagged and renamed |
| `.songbook/failed.tsv` | video ID and error for rows to retry |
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
- `app/Commands/DownloadCommand.php` – the pipeline command
- `app/Support/` – `Song` (CSV rows), `Filename` (sanitize + duplicate naming),
  `YtDlp` (downloads), `YtmArt` (album art), `Lyrics` (lrclib), `Genre`
  (iTunes), `FailedList` (retry bookkeeping), `Text` (matching), `Tagger`
  (ffmpeg metadata, cover and lyrics)
- `tests/Unit/` – Pest tests for the naming, CSV, lyrics and retry logic
- `Containerfile` – builds the app into the image; `bin/songbook` mounts the
  directory you run it from
