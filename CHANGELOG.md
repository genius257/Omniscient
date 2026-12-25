# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Laravel 13 application foundation with Inertia 3, React 19 and TypeScript, rendered client-side only.
- User accounts with login, registration, password reset, two-factor authentication, passkeys and password confirmation.
- Continuous integration: code style, static analysis, type checks, asset build, and tests on PHP 8.4 and 8.5 against SQLite, MariaDB and PostgreSQL.
- This changelog.
- Docker image (`ghcr.io/genius257/omniscient`, amd64) that runs the web server, queue worker and scheduler, keeps all data in `/config`, and supports `PUID`, `PGID` and `UMASK`.
- Image publishing to GitHub Container Registry: `edge` from `main`; `X.Y.Z`, `X.Y` and `latest` from version tags.
- Unraid template (`unraid/omniscient.xml`).
- First-run setup: keep SQLite or switch to MariaDB, MySQL or PostgreSQL, create the admin account, and set preferences.
- Roles (guest, user, admin), optional guest browsing, and registration modes: open, invite only (single-use invite links) or closed.
- Admin area for users, invites and install settings (time zone, guest browsing, registration mode, TMDB API key).
- `omniscient:reset-password` command to recover a locked-out account.
- "Report a bug" and "Source on GitHub" links, and a bug report template on GitHub.
- Link Plex servers from the admin area: sign in with Plex in a popup, pick a server and the address Omniscient should use (each address is tested from the Omniscient server), or enter a URL and token by hand. Tokens are stored encrypted.
- Per-library settings on the Servers tab: choose which libraries Omniscient reads and the minimum role (guest, user or admin) that can see each one. Libraries added in Plex later stay off until an admin turns them on.
- Diagnostics export in the admin area: a scrubbed JSON sample of chosen libraries, with optional anonymization, previewed before download and never sent anywhere.
- Library sync: Omniscient keeps its own index of every library that has sync turned on, with a quick sync every 15 minutes (adjustable), a full sync every night, and "Sync now".
- Sync tab in the admin area: the sync schedule, each library's item counts, last sync, progress and errors, and recent sync runs with their added, updated and removed counts in colour.
- The home page lists the libraries you can see with their item counts, shows the progress of a running sync, and says when a server is linked but nothing has been synced yet.
- `omniscient:sync` command to start a sync from the command line.
- Posters and backgrounds are served and cached by Omniscient, so server addresses and tokens never reach the browser.

### Changed

- Self-service password reset is only offered when a mail server is configured; otherwise an admin resets passwords.
- Dark appearance by default.

[Unreleased]: https://github.com/genius257/Omniscient/commits/main
