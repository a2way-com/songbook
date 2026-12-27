# Agent guide

## Environment

- Everything runs in the container through `bin/songbook`; do not install
  system packages on the host.
- When the current environment cannot run containers, verify changes with a
  local PHP toolchain and leave image builds to the host.

## Code

- Laravel Zero (PHP 8.3+). Commands go in `app/Commands`. The reusable download,
  metadata and tagging logic lives in the separate
  [`songbook/engine`](https://github.com/a2way-com/songbook-engine) package
  (Composer VCS dependency, namespace `Songbook\Engine`) as small `final`
  classes with focused responsibilities. Keep engine changes in its repository
  and free of Laravel dependencies.
- External binaries (yt-dlp, ffmpeg) are invoked through Symfony Process, and
  any tool path must be overridable by an option instead of assumed.
- Keep internal state under `./.songbook` in the working directory; never
  write bookkeeping next to the songs.
- Tests are Pest: pure logic in `tests/Unit`, command plumbing in
  `tests/Feature`. Run them with `bin/songbook test`.
- Match the existing style (Pint) and keep changes consistent with the
  surrounding code.

## Safety

- Never commit user data: downloads, cookies, `.songbook/`.
- Never rewrite a finished audio file without a replacement cover: remuxing
  without art strips the existing one.
- Network lookups (YouTube Music, lrclib, iTunes, YouTube) are untrusted:
  handle failure by falling back or skipping, never by crashing the run.
