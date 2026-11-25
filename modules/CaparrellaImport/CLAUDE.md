# CaparrellaImport module

> Read this file first when you resume work on this module, and keep it current (root `CLAUDE.md`,
> "Developing a module"). Full guide: `docs/caparrella-import.md`. Decision: D-56-01.

**Purpose:** a development-only tool that copies the old website of Institut Caparrella
(www.iescaparrella.cat, a Reskyt site; no WordPress, no API) into this skeleton: the pages with
their tree and order, the posts from a date with their blog sections, images and attachments, and
the main menu. It is run on a local development copy (SQLite); the result is moved to the school's
server with a backup (`backup:create` → `backup:restore`, portable SQLite ↔ MariaDB). It never runs
in production.

## Resources and permissions

- No resources, screens, routes, menus, settings, widgets, tasks, notifications or API: only two
  console commands. `$developmentOnly = true`, `$enabledByDefault = false` (enable it with
  `php spark modules:enable CaparrellaImport`); the commands also refuse outside development
  (`CaparrellaFetch::allowed()`, `$testEnvironment` for the tests).
- `$outboundHosts`: `www.iescaparrella.cat`, `cdn.reskyt.com` (allowed only while the module is
  enabled). `$backup`, `$csp`, `$api`: none.
- Table `caparrella_import_map` (one migration): old address → what was created (page, news,
  category, file per folder, gallery photo, menu), checksum of the source, new address.

## Main pieces

- `Commands/CaparrellaFetch.php` (`caparrella:fetch [--since=<date>|--all] [--refresh] [--pause=<ms>]`),
  `Commands/CaparrellaImport.php` (`caparrella:import [--since|--all] [--status=draft|published] [--user] [--dry-run] [--force]`),
  `Commands/Since.php` (dates `2026-09-01`, `1/9/26`, `totes`; default the start of the school year).
  Both ask what is missing (date; status) with `CLI::prompt()`.
- `Fetch/`: `SiteClient` (interface) + `OutboundSiteClient` (Core `OutboundClient`, 1 s pause,
  60 MB / 60 s), `OldUrls` (normalise and classify old addresses; `SKIPPED_SEGMENTS`),
  `ReskytParser` + `PageBlocks` (menu, sitemap, listings, blog sections, post, page → blocks
  `text`/`cards`/`gallery`; lazy images, Cloudflare e-mail protection), `Fetcher` (crawl,
  listings down to the date, files; resumable), `Dump` (`writable/import/caparrella/`).
- `Import/`: `PagePlan` (tree and order, pure), `LinkRewriter` (old → new addresses in HTML),
  `ImportMap` (the table), `ImportOptions`, `Importer` (categories, pages, posts, files through
  Storage and the Files `Uploader`, sections through the Core's `SectionForm`, `HtmlSanitizer`,
  `Revisions`, `PagesSearch`/`NewsSearch`, `NoticeCalendar`, `Publisher`, `MenuRepository`,
  `redirects.csv`, one activity entry `CaparrellaImport`/`imported`).
- Texts: `Language/{ca,es,en}/CaparrellaImport.php`.

## Decisions

- D-56-01 (`docs/decisions.md`): scraping (no API), the tree rules, articles vs section pages,
  categories from the blog sections (one per post: the most specific), drafts for posts and gallery
  pages, relative addresses, file folders per module, the map and checksums, the menu without a
  location, the redirects table only.

## Status (session 56, continued on 2026-11-23)

**Done**

- Module, both commands (ask the date; the import also asks draft/published; `--since=…` and
  `--since …` both read through `ModulesSync::option()`), parser, tree, rewriter, importer, docs
  (`docs/caparrella-import.md`, `docs/commands.md`, D-56-01, `CHANGELOG.md`, `README.md`).
- Tests: `vendor/bin/phpunit modules/CaparrellaImport` → 23 tests (fake site, no network).
- `$requires`: only Core and Auth, so the module never blocks disabling or uninstalling Pages,
  News, Files or Menus; the import refuses without Pages and News and skips galleries/menu
  without Files/Menus.
- Upload limit: `Core.uploadMaxSize` raised from 10 to 50 MB on the owner's request (same
  validation as Settings › Security, security log `security_settings_changed`); the 7 large PDFs
  (up to 42.5 MB) are now stored.
- Real run on the owner's local copy (`writable/intranet.db`; copy from before the first import:
  `writable/intranet.db.before-caparrella`, git-ignored): fetch from 2026-09-01 → 234 pages,
  26 posts, 3 blog sections, 411 files; import → 244 pages (234 + 10 group pages; 204 published,
  40 gallery pages as drafts), 26 posts as drafts, 3 categories, 352 stored files (191 pages,
  161 news), 112 gallery photos in `shared/caparrella/…`, menu "Caparrella (importat)" (34 items).
  Only links left to the old site: 3 posts before 2026-09-01 (they resolve by themselves if those
  posts are imported later) and Moodle (`eduportal.iescaparrella.cat`, another site, correct).
- Fixes found with the real site (all with tests): WebP served as `.jpg` (real extension);
  old links by another path, without `/ca/`, with `educacion`/`educacia`, and files on
  `administracion.reskyt.com/uploads/3939/` (same files) are resolved; items with a missing or
  refused file, or still linking the old site, are filled again by the next run; rows of Reskyt
  lists with only a title become a list of links; a page reached by another path keeps the
  address it was first read from (`--refresh`) and the import finds an imported page by its id
  (a `--refresh` had created a duplicate of page 87169 and a group "2025 2026": both purged by
  hand, as the Pages CRUD purges, and the import run again).
- Reviewed in the browser (public side): section pages with cards, list pages with the PDFs,
  articles with the subpages beside them, group pages; no console or CSP errors. Screenshots in
  kpskeletor's `deploy-status/56-caparrella-import/screenshots/`.

**Resuming `caparrella:fetch`:** every page, post and file is written to the Dump as soon as it is
read, so an interrupted run keeps what it got. A new run reads again only the home page, the
sitemap and the blog listings (to find new posts); pages and posts already there are not read
again (unless `--refresh`) and files are never downloaded twice (tested; the real resume after
the fixes downloaded only the 10 new pages and 20 new files).

**Owner's review of the public site (2026-11-23, evening)**

- The site still showed the demo: the owner had the demo data of Pages, Menus and News removed
  (`modules:demo <Name> --remove`; copy of the database before:
  `writable/intranet.db.before-demo-removal`).
- The old home page is now imported (`pages/home.json`, page "Inici", `Pages.homePage`): banners
  (`pages.cards` named after the linked page), the newest posts (`news.list`, category of the listed
  posts), the virtual tour (`pages.embed`), logos (`pages.logos`), the ISO text.
- The imported menu takes the `primary` location when no other menu holds it.
- Settings changed by the owner's decision (Settings › Security, security log):
  `Core.uploadMaxSize` 50, `Pages.embedHosts` = the tour's host, `www.youtube.com`,
  `www.google.com`, `Core.uploadAllowSvg` on and `svg` in `Core.uploadTypes`.
- Now on the local copy: 245 pages, 30 posts (the 26 of the school year + 4 older ones the pages
  link to), 12 embeds (tour, map, 10 videos), 28 SVG icons; **no link to the old site left** in
  pages or posts. Only the Moodle link points to another site of the school (correct).
- Progress lines are in the language files (the `/check-module` "texts" item now passes).

**Theme (2026-11-23, night)**

- `themes/caparrella` (child of `default`, its own `public` layout): top bar, sticky header with
  logo and side menu, navy/green colours, section tabs, uncropped images, footer in columns, a more
  modern finish (the owner gave free rein). Redesigned after the owner's review (reference
  `docs/design/reference-home-sections.webp`): the logo's violet blue (deepened) with its green in small accents, menu in the header bar from
  1200 px, blue-tinted 3:1 slider with fixed controls, wide title-less banners imported as icon
  links (`pages.links`, `Importer::iconFor()`), card and news images at 16:10, dark footer. Test `tests/feature/Themes/CaparrellaThemeTest.php`.
- Active on the local copy: `Theme.public = caparrella`, `Core.siteName = Institut Caparrella`
  (activity log). The import now also brings the header slider (carousel on the home page), the
  footer and the social networks as menus, and follows the footer's links (AMPA, legal notice).
- 2026-11-24: the Assistant module enabled on the local copy with its bubble (`Assistant.enabled`);
  no FAQs yet, it answers from the site search. The header search is a field in the bar.

**Left to do**

1. Done: the original's fonts (Open Sans, Montserrat, Abel; OFL) are vendored in
   `public/assets/vendor/` (Fontsource 5.3.0, Latin subsets, `vendor.json`) and loaded by the theme.
2. Not imported: `cita-previa/107056.html` (redirect to a PDF with spaces; Core `OutboundClient`),
   `llibres-de-text/130772.html` and `raca-de-pares/43621.html` (404 on the old site).
3. Owner's decisions: review the photos and publish the posts and the hidden galleries; keep,
   rename or delete the 20 "Galeria" pages.
4. Full suite after these changes, the progress in Drive (`gestio/progress.md`) to *done*, the pull request.

## Open tasks

- Real 301 redirects from the old addresses (only `redirects.csv` today; needs a redirects feature
  or web-server rules).
- Galleries over 60 photos are split into several folders and sections (the section's limit).
- Pages that only redirect to a file with spaces in its name cannot be fetched (Core
  `OutboundClient` refuses that redirect); they are listed in `failed.json`.

## How to test

```bash
vendor/bin/phpunit modules/CaparrellaImport     # parser, tree, rewriter, dates; fetch + import from FakeSite (no network)
```

By hand (development): `php spark modules:enable CaparrellaImport`, `php spark caparrella:fetch`,
`php spark caparrella:import --dry-run`, `php spark caparrella:import`; then `backend/pages`,
`backend/news/posts`, `backend/menus/public`, the public site and
`writable/import/caparrella/redirects.csv`.
