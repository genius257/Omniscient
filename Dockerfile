# syntax=docker/dockerfile:1

# linuxserver.io alpine-nginx base (Alpine 3.24, nginx 1.30.9, PHP 8.5.13, s6-overlay v3),
# pinned to an exact build tag and its multi-arch index digest. LSIO publishes no release
# notes for base images, so bump this deliberately and re-test the container.
# https://github.com/linuxserver/docker-baseimage-alpine-nginx
ARG BASE_IMAGE=ghcr.io/linuxserver/baseimage-alpine-nginx:3.24-1.30.9-r0_8.5.13-r0-ls33@sha256:d72df6c8468c0ac9bfb19114dcc6e5129ff6a32dd713536bb75199d427e2d955

# ---------------------------------------------------------------------------
# PHP runtime shared by the build and final stages: the PHP extensions Laravel
# needs on top of the base (SQLite, MySQL/MariaDB and PostgreSQL drivers).
# ---------------------------------------------------------------------------
FROM ${BASE_IMAGE} AS php

RUN \
  echo "**** install php extensions ****" && \
  apk add --no-cache \
    php85-bcmath \
    php85-dom \
    php85-intl \
    php85-pcntl \
    php85-pdo \
    php85-pdo_mysql \
    php85-pdo_pgsql \
    php85-pdo_sqlite \
    php85-posix \
    php85-sodium \
    php85-tokenizer \
    php85-xmlreader

# ---------------------------------------------------------------------------
# Build stage: Composer dependencies and front-end assets. The Wayfinder Vite
# plugin runs artisan during `npm run build`, so this stage needs PHP and Node.
# ---------------------------------------------------------------------------
FROM php AS build

ENV COMPOSER_ALLOW_SUPERUSER=1 \
  COMPOSER_NO_INTERACTION=1 \
  VITE_APP_NAME=Omniscient

RUN \
  echo "**** install build packages ****" && \
  apk add --no-cache \
    nodejs \
    npm

WORKDIR /build

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-scripts --prefer-dist --no-progress

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN \
  composer install --no-dev --optimize-autoloader --prefer-dist --no-progress && \
  npm run build && \
  echo "**** remove build-only files ****" && \
  rm -rf \
    .npmrc \
    node_modules \
    package-lock.json \
    package.json \
    public/hot \
    tsconfig.json \
    vite.config.ts

# ---------------------------------------------------------------------------
# Final image
# ---------------------------------------------------------------------------
FROM php

COPY docker/root/ /
COPY --from=build /build /app/www

RUN \
  echo "**** make service scripts executable ****" && \
  chmod +x \
    /etc/s6-overlay/s6-rc.d/init-omniscient-config/run \
    /etc/s6-overlay/s6-rc.d/svc-queue-worker/run \
    /etc/s6-overlay/s6-rc.d/svc-scheduler/run \
    /usr/local/bin/artisan && \
  echo "**** move writable app paths to /config ****" && \
  mv /app/www/storage /defaults/storage && \
  ln -s /config/storage /app/www/storage && \
  ln -s /config/.env /app/www/.env

ARG APP_VERSION=dev
ARG VCS_REF=

ENV APP_VERSION="${APP_VERSION}" \
  LSIO_FIRST_PARTY=false

RUN printf 'Omniscient version: %s\nRevision: %s\n' "${APP_VERSION}" "${VCS_REF:-unknown}" > /build_version

# replaces the labels inherited from the linuxserver.io base image
LABEL maintainer="genius257" \
  build_version="Omniscient version: ${APP_VERSION}" \
  org.opencontainers.image.title="Omniscient" \
  org.opencontainers.image.description="Read-only, self-hosted companion web app for Plex." \
  org.opencontainers.image.authors="genius257" \
  org.opencontainers.image.vendor="genius257" \
  org.opencontainers.image.url="https://github.com/genius257/Omniscient" \
  org.opencontainers.image.documentation="https://github.com/genius257/Omniscient" \
  org.opencontainers.image.source="https://github.com/genius257/Omniscient" \
  org.opencontainers.image.licenses="MIT" \
  org.opencontainers.image.version="${APP_VERSION}" \
  org.opencontainers.image.ref.name="${APP_VERSION}" \
  org.opencontainers.image.revision="${VCS_REF}"

EXPOSE 80
VOLUME /config

HEALTHCHECK --interval=30s --timeout=5s --start-period=120s --retries=3 \
  CMD curl -fsS -o /dev/null http://localhost/up || exit 1
