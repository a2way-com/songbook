# Changelog

## Unreleased

## v0.1.0 - 2026-12-16

### Added

- `download` command: fetches each `music.csv` row from YouTube as M4A, tags it, embeds cover art and lyrics, and renames it to the song title.
- `retag` command: rewrites the tags of existing audio files in place, without downloading.
- Metadata filled from iTunes, Deezer and MusicBrainz: full release and original dates, track/disc numbers and subtitles, copyright, ISRC, label, BPM, ReplayGain, composer/lyricist/producer credits, release type, country, status and media format, language, sort names, advisory and compilation flags, ISWC, barcode, catalog number and MusicBrainz IDs.
- Lyrics from lrclib.net, and cover art from YouTube Music search (top result card preferred, artist match required) with the video thumbnail as fallback.
- Extended MP4 tags written with AtomicParsley: BPM, advisory, sort order, and reverse-DNS atoms for the remaining fields.
- `bin/songbook` Podman wrapper: builds the image and runs it against the current directory, keeping state in `./.songbook`.
- Pest test suite, GitHub Actions CI, Dependabot, and a relget-compatible release workflow.
- MIT license.
