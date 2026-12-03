# Importing the old Caparrella website

The **CaparrellaImport** module (`modules/CaparrellaImport`, development only, D-56-01) copies the
old website of Institut Caparrella (`https://www.iescaparrella.cat`) into the skeleton: pages,
posts, their images and attachments, the blog sections and the main menu. It runs on a local
development copy; the result goes to the school's server with a backup.

## What the old site is

- A **Reskyt** site (a hosted builder; site id 3939, behind Cloudflare). There is no WordPress and
  no API (`/wp-json/` answers 404), so the content is read from the HTML.
- Addresses: `/ca/educacio/iescaparrella/<section>[/<child>]/<id>.html` or `…/<t|r|c|q>-<id>`
  (tiles, rows of text, calendar, other); the blog is `/blog/<slug>/<id>.html`, its sections
  `/blog/section/<id>-<n>/<slug>.html`. Only Catalan (`/ca/`).
- Images and attachments on `cdn.reskyt.com/3939/` (variants `-min`, `-med` and the original) and
  older PDFs on `/uploads/3939/files/`.

## Steps

```bash
php spark modules:enable CaparrellaImport           # development only
php spark caparrella:fetch                           # asks: posts from which date? (default 1/9 of this school year)
php spark caparrella:import --dry-run                # what would be created; writes nothing
php spark caparrella:import                          # asks the date and draft/published
```

Then review in the back office and on the public site (below), and move it to the server:

```bash
php spark backup:create                              # local copy (SQLite)
# copy writable/backups/<file> to the server, then there (MariaDB):
php spark backup:restore <file>
```

The backup holds the database and `public/uploads` (`docs/backup-restore.md`; portable between
SQLite and MariaDB). Every address the import writes is relative (`/uploads/…`, `/news/…`,
`/<page path>`), so the content works under the server's domain. On the server the module stays
disabled (a sync disables a development-only module there).

## caparrella:fetch

`php spark caparrella:fetch [--since=<date>|--all] [--refresh] [--pause=<ms>]`

1. Reads the home page and its menu, `sitemap.xml`, and every page reachable from them (links of
   the content and the menus), except the blog, the news overviews (`noticies/…`), the contact form
   (`formulari/…`) and the test pages of Reskyt (`entrada-de-contenido`, `apartat-1…4`, `prova-id`,
   `survey`).
2. Reads the blog sections linked from the news overview and, from the blog and each section's
   listing (`?page=N`, newest first), the posts published on or after the date (`--all`: every
   post; about 930, 1.5 hours and ~2 GB of photos).
3. Downloads every image (the original, not `-min`/`-med`) and attachment those pages and posts use.

Everything goes to `writable/import/caparrella/` (`pages/`, `news/`, `files/`, `menu.json`,
`sections.json`, `files.json`, `failed.json`, `meta.json`). Requests go through the Core's
`OutboundClient` (HTTPS, allow-list, one per second, each in the activity log). Stopping and running
it again continues: pages and posts already read are kept (`--refresh` reads them again) and files
are never downloaded twice. Addresses that failed are in `failed.json` and retried on the next run.

## caparrella:import

`php spark caparrella:import [--since=<date>|--all] [--status=draft|published] [--user=<username|id>] [--dry-run] [--force]`

Asks what is missing: the date of the oldest post (default: the date of the fetch) and whether new
posts are **drafts** (default, to review the photos of students before publishing) or published.
The status also applies to the pages that are **only a gallery** (`galeria/…`). Other pages are
published; while the status chosen is draft, their galleries are imported as **hidden sections**
(shown from the section editor once the photos are reviewed), so the page and the links to it work.

| Old site | New site |
|---|---|
| Blog sections (Notícies, Mobility - ERASMUS, Avisos…) | News categories (an existing category with the same slug is reused) |
| Post | News post: title, subtitle as summary, the original date (`published_at`, kept when it is published later), the category of its section (the most specific one when it is in several), the first photo as cover, the text and then every photo of its gallery in the body |
| Page | Pages page with the same tree: a page `<s>/<child>/<id>` hangs from `<s>/<id>`; pages sharing a first segment hang from the one the menu links, or from a new group page (`Galeria`); the menu's dropdowns (Centre, Secretaria…) become group pages. Order: the menu, then the links of the parent page. Pages with subpages use the template "with the subpages beside it" |
| Text, lists of documents, rows | One Text section of the page (every page is built from sections, D-67-01: the text is written as the body and converted with `ArticleConverter`, the title shown) |
| Tiles linking to pages or files | A `pages.cards` section (the page is then built from sections; its text becomes `pages.text` sections) |
| Gallery | A public shared folder `shared/caparrella/<page>` of the Files module with the photos (Files › Shared › caparrella), shown by a `files.gallery` section (hidden on pages with other content while importing as draft) |
| Main menu | A new public menu **Caparrella (importat)**, the site's main menu (`primary`) when no other menu holds that location (otherwise reported: give it the location in Menus › Public menus) |
| Home page | The page **Inici** built from sections: titled banners as `pages.cards` (named after the page they link to; the theme crops their images to 16:10), the wide banners without a title as icon quick links (`pages.links`, style `icons`, an icon chosen from the linked page's name by `Importer::iconFor()`), the newest posts as `news.list` (empty until posts are published), the virtual tour as `pages.embed` (its host must be in `Pages.embedHosts`, Settings › Security), small logos as `pages.logos`, the rest as text. It becomes the site's home page (`Pages.homePage`) unless one is already chosen |
| Images and attachments | Stored through the Storage service (`modules/pages`, `modules/news`: images re-encoded and at most 1920 px, WebP variants), referenced by relative address |
| Links to the old site | Rewritten to the new addresses; posts the pages link to are imported whatever their date; links to pages that were skipped keep the old address and are listed as warnings |
| Videos and maps (frames) | `pages.embed` sections (also frames inside text); the host must be in `Pages.embedHosts` (Settings › Security): until then a link, and the page is filled again by the next run |
| Lists of posts (the newest, or a section's) | `news.list` sections, filtered by the category the listed posts share |
| SVG images | Stored when SVG uploads are allowed (`Core.uploadAllowSvg` and `svg` in `Core.uploadTypes`); the plain public DOCTYPE of editors such as Illustrator is removed first (the Core refuses DOCTYPEs) |

All HTML is cleaned by `HtmlSanitizer` (no scripts, styles, handlers or images of other sites);
e-mail addresses hidden by Cloudflare are decoded. Section pages are validated by the Core's
`SectionForm`, like the section editor. Each page gets a revision; the site search, the calendar
and `Publisher` are updated as when editing by hand. One activity entry `CaparrellaImport`/`imported`
per run.

**Again:** every item is recorded in `caparrella_import_map`. A second run creates nothing twice:
items whose source did not change are left alone (with the edits made since), changed ones are
updated, existing posts and pages keep their status, and items in the trash are not touched. Two
kinds of items are always filled again, so a later run completes them: those with a file that
could not be stored (missing, refused, too large) and those whose content still links the old
site (e.g. a post before the date, imported later with `--all`). A page reached by another of
its old paths is the same page (known by its id). `--force` rewrites every item (edits made since
are lost). Deleting an item for good and running again creates it again.

**Large files:** the Storage service applies the site's upload limit (`Core.uploadMaxSize`,
Settings › Security › Uploads, default 10 MB). Some PDFs of the old site are larger (up to 42.5 MB:
the "Fent Cap" magazines); they are refused and reported until the limit is raised (the owner set
50 MB on 2026-11-23), then the next run stores them. The limit travels with the backup (it is a
setting); for uploads through the browser the server's PHP `upload_max_filesize` and
`post_max_size` must allow it too.

**Addresses of the old site:** the importer understands the forms found in its content: with or
without `/ca/`, `educacion` and `educacia` (a badly encoded "educació") instead of `educacio`,
`reskyt.com/…` for the site, and `administracion.reskyt.com/uploads/3939/…` for its files (the
same files as `/uploads/3939/…`). Rows of Reskyt lists with only a title become a list of links;
rows with a description, a heading and its text.

**Old → new addresses:** `writable/import/caparrella/redirects.csv` (`old_url,new_url,kind`: home,
blog, page, news, category, file). The old site keeps working until its domain moves; when it
does, turn this table into redirects on the web server.

## The school's theme

`themes/caparrella` (child of `default`, D-56-01) gives the public site the look of the old one,
redesigned after the owner's review with `docs/design/reference-home-sections.webp` as the guide
for a more professional look: a dark indigo top bar (address, phones, e-mail, the contact page, the
`social` menu as icons; options `topbarText` and `topbarColor` in Settings › Theme), a white sticky
header with the logo and the main menu in the bar from 1200 px (a "menú" button opens it in a side
panel below), a search field (narrow until clicked, then it opens over the menu) and a "Contacta'ns" button (from 1400 px, when Contact is enabled), a
primary colour taken from the logo's violet blue (`#6c7acc`, deepened to `#4553a8` for contrast)
with slate greys, the logo's green (`#1fb974`) only in small accents (the bar above section titles,
the line under the current menu item, the current slide), section titles with an accent bar, the slider with blue-tinted photos all at 3:1 and the controls always in
the same place (the whole banner and the controls below it on phones), the old image banners of
"Avisos" as icon quick links (`pages.links`, style `icons`), card images in duotone that take their
colours back on hover, news images all cut to 16:10, and a dark footer in five columns with the
address (`footerContact`). The favicon and the app icon are the logo's emblem, redrawn
from its shapes (`img/favicon.png`, `img/app-icon.png`; theme options `favicon` and `appIcon`,
D-56-02). The back office uses its own theme's options (empty by default: `public/favicon.ico`). Its fonts are the original's, Open
Sans, Montserrat and Abel, served by the site itself (vendored in `public/assets/vendor/`, OFL,
Latin subsets; `docs/dependencies.md`), never from Google Fonts. Select it for the public site with
`Theme.public = caparrella` (Settings › Theme, or Modules › Themes); the back office keeps `default`.

The import also brings the old header slider (a `pages.carousel` at the top of the home page,
without background), the footer (the `footer` menu in columns; the address column is the theme's)
and the social networks (the `social` menu, with Bootstrap Icons), each in its theme location when
no other menu holds it.

## Reviewing the result

In development (`php spark serve`, signed in as a superadmin):

- `backend/pages`: the tree; open a page, its revisions, and for pages built from sections
  `backend/pages/<id>/sections` (hidden galleries are marked; the eye button shows them). The
  public page is at its path (`/centre/…`). Search "Galeria" for the gallery-only pages (drafts):
  the old site gives them no other name and most were not linked from its navigation.
- `backend/news/posts`: filter by status **Draft**; open each post, check the photos of students,
  and **Publish** (or select several and use the bulk action). Categories: `backend/news/categories`.
- `backend/files`: Shared › `caparrella` (the gallery photos).
- `backend/menus/public`: the menu "Caparrella (importat)"; give it the main location to replace
  the current one.
- `writable/import/caparrella/redirects.csv` and the warnings printed by the command.

Before the backup, remove the demo data if it was loaded (`php spark modules:demo <Name> --remove`):
its pages and menus otherwise stay on the public site (the main menu and the home page are only
taken by the import when no other one is chosen).
