# Pages

Content pages of the public site (specification "Modules" › "Pages"; decisions D-20-01 …
D-20-07). Module: `modules/Pages` (see its `CLAUDE.md`).

## What an author does

`backend/pages` (menu **Pages**) lists the pages as a tree (children indented under their parent,
siblings by **Order**), with their address, status, visibility and dates; filters by status and
visibility, search by title and slug (a search or filter shows a flat list). The page chosen as
home page carries a **Home** badge.

**Every page is built from sections** (D-67-01): a page with only text is a page with one
**Text** section. **New page** asks for the essentials (title and slug per language, parent page,
visibility and groups) and opens the section editor on a new Text section. Editing a page opens
its editor with three tabs:

- **Content** (`backend/pages/<id>/sections`): its sections (below, "Pages built from sections");
- **Page** (`backend/pages/edit/<id>`, the CRUD's edit form): one tab per site language (the
  site's default language required, `docs/i18n.md`) with **title**, **slug**, **summary**, **meta
  title**, **meta description** and **canonical URL**; then **Show the title at the top**, the
  **featured image**, **parent page**, **order**, **visibility** and **groups**, **status**,
  **publication date**, **hide from search engines** and the author;
- **Revisions**.

**Show the title at the top** (`pages.show_title`): on, the page starts with its title (`<h1>`),
its summary and its featured image in the readable column, as the old article pages did (not on
the home page); off, the `<h1>` is visually hidden and the sections carry the headings (a page
that starts with a hero or a carousel). New pages have it on; pages from a page model off.
There is no layout or template to choose any more.

| Operation | Permission | What it does |
|---|---|---|
| Publish / Unpublish (also bulk) | `pages.publish` | Draft → published, or scheduled when the publication date is in the future; back to draft |
| Preview (`GET backend/pages/preview/{id}`) | `pages.show` | The page with its template, whatever its status or visibility, `noindex` |
| Revisions (`GET backend/pages/revisions/{id}`) | `pages.show` | Who saved, when, and the changes of each revision (before / after) |
| Restore a revision (`POST backend/pages/restorerevision/{id}`) | `pages.edit` | Texts, groups, template, visibility, noindex and image go back to that revision |
| Duplicate (`POST backend/pages/duplicate/{id}`) | `pages.add` | A draft copy under the same parent ("(còpia)", slug `…-copia`), sections included |
| Content (`GET backend/pages/{id}/sections`) | `pages.edit` | The section editor of the page, tab "Content" (below) |

New pages are drafts by the user who creates them. Writes and POST operations are written to the
activity log by the Core (`AuditedCrud`; labels `Pages.activity.*`).

## Permissions (D-20-01)

One resource named `pages`: `pages.{list,show,add,edit,delete,export,trash,restore,purge}` and
`pages.publish`. Default grants: admin `pages.*`; editor `pages.{list,show,add,edit,publish}`.

## Slugs and addresses

- A page's address is its ancestors' slugs and its own: `/qui-som/equip`.
- Slugs are per language: lower-case letters, digits and hyphens, at most 180 characters. An
  empty slug is made from the title of that language. A slug is **unique among the pages with
  the same parent in the same language** (trashed pages count: they can be restored); a typed
  slug that clashes is refused, a generated one gets `-2`, `-3`…
- A root page cannot take the first segment of another route (`news`, `login`, `install`…) or
  `api`, `assets`, `backend`, `themes`, `uploads`, `vendor`, `writable`.
- Public URLs carry the language (D-37-02, `docs/i18n.md` "Language in the URL"): `/qui-som` in
  the default language, `/es/quienes-somos` in Spanish, each level with the slug of the URL's
  language. A path is resolved with the slugs of any language (the URL's first, then the default
  one); when another language's slug was used, the page redirects (301) to its path in the URL's
  language. The texts are in the URL's language with the fallback to the default language. The
  language switch and the `hreflang` links use each language's own slugs; the sitemap lists every
  translation.
- The public route is a catch-all with the lowest priority (`Config\Routing::$prioritize`):
  every other route wins, and `backend/…` / `api/…` are never pages (D-20-04).

## Statuses and visibility

| Status | Shown on the site |
|---|---|
| `draft` | never |
| `scheduled` | once its publication date has passed (no task needed) |
| `published` | yes |

| Visibility | Who reads it |
|---|---|
| `public` | everyone; listed in the sitemap unless "hide from search engines" |
| `private` | signed-in users |
| `groups` | members of the chosen groups (`page_groups`) |

Guests opening a private page are sent to the login and back; a signed-in user without access
gets the 404. Non-public pages carry `noindex` and `Cache-Control: private, no-store`. Trashed
pages and their children are a 404 (D-20-02). The rule lives in `Services/PageVisibility.php`
(the Core's `PublishWorkflow` and `Audience`).

## Rich text

The text is edited with the Core's rich-text editor (`core/forms/editor`, Quill 2; see
`docs/frontend.md`) and sanitised with HTMLPurifier (`Modules\Core\Security\HtmlSanitizer`)
before it is stored and again when it is shown: no scripts, handlers, styles or iframes;
alignment is kept as the classes `text-center`, `text-right`, `text-justify`.

**Icons in rich text** (session 49, D-49-01): the editor's "Insert an icon" button opens the
icon picker and inserts `<i class="bi bi-<name>" aria-hidden="true"></i>` at the cursor. The
sanitiser keeps only icons of the vendored Bootstrap Icons list (and nothing else on `<i>`).
Icons are decorative: when one carries a meaning, write it in words next to it. The public page
shows the icon (the theme loads Bootstrap Icons); summaries and the sitemap drop it.

## Templates (no longer chosen, D-67-01)

Pages do not offer the theme's page templates any more: every page uses the template
`sections`. The migration `ConvertArticlePages` turned the old templates into sections (`wide` →
a wide Text section, `sidebar` → a Text section and a **Subpages** section). The templates below
are only used by a page still in the old `article` layout (none after the migration; a page in
that layout is converted when its editor opens, `ArticleConverter`). Themes keep declaring
`$pageTemplates` without error. The public theme declares its page templates (`$pageTemplates`,
`docs/themes.md`); the default theme offers:

| Key | Layout |
|---|---|
| `default` | the article in a readable column |
| `wide` | the article over the whole content width |
| `sidebar` | the article and the readable subpages beside it |

A template is the view `Modules\Pages\Views\templates\<key>`; a theme overrides it (or adds a
new key) in `themes/<slug>/Views/overrides/Pages/templates/<key>.php`. An unknown template falls
back to `default`. All templates include `Modules\Pages\Views\partials\article`.

## Pages built from sections

Every page (D-45-01, D-67-01) is an ordered list of sections edited with forms, shown over the
whole width of the public layout. The column `pages.layout` stays (`sections` for every page);
the old `article` layout (a rich-text body in a template) is converted:

- **Migration** `ConvertArticlePages` (run by `php spark modules:sync`): each article page
  becomes a sections page with its title shown and one Text section with its body in every
  language (column `wide` for the `wide` template, else `narrow`; spacing small), plus a
  Subpages section for the `sidebar` template. Sections an article kept from an earlier switch
  were not shown and stay hidden. The `body` column is kept (older revisions, `down()`).
  `down()` turns back into articles only the pages whose sections all came from the migration.
- **At run time** `ArticleConverter` does the same for a page still in `article` layout when its
  editor opens, after restoring a revision from before the change, and for the pages the
  CaparrellaImport tool and the demo data write.

Types (session 46 added the last eight; [`sections.md`](sections.md), "The section types"): hero,
quick links, cards, image and text, call to action, text, carousel, testimonials, logos, embedded
content (allowed hosts only, `Pages.embedHosts`, D-46-01), news list, calendar, upcoming events and
gallery. A section with a problem only editors can fix (an embed whose host is no longer allowed,
a gallery whose folder is gone, the public calendar off) shows a warning in the list, its form and
the preview, and nothing on the public page.

**For authors.** Row operation **Sections** (or `backend/pages/<id>/sections`):

- the notice at the top says what the page shows and switches the layout ("Use sections" /
  "Show the text instead");
- **Add section** opens a gallery of the section types with a picture and a sentence each;
  choose one, fill in its form and save;
- every section of the list can be **edited**, **duplicated**, **hidden** (kept, not shown) or
  **deleted**; drag it by its handle, or focus the handle and use the up and down arrow keys, then
  **Save the order** (without JavaScript the up/down buttons move one place per click);
- the form of a section has the language buttons ("Language of the texts") to fill in the texts
  of each language (the default language required, the others fall back to it), the section's
  fields (texts, images with their alternative text or "decorative", links to a page or an
  address, icons chosen in a searchable grid, lists of items that can be added, removed and
  reordered) and its appearance (style, background from the theme's palette or an image, spacing,
  width) and an optional anchor;
- **Preview** shows the page as it is now, whatever its status; every change records a
  **revision** of the page (sections included), and restoring a revision brings its sections back.

The Pages module offers six types: **Hero banner** (background image with an overlay colour,
title, text, two buttons, side image, height, alignment, straight or wave bottom edge), **Quick
links** (icon or image + label + link; styles icons, tiles and band; 2–6 columns), **Cards**
(heading, introduction, cards with image, title, text and button; 2–4 columns), **Image and
text** (image left or right, title, rich text, button), **Call to action** (title, text, button)
and **Text** (rich text with an optional heading). Other modules add more
([`sections.md`](sections.md)).

**For developers.** Routes (`modules/Pages/Config/Routes.php`, before the CRUD's catch-all,
filter `can:pages.edit`; the controller `Controllers/Sections.php` also checks the CRUD's
resolver and record rules for the page, a trashed page or another page's section answers 404):

| Route | What |
|---|---|
| `GET backend/pages/<id>/sections` | the list |
| `GET …/sections/add` | the gallery |
| `GET …/sections/new/<type>`, `GET …/sections/<section>` | the form (new / edit) |
| `POST …/sections/save` | save (`id`, `type`, `f[...]`, `o[...]`, `hidden`); a validation error answers 422 with the form |
| `POST …/sections/order` | `order` (JSON list of every section id of the page) or `move` (`<id>:up|down`) |
| `POST …/sections/<section>/duplicate`, `…/hide` (`hidden` 1/0), `…/delete` | the row operations |
| `POST …/sections/layout` | `layout` = `article` \| `sections` |

Every change records a page revision and an activity entry (`section_added`, `section_edited`,
`sections_reordered`, `section_duplicated`, `section_hidden`, `section_shown`, `section_deleted`,
`layout_changed`; a refusal by the record rules is a security entry `sections_denied`). Storage:
`Services/PageSections.php`; rendering: `PageRenderer` uses the template `templates/sections`
(full width) with the Core's `SectionRenderer`; the type views are `Views/sections/<name>.php`.

### Reusable blocks and page models (session 47)

- **Reusable blocks** (Pages › Reusable blocks, `backend/pages/blocks`, resource `pages-blocks`):
  a list of sections edited once and shown inside pages with the section "Reusable block"
  (`pages.block`) or on many pages from a theme zone ("Where it is shown": every page, the home
  page, only some pages, every page except some). See [`sections.md`](sections.md), "Reusable
  blocks" (D-47-01, D-47-02).
- **New page from a model** (`backend/pages/models`, `pages.add`): a draft page in `sections`
  layout from the generic models "Centre educatiu" or "Empresa", with placeholder texts in every
  language and placeholder images to replace. See [`sections.md`](sections.md), "Page models".

## Home page

Settings › Pages › **Home page** (`Pages.homePage`): the page to show at `/`, chosen from a list
of the pages (the id is stored, so renaming a slug keeps it; D-20-01). "The theme's home", a
missing, trashed or unpublished page, or one the visitor may not read: the theme's home. The page's
own path redirects to `/`. Implemented through the Core's `homePage` event (D-20-04).

## Revisions

Every save (and a create, a restore, a duplicate, a change in the section editor) records a
revision in `page_revisions`: the user, the date, the changed fields and a JSON snapshot of the
page, its texts, its groups and its sections (with their texts in every language). A
save that changes nothing adds none. A restore keeps the parent, order, status and publication
date (D-20-06). Restoring a revision from before every page was built from sections (D-67-01)
converts it like the migration (its body becomes a Text section).

## SEO and the sitemap

- `<title>`: the meta title, else the title; description: the meta description, else the summary;
  canonical: the canonical URL field, else the page's address (`/` for the home page).
- `GET sitemap.xml` (rate limit `feeds`): `/` and every published, public page not hidden from
  search engines, once per distinct address; a language with its own canonical URL is left out.

## Menus

`Menu/PageLink.php` offers the link type "Page" (key `pages.page`, value = page id) to the Menus
module (session 21): the URL of a published page, `/` for the home page, null otherwise.

## Search

Published pages are found by the site search ([`search.md`](search.md), D-50-01; source
`pages.pages`, `Search/PagesSearch.php`): one document per site language (the page's text in that
language, else the fallback), its path in that language, its audience (public, signed-in users,
its groups) and `publish_at` as the start of its window, so a scheduled page appears by itself.
Title ×5, meta title ×3, summary and meta description ×2, the texts of its visible sections ×1
(the old body only for a page still in `article` layout). Drafts, pages in the trash, unreachable subpages and pages marked **noindex** are not
indexed (D-50-02). Every change goes through `Revisions::record()`, which refreshes the page and its
subpages (their paths start with its slug); the CRUD's trash/restore and publish/unpublish too.

## Tables

`pages` (with `layout` and `show_title`, added by later migrations), `page_translations` (title, slug, summary,
body — kept for pages converted from articles, not edited any more —, meta title, meta description, canonical per language), `page_groups`, `page_revisions`,
`page_sections` (page, position, type, options and non-translated values as JSON, hidden) and
`page_section_translations` (section, locale, translated values as JSON) (one migration each).
Section images are files of the same folder. Featured images
are files of the Storage service (public disk, folder `modules/pages`, backed up through
`$backup`).

Session 47 adds `page_blocks`, `page_block_zones`, `page_block_sections`,
`page_block_section_translations` and `page_block_revisions` (reusable blocks, D-47-02); page
model images are files of the same folder.

## Try it

```bash
php spark modules:demo Pages     # after Auth's demo data
php spark serve
```

`backend/pages` as `admin@example.com` or `editor@example.com`; then `/portada-seccions` (a page
built from sections; its editor: row operation **Sections**), `/qui-som`,
`/qui-som/equip`, `/intranet` (login), `/intranet/guia-estil` (group `editor`), `/sitemap.xml`;
choose "Inici" in Settings › Pages › Home page and open `/`.
