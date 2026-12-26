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
- Library pages for every library you can see, listed in the sidebar: a poster grid or a sortable table, tabs such as Shows and Episodes or Artists, Albums and Tracks, an A–Z strip to jump to a letter, and more results loading as you scroll.
- Library filters with a count next to each choice: year, genre, date added, content rating, resolution, HDR, video and audio codec, audio channels, audio and subtitle language, subtitle source, file size, bitrate and container, plus artist, format and lossless for music.
- Saved views: signed-in users can save a library's filters and sort under a name, switch between them, and rename or delete them.
- Item pages for movies, shows, seasons, episodes, artists, albums and tracks, with details, media info for every version and its streams, cast and crew, seasons, episodes or tracks, links to TMDB, TVDB, IMDb and MusicBrainz, and the other libraries and servers that hold the same item. File paths are shown to admins only.
- Search across the libraries you can see, from the search field in the header or with Ctrl+K (⌘K on a Mac): quick results while you type, and a full results page with library and server filters.
- `omniscient:demo-catalog` command that fills a database with a fictional catalog, to try Omniscient without a Plex server.
- Actor, director and writer filters on movie, show and episode pages: add people by searching for them or from an item page; several people show only items with all of them. The search lists only people in the items you see, with how many items each one leaves.
- Studio filter for movies and shows, and record label filter for albums.
- Item pages link their year, content rating, genres, studio, quality pills and cast and crew to the library, filtered by that value.
- Admins see the folders of shows, seasons, artists and albums, with their file counts and sizes.
- Files filter on movie and episode pages, to find items with several versions or items split into parts.
- Audio and subtitle language filters also find streams with an unknown language and items with no audio or no subtitles; these two options always show at the top of the list.
- Sort by size and a Size column on the show, artist, album and track tabs; a show, artist or album counts all its files. Sizes appear after the next sync.
- Cast and crew show their photos from Plex, served and cached by Omniscient like posters.
- Track pages show a Tags card (album artist, release type, genres, styles, moods, record label, Last.fm listeners) and an Audio card (codec, sample rate, bit depth, bitrate, channels, loudness, ReplayGain).
- Album pages show the release type, styles, moods and the bit depth and sample rate shared by all tracks; track rows show bit depth and sample rate, with a featured artist under the title. Artist pages show styles and country.

### Changed

- Self-service password reset is only offered when a mail server is configured; otherwise an admin resets passwords.
- Dark appearance by default.
- Admins see each version's file paths inside the media info table, at the top of that version's streams, with the file name highlighted.
- Home page library cards link to their library and show when it was last synced; libraries that share a name show their server's name.
- Library sync now also stores cast and crew and more stream details (titles, languages, bitrates, frame rates, and forced and hearing-impaired subtitles). The first sync after updating reads every item's details again, so it takes longer than usual.
- Searching for actors, directors and writers in the filter is faster on large libraries.
- The last step of each sync adds up file sizes; the Sync tab shows it as "Adding up file sizes".
- Library sync now reads the full details of music tracks too. The first sync after updating reads every artist, album and track once, so it takes longer than usual on large music libraries.

[Unreleased]: https://github.com/genius257/Omniscient/commits/main
