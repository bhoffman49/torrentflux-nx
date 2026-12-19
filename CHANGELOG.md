# Changelog

All notable changes to TorrentFlux NX are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/), and versions follow [Semantic Versioning](https://semver.org/).

TorrentFlux NX is a modern rebuild of **TorrentFlux 2.4** (2008, by Qrome and contributors).
It is not related to the TorrentFlux-b4rt or TorrentFlux-NG forks.
The original 2.x history is kept in [CHANGELOG-2.4.txt](CHANGELOG-2.4.txt).

## [1.2.0] — 2026-12-19

### Added
- **Phone layout.** Every page fits a phone screen. One shared stylesheet (`phone.css`) turns the torrent list,
  Directory, History, Messages and Search results into cards, folds the top menu behind a Menu button and stacks
  the two-column pages. Wide admin tables swipe sideways. Desktop is unchanged, and every theme keeps its colours.
- **battery theme**: neutral charcoal with one teal accent, title-case headings, Inter Tight (Regular 400 body text), teal line icons.
  It is built from walnut by `docs/theme-tools/battery/build-from-walnut.py`.

### Changed
- The Docker image now installs **Transmission 4.1.5** from Debian backports instead of Debian 13's 4.1.0 beta,
  which brings the 4.1.1-4.1.5 bug and security fixes. Native installs (`install.sh`) still use whatever the
  distribution ships.
- The footer shows the Transmission version doing the downloading (for example "TorrentFlux NX 1.2.0 ·
  Transmission 4.1.5") instead of "based on TorrentFlux 2.4". The 2.4 credit stays in the README and NOTICE.

### Removed
- The **mint** theme (replaced by battery). A user who still had mint selected gets the default theme.

### Security
These gaps date back to TorrentFlux 2.4. Each one needed a logged-in account.
- **Start** now checks the torrent's owner on the server. Before, the Run/Seed buttons were only hidden from other
  users, so anyone logged in could start another user's torrent by typing its address. The name must now be a plain
  `.torrent` file that exists in the torrent folder. Before, `../` could point the client at a file outside it.
- **Stop** is limited to the torrent's owner or an admin. The admin's force-stop only kills the process that is
  running that torrent. Before, it ran `kill` on any process number it was given, so the web server or Transmission
  could be stopped. Its return address is now fixed to the admin queue page.
- **Remove from queue** is limited to the torrent's owner or an admin.
- Refused attempts are written to the activity log.

### Fixed
- Torrents whose names contain `..` (for example `9.7.0..x64.torrent`) could not be deleted, started or opened in
  Details.
- The message compose box no longer puts line breaks into a message where the box happened to wrap.
- A torrent with no upload record (for example a .torrent copied straight into the folder) logged a "Reset Owner"
  row with an empty owner on every page view when the super admin's user level was above 2. The super admin is now
  found by level 2 or higher (as `IsSuperAdmin()` already did), and an empty owner is never logged.
- BitTorrent v2 / hybrid torrents (for example NixOS images) showed 0 KB in the list and a blank Run window and
  Details page: the torrent reader took the empty file name v2 uses in its file tree for a read error. It now only
  stops on a real error, and a .torrent that truly can't be read shows a message instead of a blank page.
- Search: Copy Magnet failed when the link had to be looked up first (Internet Archive), because browsers only allow
  a copy during the click itself - Safari on iPhone most strictly. The copy is now handed to the browser while the
  lookup runs; if the browser still refuses, the link appears selected under the buttons to copy by hand.
- battery: secondary buttons (Copy Magnet, Cancel, Close) have a teal outline instead of looking greyed out.
- Docker: `docker compose up -d --build` no longer sends `data/` (your downloads) and `state/` into the image
  build. A new `.dockerignore` keeps the build to `html/`, `sql/` and `docker/`, so an upgrade with gigabytes of
  downloads no longer stalls.

## [1.1.1] — 2026-11-06

### Fixed
- tabby theme: the Drive Space, Server Stats and All icons on the main page looked blurry. They are now drawn
  at 48px like the theme's other icons.

## [1.1.0] — 2026-11-06

### Added
- **Torrent search.** Search sits in the top menu, between Directory and History. It searches every source at once
  and lists the results in one table that you can sort by name, size, seeds, leechers or source. **Copy Magnet** puts
  the magnet link on the clipboard, **Add** puts the torrent in your list, and the name links to the source's page.
  See [docs/SEARCH.md](docs/SEARCH.md).
- **Search sources are plug-ins** in `html/searchEngines/`, all returning the same result format. Two are included:
  - **Internet Archive:** public domain and openly licensed films, music, software and books, through the
    official search API. No setup needed.
  - **Torznab:** your own Prowlarr or Jackett. Feeds are searched in parallel, a slow feed is skipped after
    30 seconds, and the API key stays on the server.
- **Admin > search:** turn Search on or off, turn each source on or off, and enter and test the Torznab feeds.
- **tabby theme:** a late-1990s desktop with a blue desktop, grey bevelled windows, yellow title tabs and the
  Haiku project's icons (MIT license, see NOTICE).

### Fixed
- The Drive Space, Server Stats and All icons on the main page were smaller than the other icons in their row.
- The Queue Settings page was titled "Search Settings".

### Upgrading from 1.0.0
- No database change is needed. Search is on after the upgrade, with the Internet Archive as its only source,
  until you change it under Admin > search.
- Replace the code as described in the README's **Upgrading** section. `state/` and `data/` are kept.

## [1.0.0] — 2026-10-28

Everything below is new or changed compared with TorrentFlux 2.4.

### Platform
- Runs on **PHP 8.x** (tested on 8.4). The 2008 code was ported and swept for PHP 8 type errors, argument order, quoting and undefined keys.
- **SQLite** is the database. No MySQL or PostgreSQL server needed.
- Two install routes: **Docker Compose** or a native `install.sh`, both finished by a web **installer.php**. It checks the requirements, creates the database and admin account, writes `config.php`, then locks itself.
- No hard-coded paths: the database, data folder, Transmission port and PHP binary are all settings.

### Torrent engine
- **Transmission** replaces BitTornado and Python. A small PHP bridge drives transmission-daemon over RPC, so TorrentFlux's pages, queue and process checks work unchanged.
- Python-free replacements for Make Torrent, torrent details and the queue manager (`transmission-create`, `transmission-show`, and a PHP queue manager).
- **Magnet links** work. Each magnet is turned into a .torrent through Transmission before it is added.
- **Seeding what you already have:** a torrent made from a file in a sub-folder finds the data, verifies it and seeds it instead of downloading again.
- Choosing files works: unticked files are skipped, and you can change them later from Torrent Details.

### New features
- **Live torrent list:** the list and drive space update every 5 seconds without reloading the page.
- **Run Torrent, Make Torrent, Torrent Details and Download Details** open as in-page dialogs with a details card, progress bar, stat tiles and file list. Popup windows remain as a fallback.
- **Make Torrent:** private torrents, backup trackers one per line, remembered tracker list, inline validation, and it never overwrites an existing .torrent.
- **File upload** on the Directory page: chunked uploads with progress (no PHP size limit), into your own folder (admins: anywhere), with a free-space check, and existing files are never overwritten.
- **Server Stats** page: uptime, load, CPU, memory, swap, disk, Transmission totals, processes and logins, refreshing in place.
- **Clear History** in Admin > Activity: clear the activity log and/or upload history by age, always keeping the records TorrentFlux still needs.
- **Admin > Backup** downloads a consistent SQLite copy.

### Themes and interface
- **Six new themes**, all self-contained (each folder holds its own CSS, colours and icons): sage (default), mint, workshop, walnut, clay and network.
- **Theme picker** in Profile and a default theme in Admin > Settings. New theme folders show up automatically.
- New icon set based on Material Icons, in each theme's colours, plus file-type icons for 120 extensions, all sharp on high-DPI screens.
- **Touch-friendly:** bigger action icons and checkboxes, tested on iPad.
- Pages use a centered column and long magnet links wrap, so there's no sideways scrolling.
- Stylesheets and scripts are cache-busted, so updates show without a hard refresh.
- Settings that only applied to BitTornado are hidden, and the dead torrent search is removed.
- A theme guide for making your own: [THEMES.md](docs/THEMES.md).

### Security
- Passwords are stored with **bcrypt** (`password_hash`). Old MD5 hashes are upgraded at the next login.
- Login lockout after 5 failed attempts from one IP within 15 minutes, and a new session ID at login.
- Session cookies are HttpOnly and SameSite=Lax, and Secure over HTTPS.
- Cross-site request blocking (Sec-Fetch-Site / Origin / Referer checks).
- The real client IP is logged when TorrentFlux runs behind a reverse proxy.
- Every redirect now stops the page. Before, a non-admin could run admin actions.
- File delete, download and folder download are confined to the data folder, and to your own folder for non-admins. In 2.4 a crafted path could delete or download outside it.
- SQL injection fixes in profile cookies, messages, links and settings. All database IDs are cast and all text is quoted.
- Shell commands quote file names and paths, so a file name can no longer run commands.
- The installer replaces the 2.4 "first person to log in becomes admin" behaviour.

### Fixed
- Torrents wrongly shown as "Torrent Died" / Incomplete, because process IDs were read by fixed columns.
- Inverted `../` checks in download and Make Torrent.
- RSS feeds (regex delimiters, PHP 8 fatal error in lastRSS).
- File priority selection crashing on PHP 8 (`implode` argument order).
- Directory listing crashing on 0-byte files and showing dot files.
- Database errors not clearing (sticky error code in the SQLite driver).
- Single-file torrents' name and size run together in the details popup.
- The torrent list failing for one refresh while a torrent starts (PHP 8 fatal error on a half-written status file).
- Many PHP 8 warnings (undefined keys, missing properties).

### Removed
- BitTornado, Python and the bundled BitTornado sources.
- Torrent search and its search engines (every site it used is gone).
- MySQL/PostgreSQL schemas and the 2.x upgrade scripts.
- The old built-in themes, replaced by the six new ones.

### Credits
- TorrentFlux 2.4 by Qrome and the TorrentFlux contributors (GPL-2.0).
- PHP 8 / SQLite port by ClaudeClaw.
- Icons: Material Icons by Google (Apache-2.0). Fonts: see NOTICE (SIL OFL 1.1).
