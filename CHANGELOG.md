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

### Changed

- Self-service password reset is only offered when a mail server is configured; otherwise an admin resets passwords.
- Dark appearance by default.

[Unreleased]: https://github.com/genius257/Omniscient/commits/main
