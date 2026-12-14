FROM docker.io/library/php:8.6-cli

# ffmpeg: audio extraction, tagging and cover art
# atomicparsley: extended MP4 tags (ISRC, BPM, sort order, credits)
# unzip/curl: Composer, yt-dlp and deno
RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg atomicparsley unzip curl ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=docker.io/library/composer:2 /usr/bin/composer /usr/bin/composer

# yt-dlp standalone binary (bundles its own Python)
RUN curl -fsSL -o /usr/local/bin/yt-dlp \
        https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp_linux \
    && chmod +x /usr/local/bin/yt-dlp

# deno: yt-dlp's default JS runtime for YouTube's player challenges.
# Without it YouTube withholds formats for some videos.
RUN curl -fsSL -o /tmp/deno.zip \
        https://github.com/denoland/deno/releases/latest/download/deno-x86_64-unknown-linux-gnu.zip \
    && unzip /tmp/deno.zip -d /usr/local/bin \
    && rm /tmp/deno.zip

# The app lives in the image. At runtime the host working directory is
# mounted and holds only music.csv, the songs and .songbook/.
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts
COPY . .
RUN composer dump-autoload --optimize --no-scripts

WORKDIR /work
ENTRYPOINT ["php", "/app/application"]
