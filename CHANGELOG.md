# Changelog

All notable changes to kpEdu are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). The version of the inherited
Core is `Modules\Core\Config\Version::CORE` (kpskeletor's); each module has its own version in its
manifest.

## [Unreleased]

### Fixed (web installer, 2026-12-11)

- From kpskeletor: the web installation failed on PHP-FPM servers (Plesk) with "Access denied for
  user ''@'localhost'" (the settings service kept a connection built before the database details
  were applied); a `.env` that cannot be written no longer fails the installation; the result page
  keeps the `.env` to copy, with a "continue" button, until the file exists with the generated
  values (as WordPress does); upstream `38d231b`.

### Changed (CI, 2026-12-08)

- From kpskeletor (D-68-01): GitHub Actions only by hand ("Run workflow"); pull requests and
  pushes start nothing, because the free plan's Actions storage ran out; the e2e artifact only
  when the suite fails, kept 3 days; upstream `65ff792`.

### From kpskeletor (session 67, owner's request of 2026-12-03)

- From kpskeletor (after session 67): "Check now" of Updates sets no time limit in the CLI (it
  cut the PHPUnit run on CI); upstream `3b4e30b`.
- From kpskeletor session 67: every page is built from sections, with the tabs Content / Page /
  Revisions; a new page opens its first Text section; no body, layout or template in the forms;
  "Show the title at the top" (`pages.show_title`); section type Subpages; the migration
  `ConvertArticlePages` turns every article page into a Text section (D-67-01, D-67-02); upstream
  `078fe1c`, `52001fc`, `ce97920`, `2537a03`, `2bb0685`. **After updating:** back up, then
  `php spark modules:sync` (runs the migration); check a few converted pages.

### From kpskeletor (session 66, owner's report of 2026-12-03)

- From kpskeletor session 66: the carousel's and hero's "Colour over the image" decides in every
  theme, with new values "Theme default" and "None" (in Caparrella the option `imageOverlay` used
  to override it on photo-only slides, such as the imported home carousel); "Background" hidden
  at full width for the carousel (D-66-01); upstream `4fd98a8`, `565094d`, `7bad92d`, `52cbc5f`
  (decisions D-66-01, D-67-01: `3b2465c`).

### From kpskeletor (sessions 59–65, owner's review of 2026-12-01)

- From kpskeletor session 59: GitHub Actions test PHP 8.3 only; MariaDB and end-to-end jobs on
  `main` and by hand (D-59-01); upstream `15bdd43`.
- From kpskeletor session 60: back-office layout fixes: "⋯" row menus of short kpcrudy lists open
  over the page, checkbox lists of the section editor, two-row Files folder toolbar
  (D-60-01..03); upstream `5094b52`, `addc358`, `35d8e1d`, `da5db26`, `b74d045`.
- From kpskeletor session 61: sign-in screens in one language with a language switch, first visit
  in the default language, never `Accept-Language` (D-61-01); upstream `17e4530`, `e84b38c`,
  `fe6e290`, `4471461`, `071a6f3`, `a8817ec`, `ee4f4bc`.
- From kpskeletor session 62: password strength meter on every new-password field (D-62-01,
  D-62-02); upstream `c71372d`, `6c828a9`, `96d1796`, `7445b48`.
- From kpskeletor session 63: Users CSV import with a preview (new permission
  `users-users.import`, settings `Users.importMaxSize`/`importMaxRows`), invitation links
  (`Auth.invitationDays`), bulk actions and masked ids on the access screen (D-63-01..03); upstream
  `685eb3c`, `47f94cb`, `93ff4bc`, `0022190`, `161ec7e`, `a51ddf7`, `c7cf2f7`, `eeedd95`.
- From kpskeletor session 64: permission matrix one group at a time, all-groups table read-only
  (D-64-01, D-64-02); upstream `9812482`, `e51e7fb`, `0796de8`.
- From kpskeletor session 65: Caparrella theme 1.1.0: optional carousel overlay and card tint, a
  palette from the logo; an optional colour setting is a text field (D-65-01, D-65-02); upstream
  `7176d55`, `1d5b5e0`, `66f2cb7`, `b4534db`, `79382df`.
- The base's decisions of sessions 59–65 are in `docs/decisions.md` (upstream `2ed3ece` and the
  commits above).

### Changed

- **Packages:** installations trust the owner's minisign key for module and theme packages too
  (`Modules\Core\Config\Packages::$publicKeys`; upstream kpskeletor `b37ccce`).
- **Updates:** installations trust the owner's minisign key by default
  (`Config\Updates::$publicKeys`; upstream kpskeletor `30ef4b0`).

### Added

- **`tools\release`** (`tools/release.cmd` + `tools/release.ps1`, interactive): signs and publishes
  application releases and module or theme packages from Windows (`docs/updates.md`, "With the
  script"; upstream kpskeletor `5fe080b`, `640463e`).
- kpEdu starts from **kpskeletor 1.1.0** (`c5ff670`, https://github.com/SIENSIS/kpskeletor): the
  Core and the modules of the skeleton, without kpskeletor's build sessions and reports. Its
  history is in [kpskeletor's changelog](https://github.com/SIENSIS/kpskeletor/blob/main/CHANGELOG.md).
