# Changelog

All notable changes to `nickdekruijk/leap-template` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.8.4] - 2026-12-23

An existing site gets this by running `leap:template` again for
`resources/views/layouts/app.blade.php`, or by copying the `$footerContact` block by hand.
Look at the footer afterwards if `footer_contact` already has a line like
`Website: https://example.com`: it now shows "Website" as a link.

### Added

- **A link in the address block of the footer.** A line `label:https://example.com` in the
  `footer_contact` setting becomes a link that opens in a new tab, written the same way as
  in `footer_links`. Only an address with `http://` or `https://` counts, so a line like
  `Tel: 030 123 45 67` stays text. HTML is still escaped, and an e-mail address still
  becomes a mailto link.

## [2.8.3] - 2026-12-23

Four small things in the row of links at the bottom of the footer, the `footer_links`
setting. An existing site gets them by running `leap:template` again for
`resources/views/layouts/app.blade.php` and `resources/css/template.scss`, or by copying
everything about `footerRows` and the `.footer-rows` and `.footer-links` rules by hand.

### Added

- **An empty line in `footer_links` starts a new row.** It used to be ignored. The rows sit
  right under each other, on the right on a wide screen and on the left on a phone. A
  setting without empty lines gives one row, as before.

### Changed

- **A footer link to another site opens in a new tab.** An address that starts with
  `http://` or `https://` gets `target="_blank" rel="noopener"`, like the social links
  above it. A path on the site itself still opens in the same tab.

### Fixed

- **The footer links did not wrap.** On a phone a third or a longer link squeezed the
  others, because the row had to stay on one line. It now continues on the next line.
- **A line without a colon became a link with the text "0".** `footer_links` takes
  `label:url` per line, and a line with only a text has no url. It is now shown as that text.

## [2.8.2] - 2026-12-22

What an existing site does:

- Files on the visited address: run `leap:template` again, or add
  `config(['filesystems.disks.public.url' => url('storage')]);` to `boot()` in
  `AppServiceProvider` by hand. `leap:template --diff` says when it is missing.
- `laravel/head` 0.4: `leap:template` leaves an installed `laravel/head` alone, so move over
  with `composer require laravel/head:^0.4`. No stub changed.

### Changed

- **New installs get `laravel/head` 0.4.** It was pinned to `^0.3.0`. The scaffolded pages
  render the same `<head>` on 0.3 and on 0.4.

### Fixed

- **An svg was missing on any address other than `APP_URL`.** Leap does not resize an svg, so
  `<x-leap::responsive-image>` and `$media->url()` give the address of the public disk, and
  Laravel builds that from `APP_URL`. A new site is usually looked at on a test address while
  `APP_URL` already names the domain it will launch on, which still leads to the old site, so
  every svg there was a 404, and the `og:image` with it. Locally nothing showed it. The
  installer asks to add one line to `boot()` that lets the disk follow the request, and leaves
  a disk alone that has an address of its own, such as a bucket or a CDN. Outside a request,
  in a command or a queued mail, `APP_URL` is still what counts.

## [2.8.1] - 2026-12-09

Three fixes found while updating the demo. What an existing site does for each:

- The count on the search results page: run `leap:template` again for
  `resources/views/search.blade.php`, and add the two new keys to each `lang/xx.json`.
  `leap:template --diff` lists them with their translation. The old key with the `|` can go.
- The excerpt under a search result: run `leap:template` again for
  `app/Support/SiteSearch.php`, or change the `'excerpt'` line by hand.
- Leap images: run `leap:template` again, or add `'images' => ['enabled' => true]` to
  `config/leap.php` by hand. Check afterwards with `leap:template --diff`.

### Fixed

- **The result count on an English site came out in the fallback language.**
  `trans_choice()` takes the fallback locale's line when the current locale has no
  translation, and English, the source language, has none. With `app.fallback_locale = nl`
  the page read "10 resultaten voor ‘section’" under an English heading. The count is now
  two keys under `__()`, which has no such fallback, so it works without a `lang/en.json`.
  A test keeps `trans_choice()` out of the stubs.
- **A search result showed the raw HTML of an intro.** The excerpt was the description or
  intro cut at 120 characters, markup included, and the view escapes it, so a link showed
  up as `<a href="/features/sections/options">Se...`. It is now reduced to plain text, tags
  out and entities decoded, before it is shortened. The popup and the results page both
  read it.
- **`leap:template` left Leap images off on a config published before Leap had them.**
  Without an `'images'` section there was nothing to flip, so every
  `<x-leap::responsive-image>` kept serving the original. The installer now adds a small
  section with only `'enabled' => true`; Leap fills in the rest from its own config.
- **`leap:template --diff` ticked leap.images while it was off.** It read the text of the
  config file, found no `false` there and called it done. It now asks for the value the
  site runs with, `config('leap.images.enabled')`, and also says when
  `nickdekruijk/imageresize` is still installed. The installer warns about that as well.

## [2.8.0] - 2026-12-03

`leap:template` turns on `Markdown::withSecuredEncoding()` in `AppServiceProvider`, so form
input in a Markdown mail stays text. `leap:template --diff` says when it is off, or on but on
a Laravel older than 13.44.1. An existing site gets the line by running `leap:template`
again, or by adding it to `boot()` by hand. Check first whether the site writes Markdown
from the admin or the settings into a mail with `{{ }}`: links in that text turn into plain
text once the switch is on, so echo such a field with `{!! !!}` instead.

### Added

- **Form input in Markdown mail is escaped as Markdown.** A Markdown mail writes
  `{{ $name }}` into Markdown, and Blade escapes HTML, not Markdown. A name like
  `[Win](https://...)` typed into a public form became a real link, in a mail that often
  goes to an address the visitor filled in, with the site as the sender. The installer
  asks to add `Markdown::withSecuredEncoding()` as the first line of `boot()`, with the
  import, and leaves a provider alone that already has it.
- **`--diff` checks the switch and the Laravel version under it.** Below 13.44.1 the
  switch can be bypassed with a backslash, does nothing once the views are cached
  (GHSA-5xc4-gpwg-p8wq) and lets quotes break out of an attribute such as a button URL
  (GHSA-58jq-583v-r2jw). The installer warns about the version as well.

## [2.7.5] - 2026-12-02

`tests/Feature/SeoTest.php` of the scaffold expected the old em dash in `documentTitle()` and
fails from Leap 1.24.1. An existing site with that test fixes it the same way: two strings,
`'Over ons - Acme'` and `'Home - Acme'`.

### Fixed

- **SeoTest expects the hyphen of Leap 1.24.1.** The scaffolded suite failed on the two
  `documentTitle()` assertions.

## [2.7.4] - 2026-12-02

The title of the search results page joins the term and the site name with a hyphen, like
`documentTitle()` in Leap 1.24.1. An existing site gets this by running `leap:template`
again; it is `app/Providers/HeadServiceProvider.php`.

### Changed

- **Search results title with a hyphen.** `Search results for “x” - Acme` (translated on a
  Dutch site) instead of an em dash.

## [2.7.3] - 2026-11-25

"Show heading in navigation" on a text section gives a link that works. An existing site
gets this by running `leap:template` again; `leap:template --diff` shows what differs. It is
`PageController::getPages()`, `sections/default.blade.php` and `template.scss`.

### Fixed

- **A heading of the homepage in the navigation linked to another host.** Its link came out
  as `//#heading` (`/en//#heading` in another locale), because the homepage's slug is `/`.
  A browser reads `//` as the start of a host name. The link now starts from the same
  address as the page's own menu item: `/#heading` and `/en/#heading`.
- **A heading in the navigation had no anchor to jump to.** The text section never printed
  the id its link points at, so the link opened the page and stayed at the top. A heading
  that is switched on for the navigation carries it now; every other heading is unchanged.
- **A heading that was jumped to from the top of the page ended up behind the bar.** The bar
  is in the flow and shrinks during the jump, which moves the page up after the browser has
  decided where to stop. Headings with an id keep the full height of the bar free.

## [2.7.2] - 2026-11-24

`leap:template` leaves an installed `laravel/head` alone, so an existing site moves over
with `composer require laravel/head:^0.3`. No stub changed.

### Changed

- **New installs get `laravel/head` 0.3.** It was pinned to `^0.1.0`. 0.2 closes an
  injection through link attributes, 0.3 resolves the per-request head from the current
  container. The scaffolded pages render the same `<head>` on 0.1 and on 0.3.

## [2.7.1] - 2026-11-23

Needs leap 1.21, which reads the id out of a whole YouTube or Vimeo link. An existing site
gets the new hint by running `leap:template` again.

### Changed

- **The video section asks for the link or the id.** Its `video_id` field said to copy
  only the part after `?v=` or the number. Leap 1.21 takes the whole link as well, so the
  field now asks for the link, with a YouTube link as its placeholder, and mentions the id
  as the alternative.

## [2.7.0] - 2026-11-23

The search gets an optional results page, and Matomo now hears of what loads no page: a
filtered overview and a search. An existing site gets all of it by running `leap:template`
again, which also brings the new `App\Support\SiteSearch`; `leap:template --diff` shows
what differs. The results page stays off until `leap.search.page` switches it on.

### Added

- **A results page for the site search.** Set `leap.search.page` to `true` (`/search`), a
  slug, or a slug per locale (`['nl' => 'zoeken', 'en' => 'search']`), and the page lists
  every match, 20 at a time, with pagination. It is a plain GET form and list, so it works
  without JavaScript, and it carries `noindex, follow`. The popup then shows its best 8,
  with "Show all 23 results" under them when there are more, and Enter goes to the page.
  On a multilingual site each language has its own slug, and the language switcher keeps
  the term. The page answers before the page tree, so it hides a page with the same slug.
- **A change of address without a page load counts as a page view in Matomo.** The tag
  filter changes the address with `pushState`, so Matomo only ever saw the overview it
  started on. It now sends a `page:view` browser event for each filter picked, cleared or
  stepped back to with the back button, and the Matomo snippet in the layout tracks it
  with the new address and title. Going back past an anchor link shows the same view and
  is not counted. A project that adds a panel or modal with `pushState` sends the same
  event. GA4 counts history changes by itself, so it is left alone and nothing is counted
  twice.
- **The search is reported to Matomo as a site search.** The popup sends a `site-search`
  browser event with the term and the number of results, and the snippet turns the term
  someone stops at into a `trackSiteSearch`: once the field has been still for 1.5
  seconds, or when the visitor leaves for a result. The letters typed on the way do not
  count. On the results page the term is in `?term=`, which Matomo does not read as a
  search by itself: its first page is reported as the site search instead of a page view,
  the pages after it are page views, and the popup drops the term it was still waiting to
  report when it hands the visitor over, so a search counts once. Site Search has to be
  on for the website in Matomo.
- **`components/pagination`**, previous, page numbers and next as plain links, for any
  list that needs it. Laravel's own pagination views assume Tailwind or Bootstrap.

### Changed

- **What a term finds lives in `App\Support\SiteSearch`.** The ranking, the locale
  handling and the text extraction moved out of the Livewire component, which now only
  asks for results and shows them, so the popup and the results page always agree.
- **The popup lists up to 30 results instead of 10**, or its best 8 when the site has a
  results page. The list scrolls, so a large site shows its best matches first, and a
  small one no longer hides a match it has.
- **The result list is styled outside the popup too**, so the results page can use the
  same `search-results` markup.

### Fixed

- **A space before or after the term no longer finds nothing.** It was part of the term,
  and no title starts with one, so every such search said "No results found". The term
  is trimmed, also where the view decides whether to show results at all.

## [2.6.0] - 2026-11-11

A site installed from this release passes Larastan at level 5 without a baseline, and is
set up to keep checking it. Needs leap 1.19.7, whose docblocks the template's code relies
on. An existing site gets it by running `leap:template` again; `leap:template --diff`
shows which files differ and which models still need a line.

### Added

- **Static analysis comes with the install.** `leap:template` copies `phpstan.neon`
  (Larastan, level 5, `app/`, `parseModelCastsMethod`), adds `composer types:check`
  (`phpstan analyse --memory-limit=2G`) to `composer.json`, and runs
  `composer require --dev larastan/larastan`, all on one question. With `--no-install` it
  prints that command, as it does for laravel-lang. The script is written into the text
  of `composer.json`, so the rest of the file keeps its formatting. A `phpstan.neon` that
  is already there is never replaced, not even under `--fresh`: it is where a project
  includes its baseline.
- **`App\Contracts\Content`.** PageController, the live search and the item views handle
  the page and every content type without knowing the class, and static analysis then saw
  only `Model`: every `active()`, `getTranslation()`, `$title` and `$url` was an error.
  The interface describes what they read, and `Page` and every generated model implement
  it. It holds no code and the engine never checks it, so a model generated before it
  existed keeps working. `leap:content` copies it into a project that does not have it
  yet, since the model it generates implements it.
- **`--diff` checks static analysis too:** whether Larastan is installed, whether
  `composer types:check` is in `composer.json`, `phpstan.neon` as a file like the others,
  and which of the page and the registered content types do not implement `Content` yet.

### Changed

- **PageController and Search are typed against `Content`.** `indexModels()` returns
  `class-string<Model&Content>`, the items are `Model&Content`, and `Search::matches()`
  takes a template, because a `Builder<Page>` is not a `Builder<Model&Content>`. The
  optional `future()`, `past()` and `tagged()` scopes, which only some types have, are
  called through `scopes()`, after the same `method_exists()` checks as before. What the
  pages show is unchanged.
- **The breadcrumb trail is built without changing an element in place**, so its type
  matches what `breadcrumbs()` declares, and `HeadServiceProvider::breadcrumbSchema()` adds
  the ancestors and the current page one by one instead of filtering and pushing onto one
  collection. That push was why the check on the last crumb's URL read as always true. The
  JSON-LD is the same.
- **The sitemap entries are built with leap's `Sitemap::entry()`**, and the docblock of
  `entriesFor()`, which had drifted onto the method above it, is back where it belongs.
- **News: `date` is a `CarbonInterface`, built with `Attribute::make(get:)`.** The
  accessor said `?Illuminate\Support\Carbon` while the cast hands out `Carbon\Carbon`.
  `published_at` is a required column, so the date is never null. The scopes of all three
  archetypes now declare `Builder<self>`, which is what makes `published()` inside
  `scopeActive()` known.

### Upgrading an existing site

Run `leap:template` and take the new `PageController`, `Search`, `HeadServiceProvider`,
`Page` model and `app/Contracts/Content.php`. The content models were generated into the
project, so they are not overwritten: add `use App\Contracts\Content;` and
`implements Content` to each (the `--diff` names them), copy the `@param Builder<self>`
lines onto their scopes from the archetype's `stubs/content/*/Model.stub`, and in a news
type the new `date()` accessor as well.

## [2.5.1] - 2026-11-10

### Changed

- **Text is rendered with grayscale antialiasing on macOS.** `body` sets
  `-webkit-font-smoothing: antialiased` and `-moz-osx-font-smoothing: grayscale`, so
  Safari, Chrome and Firefox on a Mac draw text as thin as the design shows it, where
  subpixel smoothing made it look a weight heavier, light text on a dark background
  most of all. Other platforms ignore both properties. An existing site gets this by
  running `leap:template` again.

## [2.5.0] - 2026-11-10

Both changes are for a site that switched Leap's consent off (`LEAP_CONSENT=false`),
because its banner comes from somewhere else or because it has nothing to ask. With
consent on, the markup of the video section is the same to the byte. An existing site
gets this by running `leap:template` again; `leap:template --diff` shows what differs.

### Changed

- **A video plays on one click when consent is off.** The notice with "Load video" and
  "Always allow" showed there as well. With consent off nothing is stored, so "Always
  allow" remembered nothing and the visitor was asked again at every video. The notice
  is now only rendered while consent is on. Without it, the click on the play button
  loads the player, and that click is the informed act.
- **A line under the video names the provider when consent is off.** "Video from
  YouTube" or "Video from Vimeo", translated in all seven languages, so it is clear
  where the video comes from before the click. It stands where the notice is left out,
  and stays visible while the video plays. Nothing reaches the provider before the
  click, as before: the poster is the copy stored on the site.
- **The cookie overview section is only offered while consent is on.** The table shows
  the registry of Leap's own consent system, and on a site that arranges consent
  elsewhere it describes a banner the visitor never sees. A page that already has the
  section keeps rendering it. In the editor such a section shows as its stored values
  rather than as fields, which is how Leap shows any section it has no definition for.

## [2.4.2] - 2026-09-21

### Fixed

- **The site search read the sections column rather than the page.** Three things came
  with that. A section switched off in the editor stayed searchable, so a visitor could
  be sent to a page for a paragraph that is no longer on it. Every key of a section was
  searched, structure included, which made "left" a hit on each page with an image
  beside its text and "/sprekers" a hit on each page linking there. And the editor
  writes entities, so "caf&eacute;" was never found by anyone typing "café" and a phrase
  broken by "&nbsp;" was never found at all, in the SQL prefilter as well as in the PHP
  refinement.

  Section text is now taken from the active sections only, from the fields that hold
  text, with the entities decoded and tags turned into a space, so an address written as
  `Vrijheidscolleges<br>Vlampijpstraat 84` no longer hides the street. Script and style
  blocks are dropped contents and all. The prefilter tries the encoded spelling of the
  term next to the plain one and lets anything sit between the words of a phrase.
- **A better match further down the table is no longer dropped in silence.** Each source
  handed at most 30 rows to the refinement that decides what actually matches, so on a
  table of any size the result you wanted could be filtered out before it was ever
  considered. That ceiling is now 200 and is a safety valve rather than a result cap:
  the list itself is still the best 10.

## [2.4.1] — 2026-09-09

### Fixed

- **Sitemap addresses are percent-encoded.** `url()` does not do it and a slug is
  whatever an editor typed, so a page called "flora en fauna" put spaces inside a `<loc>`
  and the whole file stopped being valid XML — every URL in it, not only that one. An
  accent was the quieter half of the same bug: "cliëntroute" has to be sent as
  `cli%C3%ABntroute`, and written plainly it reads correct and is not.

## [2.4.0] — 2026-08-14

### Added

- **The install deletes `public/robots.txt`.** Leap serves `/robots.txt` from a route now, with
  the sitemap in it, and the file Laravel's skeleton ships wins over that route without saying
  so: the web server answers a file that exists without ever asking PHP. Asked like the other
  leftovers, so an existing answer stays yours.

- **`--diff` reports robots.txt by asking leap.** `php artisan leap:robots --check` knows what
  can be wrong with it (that file, a second route on the same address, a whole site closed to
  crawlers), so the doctor runs it rather than keeping a second copy of that knowledge. Left out
  entirely on a project whose leap predates the command.

## [2.3.0] — 2026-08-13

### Added

- **The frontend renders the editor's preview.** leap 1.10.0 adds a preview button that opens
  the frontend of the record being edited, including one that is switched off or written in a
  language `locales_published` leaves out. But only the frontend knows how one of its records
  becomes a page, so it has to say. The `Page` module and every generated content module now
  implement `NickDeKruijk\Leap\Contracts\Previewable`, each through the same view its live
  route renders: `page` for a page, `item` for a content item, the latter via a new
  `PageController::previewItem()` that recovers the type from the class the way `itemUrl()`
  already does. On the module, in `app/Leap`, which is where a project already describes that
  screen and already reaches for `PageController`; the models are untouched.

  `HeadServiceProvider` adds `noindex, nofollow` to a preview, on top of the `X-Robots-Tag`
  leap already puts on the response.

  Nothing about it widens what the site serves: a switched-off page still answers 404 on its own
  URL, stays out of the menu and stays out of the sitemap while its preview is open. There is a
  `tests/Feature/PreviewTest.php` asserting exactly that.

  Requires leap ^1.10. An existing site gets the button once it adds `Previewable` to its own
  modules; `leap:template --diff` shows what changed.

## [2.2.0] — 2026-08-13

### Changed

- **The frontend serves the published locales, not every configured one.** leap 1.9.0 tells the
  two apart: `leap.locales` is what an editor can write and `leap.locales_published` is what a
  visitor can read, so a translation can be typed over weeks without the finished half of it
  turning up on the site. The template read the first list in three places that decide what a
  visitor is given, and now reads the second: the Accept-Language redirect on the bare root,
  the sitemap, and `localeUrls()`, which is both the language switcher and the hreflang
  alternates. Leaving a language in either of those last two is what gets it indexed while it
  is still being written.

  Nothing changes for a site that does not set `locales_published`, where it means every
  configured locale. Requires leap ^1.9.

### Fixed

- **The slider parallax no longer discards an image's focus point.** It wrote
  `object-position: center 50%` onto every slide image on each scroll, so the focus point
  set in the file manager survived only until the first frame, and on a page that loads
  part-way down not even that. Nothing reported it, and the component's own inline
  `object-position` sat in the HTML the whole time, which is what made it hard to see: the
  markup looked right and the picture did not move.

  The effect now reads the crop the image starts with, once, and offsets from there, so an
  editor's framing is what moves rather than what is replaced. An image without a focus
  point still parallaxes from the centre, exactly as before.

  This lives in a stub, so an existing project picks it up by running
  `php artisan leap:template`. Preview with `leap:template --diff` first, since that
  command overwrites local edits to the same file.

- **`PageSeeder` seeds the shared tags on a site without content types.** `seedContent()`
  returned early when `config('leap.content')` was empty, and the tag block sat below that
  return, so a site with tags installed and no registered content types never got any. The
  filter bar above every overview stayed empty. Tags are shared, not per type, so they are
  now seeded before that check, which is the order the comment above them already
  described.

  This is a stub. A generated project keeps its own copy of
  `database/seeders/PageSeeder.php` and is unaffected until it runs `leap:template` again;
  `leap:template --diff` shows the drift.

## [2.1.0] — 2026-08-11

### Changed

- **The layout calls minify's Blade directives, and the template requires minify 5.0.**
  `{!! Minify::stylesheet(...) !!}` and `{!! Minify::javascript(...) !!}` are
  `@minifyStylesheet(...)` and `@minifyJavascript(...)`. `{!! !!}` is the syntax for
  unescaped output and is worth keeping rare, and an asset line never needed it.

  The constraint `leap:template` writes moves from `^4.0` to `^5.0` along with them,
  because the failure the other way round is a quiet one: Blade does not know a directive
  that was never registered, so on minify 4.x it leaves `@minifyStylesheet([...])` in the
  page as text and the site comes up without a stylesheet instead of failing.

  A generated project keeps the files it already has, so nothing changes until it runs
  `leap:template` again. One that does needs minify 5.0, which the command requires for
  it.

## [2.0.0] — 2026-08-10

Major for one reason: Laravel 12 is out. Everything else is additive to a project that
runs `leap:template` again, and invisible to one that does not — the stubs are copied
once, so a generated site keeps the files it already has until it asks for new ones.

### Changed

- **The document `<head>` is `laravel/head` now.** Between `<head>` and `</head>` the
  layout renders one `@head` directive; everything that used to be spelled out there —
  the title, the description, `robots`, canonical, the hreflang alternates and the whole
  Open Graph and X/Twitter set — is declared in a new
  `App\Providers\HeadServiceProvider`, which `leap:template` copies and registers in
  `bootstrap/providers.php`.

  Three layers, and the split matters: `defaults()` is evaluated once while the app
  boots, so nothing in it may read the locale, the database or the request; a view
  composer on `layouts.app` carries everything per-request; `errors()` wins over both on
  an error response. The composer fires for the error views too, which is why the 404 and
  503 stubs no longer pass `'noindex' => true` up through `@extends` — the status decides
  now, so a status without a view of its own is covered as well.

  The JSON-LD moved with it. `partials/schema.blade.php` is gone and the `BreadcrumbList`
  is no longer emitted by `components/breadcrumbs.blade.php`; both are built with
  `Schema::` in the provider and land in the head. The trail still comes from
  `PageController::breadcrumbs()`, so what a crawler reads and what a visitor sees still
  cannot drift apart. Gone with them: the `JSON_HEX_TAG` escaping trick, since the
  package escapes, and the hand-rolled `array_filter`.

  Newly in the head, and previously nowhere at all: `viewport` (it moved out of the
  layout), `color-scheme`, and a `<link rel="icon">`. The provider carries commented
  lines for the rest of the icon set, a web app manifest and theme colors — a project
  fills in the ones it has files for, since a `<link>` to an icon that is not there is a
  404 on every page load.

- **This package requires Laravel 13.** `laravel/head` depends on `illuminate/*
  ^13.17`, with no path back to 12. It is a dev dependency that scaffolds new projects,
  which start on the current Laravel; an existing site keeps the files it was already
  given.

  `laravel/head` itself is pinned to `^0.1.0` in the packages `leap:template` installs.
  It is a pre-1.0 package, so a 0.2 is free to rename the methods the copied provider
  calls — the pin makes that a deliberate bump with a stub update, not a surprise on
  `composer update`.

### Fixed

- **The shipped tests failed on every multilingual site that is not English-first.** Seven
  of them request `/` and expect a 200. On an install with `--locales=nl,en` they got a 302
  to `/en`, so a Dutch multilingual project failed its own suite the moment it was
  generated — and an English-first one never showed it.

  Nothing was wrong with the site. The bare root offers a first-time visitor the language
  their browser asks for, and Symfony's `Request::create()` — which every test request goes
  through — supplies `en-us,en;q=0.5` when nothing says otherwise. So in a test the browser
  always claimed to want English.

  A new `Tests\Concerns\ReadsTheSiteLanguage` says which language the test is reading in,
  and `BreadcrumbTest`, `MultilingualTest`, `PageRoutingTest` and `SeoTest` use it. A test
  that means something else still says so per request. `MultilingualTest` gained the other
  half of the story, which nothing covered: that the root does make the offer, once, with a
  302 and a `Vary` header.

## [1.1.2] — 2026-08-07

### Removed

- **The 404 page no longer writes a line about the visitor.** It ended in a
  `Log::warning` after `@endsection` recording the IP address, the user agent, the referer
  and `url()->previous()` on every miss — personal data with no retention, one line per
  guess a scanner made, shipped to every generated site and switched on for all of them.

  Logging a missing page is leap's job now: `leap.not_found_log`, off by default,
  throttled per path, with the address anonymized. It lives there because this package is
  a **dev** dependency — its service provider is absent on the server, which is the only
  place a 404 log is worth anything.

  Available from `nickdekruijk/leap` 1.5, and not required: on an older leap these pages
  simply log nothing, which is what they should have been doing all along. The requirement
  in `composer.json` is unchanged.

### Fixed

- **The skip link on the error pages landed nowhere.** `<main>` had no `id`; the target
  was an anchor with a `name` attribute, which browsers stopped honouring as a link target
  a very long time ago. So the one link a keyboard user has on those pages pointed at
  nothing — on the two pages where finding your way out matters most.

- **The error pages invited indexing.** They answer on whatever URL was asked for and the
  layout gives them a canonical pointing at themselves, so a scanner could have one empty
  page indexed per URL it invented. Both now pass `'noindex' => true` through `@extends`,
  and the layout renders `<meta name="robots" content="noindex, follow">` for it.

- **The error page copy was hardcoded Dutch** in a template that ships seven languages,
  while the button beside it went through `@lang` all along. Both headings and both
  sentences are translated now, in all seven.

  Existing projects keep their own copies of these views. Run `leap:template --diff` to
  see the changes and `leap:template` to take them — **the `Log::warning` line is the one
  to take**; a project that keeps its copy keeps logging IP addresses.

## [1.1.1] — 2026-08-07

### Changed

- **No Alpine expression in the stubs names a global any more.** `<body>` carried
  `x-on:scroll.window="scrolling = window.pageYOffset > 0"`; that behaviour is now a
  scroll listener inside `navigation()`, where it is ordinary JavaScript.

  It matters for a site that wants to keep `'unsafe-eval'` out of its
  Content-Security-Policy, which means loading [Alpine's CSP
  build](https://alpinejs.dev/advanced/csp). That build parses directive expressions
  itself, and refuses any value sitting on `globalThis` — so an expression naming `window`
  simply never evaluates. Quietly: a bar that does not change on scroll looks like a bar
  that was styled that way.

  Two things came along with the move. The listener is `{ passive: true }`, which the
  inline directive was not, and `scrolling` is answered once at init — a reload halfway
  down a page starts scrolled, and no scroll event is coming to say so.

  A new test walks every `.blade.php` in the stubs and fails on an Alpine expression that
  names `window`, `document`, `console`, `Math`, `JSON`, `localStorage`, `sessionStorage`,
  `navigator` or `location`.

  **This does not make a generated site CSP-ready.** The template renders
  `<livewire:search />` and takes Alpine from Livewire's bundle, which is the standard
  build; `livewire.csp_safe` would swap it for the CSP one at roughly 120KB. What this
  does is remove the one obstacle the template itself was putting in the way.

  Existing projects keep their own copies. Run `leap:template --diff` to see the change.

### Fixed

- **Matomo tracked nothing on installs that do not expose `matomo.php`.** The layout
  posted its hits to `{url}/matomo.php` and loaded `{url}/matomo.js`; both now point at
  `{url}/js/`. `js/index.php` ships with Matomo and serves either job — the tracker
  JavaScript and the tracking requests — so this works on a stock installation as well,
  and it survives adblockers far more often, because the filter lists key on "matomo" in
  the path.
  **Existing projects keep their own copy of `layouts/app.blade.php`**; run
  `leap:template --diff` to see the change and `leap:template` to take it.

## [1.1.0] — 2026-08-05

### Changed

- **Images come from leap now, not from nickdekruijk/imageresize.** The template's own
  `responsive-image` component is gone, and every section renders
  `<x-leap::responsive-image>` instead; the video poster, which has no Media row, calls
  `Leap::image($path, 1600)`. `config/imageresize.php` is no longer copied, the package is
  no longer installed or suggested, and the install switches `leap.images.enabled` on
  instead — without it the component serves every original at full size. `.gitignore`
  learns the resize directory from `leap.images.route` rather than from the imageresize
  config.
  The reason for the move is what imageresize could not do: its cache path came from the
  file's name alone, so replacing an image kept serving the old one until someone deleted
  the directory by hand. Leap puts the file's hash in the URL. See
  [leap's images.md](https://github.com/nickdekruijk/leap/blob/master/docs/images.md).
  **Existing projects are not touched by `composer update`** — the stubs only move when
  you run `leap:template` and accept them. Migrate at your own pace; the order that works
  is in [leap's upgrading.md](https://github.com/nickdekruijk/leap/blob/master/docs/upgrading.md#13--resized-images),
  and the short of it is that every `asset_resized()` has to be gone before
  `composer remove nickdekruijk/imageresize`.
- **Requires `nickdekruijk/leap` ^1.3**, which is where the component and `Leap::image()`
  come from.

- **A card row no longer asks the database what its columns are over and over.**
  `PageController::items()` skips the heavy `sections` and `meta` blobs by listing the
  table's columns and subtracting them — and that listing is a query against
  `information_schema`. It ran once per section and once more per tag in a teaser, so a
  home page with a work row, a photo row and a four-tag teaser paid for it five times:
  measured at 11,5 ms of a 42 ms query budget. The list is memoized per table for the
  request now (5 queries → 2, 11,5 ms → 2,6 ms on that page).
  The memo is keyed by the table name, not by the call site — `once()` folds a closure's
  `use`d variables into its hash, which is the only reason this is safe. Passing the table
  in through a plain `fn () =>` with nothing captured would serve the first table's columns
  to every other one.

## [1.0.8] — 2026-08-04

### Fixed

- **The starter `SectionRenderTest` no longer reaches across the network or leaves a file
  behind.** It renders a video section, and a video section fetches its poster from the
  provider once and stores it on the public disk — so every suite run made two calls to
  `img.youtube.com` (one to see whether the image exists, one to keep it) and wrote
  `video-posters/youtube-….jpg` into the project's own media library. It turned up in the
  file manager as a stranger nobody put there, and deleting it only lasted until the next
  run.
  The test now fakes both. Faking the request alone still writes the reply to disk, and
  faking the disk alone still makes the call: a suite that fails on a train is not a suite
  anyone trusts.
  **Note for anyone hunting something similar:** `Http::preventStrayRequests()` proves
  nothing here. `Video::get()` catches `Throwable` around its call, so the guard's own
  exception is swallowed and the test passes as though nothing was sent. Asking
  `Http::recorded()` what actually went out is the only reliable check.

## [1.0.7] — 2026-08-04

### Fixed

- **The page seeder writes plain strings on a single-language install.** `forSite()` cut the
  sample content down to the configured locales and always returned a per-locale array —
  including when `leap.locales` is null. Without locales leap stores a section field as a
  plain string, as the locales block in `config/leap.php` says in so many words, so every
  such install seeded a shape its own editor could not read: the section fields showed
  *"[object Object]"* in `/admin`. A fresh install is fixed by this release alone; a site
  that was already seeded wants leap 1.2.1 alongside it, which resolves the shape that is
  already in its database — so no site needs its content migrated by hand.
  The Spatie columns are unaffected — `title`, `slug` and the rest stay per-locale JSON
  whether a site serves one language or five, which is what keeps switching to a second
  language a config change rather than a migration. Assigning a plain string to a
  translatable attribute simply sets it for the current locale.

## [1.0.6] — 2026-08-04

### Fixed

- **The starter `ItemsSectionTest` no longer errors on a single-language install.** Its
  page helpers destructured two locales out of `leap.locales` — `[$default, $secondary] =
  $this->locales()` — so a site installed with one language failed all fifteen of its
  tests on `Undefined array key 1` before asserting anything. None of what the file covers
  is language-specific (card layout, column counts, teaser links, tag filtering), so
  skipping it the way `SearchTest` skips locale scoping would have cost real coverage on
  exactly the installs the template defaults to. A `perLocale()` helper now builds the
  translations array from the locales the install actually has: a value past the last
  locale is dropped, a locale past the last value repeats the first, and callers still
  write both languages out. Verified against a one-locale and a two-locale install.

## [1.0.5] — 2026-08-04

### Added

- **`--email=` names the admin user the install ends with.** The closing step defaulted to
  `test@example.com` and, under `--fresh`, used it without asking — so an unattended install
  always left behind Laravel's seeded address, and giving the project its real account meant
  a second `leap:user` run and a stray user to clean up afterwards. `--email=you@example.com`
  now supplies that username, and because naming the account already answers *"Create an
  admin user now?"*, the question is skipped. The value goes to `leap:user` under
  `leap.credentials[0]`, so a project that logs in with something other than an e-mail
  address is served too. Without the flag nothing changes: `--fresh` still falls back to
  `test@example.com` and an interactive run still asks, with that address as the default.

## [1.0.4] — 2026-07-28

### Changed

- **Which language is the default is its own question.** It used to be whichever box you
  ticked first in the language multiselect — an order nothing on screen shows, since every
  selected line looks the same. Unticking the current default and ticking it back moved it
  to the end of the list, and `/` and `APP_LOCALE` went with it without a word. Picking two
  or more languages now asks *"Which language is the default?"*, with the one the project
  serves today marked `(current default)` and pre-selected, so pressing enter changes
  nothing. `--locales` and `--fresh` are unaffected: the first code given still leads.

### Fixed

- **A project that already has the tag filter is no longer asked about it.** All six files
  present meant the question had one meaningful answer — no removes nothing, yes copies
  what is already byte-for-byte there — so a re-run asked for nothing. It is skipped now,
  the way the sitemap and catch-all routes already skip themselves. An explicit `--tags` /
  `--no-tags` still decides, and a stub a later release changed is still offered per file.

## [1.0.3] — 2026-07-28

### Fixed

- **The language picker forgot the languages the site already has.** It was seeded from
  `APP_LOCALE` alone, so re-running the installer on a multilingual project offered a
  single pre-selected language and the rest had to be ticked back by hand — and anything
  missed was dropped from every step that reads the answer, `lang/<code>.json` first of
  all. It now pre-selects the keys of `leap.locales`, in the order the config declares
  them, and falls back to the app locale only when the site is monolingual. A locale the
  picker ships no display name for (`pt-br`, `sv`) is listed under its own code rather
  than silently left off the list it is already on. `--locales` is unchanged.

## [1.0.2] — 2026-07-28

### Fixed

- **Removing Laravel's welcome route left its closing `});` behind.** The pattern that
  matched `Route::get('/', …view('welcome')…)` ended in a lazy `.*?;`, and in the default
  multi-line block the very next character after `view('welcome')` is already a `;` — so
  the match stopped there and the closure's own `});` survived on its own line. That is a
  parse error in a file the installer had just written: `artisan` and the site both die
  on it. The tail is now spelled out and covers the closure form, the arrow fn, and a
  chained `->name()` after either. A project already hit by this can delete the stray
  `});` by hand; nothing else was touched.

- **The tag filter was never offered to a project without content types.** The question
  sat inside the content-type step, after the early return that fires when `--models` is
  empty — so a site that did not know its content types yet was never asked and silently
  got no tags, with nothing said about it. It is its own step now, asked before the
  content types are generated and phrased as *"Add the shared tag filter?"*. None of the
  six files it installs needs a content type: the tags live in their own two tables and
  reach a model polymorphically, and `leap:content` picks up an existing `App\Models\Tag`
  on its own — so tags first and content types later is a valid order. `--tags` and
  `--no-tags` are unchanged and now apply with or without `--models`.

### Added

- **Every `.php` file the installer patches is parsed before it is written.** All of the
  route, seeder and config patches are regex or string replacements on source code, and
  one that matches slightly wrong takes the whole project down. `updateFile()` now tokenizes
  the result first, and on a parse error leaves the file untouched and says so instead of
  writing it out.

## [1.0.1] — 2026-07-23

### Added

- **PHP 8.5 is tested and supported.** The CI matrix gains it as a third runtime, so it
  now runs PHP 8.3/8.4/8.5 × Laravel 12/13 × prefer-lowest/prefer-stable. `composer.json`
  already required `^8.3`, which allowed 8.5 all along — nothing changes for an existing
  install, but the combination is verified now instead of merely permitted.

## [1.0.0] — 2026-07-23

The stable release, tagged in lockstep with `nickdekruijk/leap` 1.0.0.

Nothing here changes what the installer writes; a generated project is byte-for-byte the
same as under 0.10.18. Upgrading is a constraint bump.

### Changed

- **Requires `nickdekruijk/leap: ^1.0`** (was `^0.10.15`). The two packages are released
  in lockstep at the same version number, and a breaking leap release (2.0) will be
  paired with a new major here. Within the major you can update either on its own.

### Added

- **A `LICENSE` file.** The package has always been MIT — `composer.json` and the README
  both said so — but the licence text itself was missing from the repository.

- **CI.** `.github/workflows/tests.yml` mirrors leap's matrix: PHP 8.3/8.4 × Laravel
  12/13 × prefer-lowest/prefer-stable, plus a Pint style job. The suite existed and was
  runnable with `composer test`, but nothing ran it on push.

- **Releases are published from the changelog.** Pushing a tag now creates a GitHub
  release with that version's `CHANGELOG.md` section as its notes. Packagist reads tags
  and never needed them, which is why no tag so far produced one.

### Fixed

- **`laravel/pint` must be 1.18.1 or newer.** `UserModelPatchTest` shells out to
  `vendor/bin/pint` to prove the patched User model is pint-clean, and the v1.18.0 phar is
  broken on its own — every run dies with `Call to undefined method
  PhpCsFixer\Config::setParallelConfig()`. Only a `--prefer-lowest` install picked it up,
  which is why the brand-new CI found it and local runs never did.

### Tests

163 cases, closing the three gaps `BACKLOG.md` recorded:

- `FrameworkTranslationRepairTest` covers the `installFrameworkTranslations` repair path
  — a stale bare stub with and without `laravel-lang/common` present, the missing-and-stale
  union in one `lang:add`, a published locale the template ships no stub for, and English
  never being repaired.
- `SearchLocaleColumnTest` asserts both driver branches of `Search::localeColumnExpr` as
  strings, so the MySQL `JSON_UNQUOTE/JSON_EXTRACT` path is finally executed on a
  sqlite-only suite — including the ISO-shape guard on the interpolated locale.
- `ContentDeleteDestructiveTest` covers what `--drop-table` does to the database:
  `forceDelete` on the overview page, tag-link cleanup scoped to the one type, the
  migrations-row removal, and that none of it happens without the flag.

`App\Models\Page` now comes from one shared fixture instead of an `eval()` per test file.
The definitions had drifted — a bare class in one, an Eloquent model in another — and
whichever ran first won, so a test could pass or fail on suite order alone.

## [0.10.18] — 2026-07-23

### Security

- **`leap:content-delete` no longer deletes without confirmation in a non-interactive shell.**
  A run with no TTY (CI, a script) was treated as consent: the five generated files were removed
  and the overview pages force-deleted without `--force` and without asking. A non-interactive
  run now refuses unless `--force` is passed explicitly.

- **Free-text locale codes are validated.** The "other…" locale entry accepted any string, so a
  typo like `english` became a locale code, a `lang/english/` directory and an `/english` URL
  prefix. Codes are now checked against an ISO-639 shape (`nl`, `en`, `pt-br`) and skipped with a
  warning otherwise. The search component's locale-column SQL applies the same shape check to the
  locale it interpolates, as defence-in-depth.

### Fixed

- **The welcome route is matched tolerantly.** `serveFromThePageTree` compared `routes/web.php`
  against the exact default multi-line block, so a reformatted route (Pint, an arrow function, a
  one-liner) slipped past: the catch-all was added while the welcome route stayed, and `/` kept
  showing the welcome view — the very failure the code warns about. It now matches any
  `Route::get('/', …)` that returns `view('welcome')`.

- **`APP_LOCALE` is added to `.env` when it is missing.** `configureLocales` only updated an
  `APP_LOCALE` line that already existed, so a project whose `.env` omitted it got `leap.locales`
  set while `APP_LOCALE` stayed at its default — the mismatch `Leap::detectLocale` avoids. The
  keys are now appended when absent.

- **File operations no longer depend on the current working directory.** `copyFile`,
  `copyOrReplace`, `copyDir`, `deleteFile` and the welcome-view removal used paths relative to the
  process CWD, which only happened to equal the project root. They now resolve through
  `base_path()`, so a run from a subdirectory (or under Octane/queue) writes to the right place.

- **Page-path builders can't hang on a corrupt parent chain.** `PageController::localePath`,
  `breadcrumbs` and `Search::resolvePageUrl` walked the parent chain with no cycle guard, so a
  page whose ancestor points back at it would recurse or loop forever. Each now tracks visited ids.

- **`--diff` shows each changed file's own diff.** The project path was computed in the loop that
  sorts the files into changed/new/unchanged and then reused in the loop that prints them, where it
  had long since become whichever file the first loop ended on — `lang/nl.json`, since the
  conditional files are appended last. Every "changed:" heading was therefore followed by a diff of
  that one file against the stub being reported: hundreds of lines reading as though the whole file
  were being rewritten, with the actual change nowhere in it. Reported from a project where the
  first heading was `PageController.php` and the diff under it was the Dutch translations.

- **A stray "/" deeper in the page tree can no longer hijack the homepage.** `homePage()` took the
  first active page carrying the reserved "/" slug, wherever it sat in the tree — but "/" only
  means "the homepage" at the root; deeper down it resolves to its parent's own path. It now only
  considers root pages, so old or hand-edited data cannot displace the real homepage. The slug
  hint on the Page module explains the "/" convention as well.

### Changed

- **The content-registry regex lives in one place.** `TemplateCommand::reorderContentRegistry`
  inlined its own copy of the `'content' => [ … ]` expression twice; it now reuses
  `ContentCommand::CONTENT_ARRAY`, so the match that registers and the match that reorders can no
  longer drift apart.

## [0.10.17] — 2026-07-23

### Changed

- **Slug fields sit directly under their title, with a hint on what they are.** The `Page` and
  news `slug` fields moved to right after `title` (so the editor's new "title changed, update the
  slug?" suggestion appears where you are looking) and gained a hint explaining the slug is the
  last part of the URL, appended after any parent/overview path, and derived from the title when
  left empty. Requires the matching leap release that adds the suggestion.

## [0.10.16] — 2026-07-22

### Added

- **Search results are ordered by how well they match.** They came back in the order the sources
  happen to be read in — every page first, then each content type — so a card actually called
  "Consent" sat below three pages that mention the word once in a section body, and ten page hits
  pushed every content item off the list entirely. Each result is now scored: an exact title beats
  a title that starts with the term, which beats a title that contains it, which beats a match in
  an intro or description, which beats a match somewhere in a section. Ties keep the order they
  arrived in, so equally good results still read in each source's own order — pages by their menu
  position, releases by date.

### Fixed

- **A page in the search results now links into the language you are reading.** Item results have
  always been built by `PageController::itemUrl()`, which carries the locale prefix; a page result
  was built from its slugs alone, so every page hit on `/nl` sent the visitor to the default
  language's copy of that page. It gets the same prefix now. The path cache behind it is keyed by
  locale as well — slugs differ per language, and a cache that forgets that hands one language's
  paths to another.

- **The search overlay scrolls once the results outgrow it.** The panel had no height limit and
  nothing to scroll, so with a screenful of hits the last ones sat below the fold with no way to
  reach them. It is a column now, capped at the viewport minus the offset it opens at, with only
  the result list scrolling — the field you are typing in stays where it is. `overscroll-behavior`
  keeps a flick at the end of the list from scrolling the page behind it.

- **The logo links to the homepage of the language you are reading.** It pointed at `/` from every
  page, so one click on a prefixed page dropped the visitor into the default language. The 404
  page's way back had the same hard-coded root, and its label was hard-coded Dutch on every site,
  whatever language it was installed in — it is a translation key now, shipped in all seven
  languages the template carries.

- **Search no longer memoises page paths for the life of the process.** The path cache was a
  `static` inside the method, which outlives the request in a long-running worker: after a slug was
  edited, results kept pointing at the old address until the worker was replaced. It is an instance
  property now — one request, one memo — and so is the column-exists cache beside it.

## [0.10.15] — 2026-07-22

### Added

- **A first-time visitor on `/` is offered the language their browser asks for.** A multilingual
  site served its default language to everyone who typed the bare domain, however loudly their
  browser said otherwise — a Dutch visitor landed on the English homepage and had to find the
  switcher. `PageController::route()` now reads `Accept-Language` on the root and redirects to
  `Leap::localePrefix($preferred)` when it names one of the site's own locales other than the
  default.

  Everything about it is deliberately narrow. **Only the bare root**: every other URL already
  says which language it is in, in its prefix. **Only once**: each frontend request records the
  locale being read in the session, so the redirect fires before the first page and never again
  — a visitor who then picks the other language by hand keeps it. **Only with a header**: a
  crawler sends none and keeps seeing the default locale on the unprefixed URLs that the sitemap
  and the hreflang alternates point it at. And **only a 302**, because a language preference is
  not a move: the same URL answers differently for the next visitor.

  The root's response carries `Vary: Accept-Language`, without which a proxy or CDN would hand
  one visitor's language to everyone behind it.

  A language the site does not speak changes nothing: `getPreferredLanguage()` falls back to the
  first of the list, which is the default locale, so an unmatched browser stays put.

  Note for existing projects: a test that asserts the root renders the default language while the
  test client asks for another one now meets the redirect. The template's own `MultilingualTest`
  sends `Accept-Language: nl` on the one request where that mattered — Symfony's test client
  always sends a header of its own, asking for English.

## [0.10.14] — 2026-07-22

### Added

- **Live demo site.** [leap.nickdekruijk.nl](https://leap.nickdekruijk.nl) is a stock
  `leap:template` install showing what the stubs produce; log in on
  [/admin](https://leap.nickdekruijk.nl/admin) with `info@example.com` / `leapdemo`.
  It resets to its seeded state 15 minutes after the last change.

### Fixed

- **A slide with an image no longer swallows its own text.** The image sat in the flow at
  `height: 100%`, so the container holding the heading and body was laid out underneath it and
  the slider's `overflow: hidden` cut it off. Only slides without an image — the placeholders
  every seeded site starts with — showed their text, which is why this survived until the first
  real photo was uploaded. The image is taken out of the flow and the content sits above it.

- **White slide text is legible over a photo.** The white default was written for the placeholder
  gradient, which is dark by construction; a photograph is not, and the text washed out over its
  lighter areas. A slide carrying an image and white text now gets a gradient scrim behind the
  content. Slides with dark text and the placeholders are untouched.

## [0.10.13] — 2026-07-21

### Added

- **`leap:template --diff` now reports the whole install, not only the files.** It compared a
  sha1 per template file and said nothing else — while a release that adds a database column or
  a translation key touches no file this project has. Those arrive silently and show up as an
  admin that refuses to save (this release's own `pages.breadcrumb`) or a Dutch page in English.
  On top of the file diff it now reports:

  - **columns a later release added**, read from the stub migrations themselves rather than a
    list that has to be kept up, with the declaration and a `make:migration` line to copy out.
    A table that is not there is skipped: no database is an unanswered question, not drift.
  - **translation keys the template added and this project never got.** A `lang/<code>.json` is
    no longer diffed at all: it is not a copy of the stub — the site has its own strings and
    `lang:add` merged Laravel's whole vocabulary into it — so only the one direction is drift.
    In leap-test that turned 290 lines of the project's own translations into one line, and the
    key the diff did flag turned out to be present all along, in a different position.
  - **the install steps that leave no trace in a file**: the catch-all and sitemap routes, the
    `public/storage` link, the `.gitignore` rules, `leap.tinymce.content_css`, `PageSeeder` and
    `WithoutModelEvents` in `DatabaseSeeder`, the Leap traits on `User`, the frontend packages
    and Laravel's own translations per locale. Each is one line with a ✓, or a ✗ with the
    command that fixes it.

  It still writes nothing and still exits 0 — it is a report, and it has to be safe to run in a
  project that is customised on purpose.

- **The install now offers Laravel's own translations for the languages you picked.** It already
  copied `lang/nl.json` — the template's own strings — but the framework's, the validation errors
  and the password mails, stayed English, so a fresh Dutch site rejected a form in a language it
  does not speak. `leap:template` now runs `composer require --dev laravel-lang/common` and
  `php artisan lang:add <codes>` for every chosen non-English locale that has no `lang/<code>/`
  yet. Laravel ships no translations of its own — `lang:publish` only writes `lang/en` — and the
  package is a dev dependency because it publishes files into the repository and nothing at
  runtime depends on it afterwards. `lang:add` merges into an existing `lang/<code>.json`, so the
  template's strings survive. An English-only site is not asked and `--no-install` prints the
  commands instead of reaching Packagist.

  A re-run does not ask again, but it does merge those keys back: copying the template's
  `lang/<code>.json` over your copy puts the bare stub back, and the framework's strings would be
  gone with it. Accepting that overwrite already answered the question, so the merge happens
  without a second one.

- **A breadcrumb on every page but the homepage.** A detail page carried a lone link to the
  overview it hangs under, and an ordinary page had nothing at all: a visitor on
  `/over-ons/diensten` was told neither where they were nor how to step back up. The trail —
  the homepage as a house icon, every ancestor, then the current page — comes from
  `PageController::breadcrumbs()` and is rendered by `components/breadcrumbs.blade.php`, which
  the layout drops above the content. It shows itself whenever the trail is longer than a single
  step, so the homepage keeps quiet without a rule of its own.

  The page you are on is named but never linked, since it is a position rather than a
  destination, and neither is an ancestor whose slug is untranslated in the active locale — the
  same pages the router already refuses to serve there. In front of the trail sits a **back
  link** to the page above: a plain `<a>`, so it survives a visitor arriving from a search
  result and a crawler follows it, upgraded by Alpine to the browser's own back when the
  referrer *is* that page — which returns a filtered, scrolled overview exactly as they left it,
  for no request.

  Editors get a **"Toon kruimelpad" switch per page** (new `breadcrumb` column, on by default);
  a content item follows the overview page it lives under. Existing sites need the column added
  by hand — the migration stub only runs on a fresh install — and `leap:template --diff` now
  names it, with the migration line to copy out.

- **The `BreadcrumbList` structured data now describes the whole trail**, on ordinary pages too.
  It used to be written by the item schema partial, listing two steps and skipping the homepage,
  and it was the only place a page's position was recorded. It is emitted from the same trail the
  visitor sees, so the two cannot drift apart.

- **A starter test for what the section views render**, covering the above: the carousel opens
  and closes exactly once whichever slide is switched off, the white text follows its switch, and
  a text section saved under `dark_background` still comes out white.

- **The tags on a detail page are links now.** They looked exactly like the filter chips above
  the overview — same shape, same colour — and did nothing when clicked. A visitor reading a
  project tagged "hout" had to go back up and find that chip themselves. Each tag now points at
  its type's overview with `?tag=` already set, the same URL the filter chips use, so the two can
  never disagree on the slug. A type without an overview page has nowhere to send them and keeps
  its chips as plain text.

### Fixed

- **The breadcrumb starter test is installed.** It was listed among the template's files but not
  among the tests the installer copies, so a fresh project never got it — and `--diff` reported
  it as missing from then on.

- **The `BreadcrumbList` no longer writes a step a crawler cannot follow.** An ancestor with no
  slug in the active locale — a page that only groups its children — has no URL, and it was
  written into the structured data without one. Every step but the last needs an `item`, so such
  an ancestor is left out of the JSON-LD and the steps behind it close up. The visible trail
  still names it: a visitor is helped by the name, a crawler only by a list it can follow.

- **A title holding `</script>` can no longer break out of the JSON-LD block.** Both structured
  data blocks encode with `JSON_HEX_TAG` now. Editor input, so nothing was open to the outside,
  but it took one flag.

- **A detail page starts at the same height as the overview it came from.** Every section opens
  at `--space-xl`, but an item's header opened at `--space-l`, so stepping from an events
  overview into an event pulled the title up by a step. Nobody could see it while the two pages
  began with different things; now that both start with a breadcrumb, the gap under it jumped.

- **"Witte tekst" on a slide does something in both positions.** The view asked `@isset()`, but a
  switch that is off stores `false` rather than dropping the key — so every slide was white and
  the option was decoration. And a slide with no image draws a dark gradient and is styled white
  for contrast, which an *absent* class cannot override: switching the option off has to say so.
  The slide content now carries `white` or `dark-text`, and the placeholder rule stands down for
  `dark-text`. A slide saved before the option existed has neither and keeps the old default.

- **Deactivating a slide no longer lets the next section slide over the carousel.** The cause is
  in leap 0.10.15, which this release requires. The `->where('active', true)` in `page.blade.php`
  and `item.blade.php` is gone with it — `sections()` filters now, and doing it in the template
  was what broke the carousel.

- **An overview page has an h1 again.** A news or events overview is a page with one card row on
  it, and that row's heading was hard-coded to `h2` — so the page had no h1 at all, and the
  heading rendered at body size on top of it, since `.article` (which restores heading sizes
  after the reset) sits on the cards rather than on the row's header.

  Which section carries the h1 is decided by the page now, in
  `PageController::headingSectionIndex()`, and handed to each section as `headLevel`. It is the
  first section that renders a heading *and* has it filled in — a rule the text section could not
  apply on its own, because a section cannot see whether an earlier one already held a heading.
  A quote and a video are skipped: neither renders a heading, and the h1 used to land on them and
  disappear. `item.blade.php` hands out `h2` throughout, its header having the h1 already, which
  is what the `hasHeading` flag used to say.

- **A carousel no longer carries the h1.** It swaps its content every few seconds, so the heading
  a visitor happens to land on — or that a screen reader reaches — is not the one the page is
  about. Slide headings are `<p class="head">`, sized as before. A single slide is a static hero
  rather than a carousel and does take the h1, which leans on leap 0.10.15 dropping inactive
  sections before a run is marked: switch one of two slides off and the one left over is a hero.
  A slide on an item detail page used to render a second h1 next to the item's title; it no
  longer can.

- **An empty heading renders no tag.** The text section wrote its tag unconditionally, so a
  section with no heading left a bare `<h1></h1>` on the page — worse for search engines and
  screen readers than no heading, and it took the h1 away from the section that did have one.

### Changed

- **A background photo is shown as it was uploaded.** A text section with white text laid a 45%
  black wash over its background photo, so every photo behind one came out muddier than the
  editor picked it — and there was no way to say no. Choosing a photo that carries white text is
  their call. The wash is gone, and with it `.section-overlay`. A section with no photo still
  gets the gradient, so the text has something to sit on either way.

- **"Witte tekst" now means the same thing in every section, and says the rest in a hint.** A
  slide read "Witte tekst (voor op donkere achtergrond)" and a text section "Donkere achtergrond
  (witte tekst)" — near-mirrors, each naming what the other one's label left out. Neither was
  right for long: "donkere achtergrond" is not what happens when the section already has a
  background photo, where the switch only lays a wash over it.

  Both are "Witte tekst" now, because that is the thing an editor is after either way — the
  backdrop is dark and the text has to hold up against it. How each section gets there differs,
  and that is what the hint under the switch is for. It has room for all of it, which the label
  never had: a text section with white text also turns its links white, and stands a gradient in
  when there is no photo behind it.

  The field and its CSS class followed the label. `dark_background` is `white_text`, the same
  name the slide already used, and the class on the section is `white-text` rather than `dark`
  — on a slide, `white` as well. A page saved under the old key still renders white:
  `sections/default.blade.php` reads `white_text` and falls back to `dark_background`, and the
  editor writes the new name from the next save. A project that styled `.dark` in its own
  `project.scss` has to rename that rule.

- **A new slide starts with white text on.** It was off, which read as a considered default and
  was not one: `Attribute::default()` is only written when it is truthy, so the option was simply
  absent on a new slide and the answer came from the placeholder styling instead. Touch the
  switch twice and the same slide turned dark, because now the `false` was really there. A slide
  is a photo with text over it and is nearly always dark enough to want white, so that is what it
  starts as — and it is the switch that decides either way, not the history of the section.

- **The seeded slides say white text.** They ship without an image, so they draw the dark
  gradient and were only white through the placeholder's own default — which the option can now
  override. Saying it outright keeps them readable, and keeps them so once a real image is put
  behind them.

- **An overview honours `?tag=` before Alpine boots.** The filter was client-side only, which was
  fine while the parameter could only be set by a click. Now that a link arrives on a filtered URL,
  the whole grid would paint first and the non-matching cards blink out a moment later. The server
  states the same answer up front: the chip rendered active, the other cards with `display: none`,
  which is the very style `x-show` writes — so Alpine takes the hiding over on boot and "All" still
  brings everything back. A `?tag=` no chip offers is ignored rather than emptying the grid.

## [0.10.12] — 2026-07-20

### Added

- **Requires leap 0.10.14.** The "view all" URL field is hidden until its label has text, through
  `showIf()` — named `showWhenTrue()` before 0.10.14, and unable to read a translatable trigger
  before it.

- **A card row chooses its own layout, and how many cards stand side by side.** The limit decided
  everything: empty meant every item in a grid, a number meant a sideways-scrolling teaser. So a
  row of six in three columns — a teaser that reads as part of the page rather than a filmstrip —
  could not be asked for at all. One setting was doing two jobs.

  Layout and column count are their own fields now. A section saved before they existed has
  neither and falls back to the old rule, so nothing rearranges itself on upgrade. The count
  applies to both layouts and means the same in each: how many cards stand beside one another. All
  three screen sizes are written into the section's `style`, because `grid-template-columns` takes
  a track count and `repeat()` will not evaluate a `calc()` — CSS cannot narrow the number down for
  a tablet by itself. A tablet gets at most two, a phone one.

  A horizontal row does its own arithmetic, which `calc()` does allow, so its cards are as wide as
  the count asks for plus half of the next one. That half card is the only thing that says the row
  continues; the width used to be a flat `min(80vw, 360px)` that happened to leave a sliver at the
  usual content width and nothing at others.

  A teaser also links to the overview it previews, falling back to the page that lists its type.
  That URL was there all along — `items()` builds it to give every card its detail link — but it
  had to be typed into two fields by hand, so in practice it was left empty. `PageController` now
  exposes it as `overviewUrl()` and uses it for both.

- **The install ends with a user that can open the admin panel.** Leap's `role_user` migration
  seeds the superuser role and attaches the first existing user to it — but a fresh install has
  no user yet, and the installer only seeds `PageSeeder`, so nothing ever claimed that role.
  Whoever ran `db:seed` afterwards got Laravel's `test@example.com` without one, which
  `RequireRole` answers with a 403: an install that finished successfully and still had no way in.

  A last question now creates the user (defaulting to that same address, so an already seeded one
  is reused rather than duplicated) and hands it the role, via `leap:user --role` — which is why
  this needs leap 0.10.13. Under `--fresh` it runs unattended and prints the generated password
  once. Decline it, or migrate nothing, and the closing summary still says how to do it by hand.

- **`leap:content-delete` takes a generated content type back.** `leap:content` wrote five files,
  a registry entry, a table and the page that lists it, and nothing undid any of that. A typo in
  `leap:template --models=…` therefore cost an afternoon of hand-editing across six places, and
  missing one of them left `leap.content` pointing at a class that no longer existed.

  Files and the registry entry go. The table, its migration record, its tag links and its overview
  page are a separate question that defaults to no, with the row count in it, so a reflex Enter
  keeps the data; `--drop-table` answers it up front and a run without a tty never drops anything.

  The name is checked against what owns the registry key before anything is touched.
  `Str::plural('Events')` is `Events`, so deleting a stray type generated from a plural name
  derives to the real `Event`'s table, page and registration — without that check the command
  would be more dangerous than the hand-editing it replaces. It removes the stray files and leaves
  the rest alone, saying so.

- **The accordion opens and shuts as one movement.** 0.10.11 styled it and left the panel to the
  browser: the chevron turned over 0.2s while the panel snapped, which read as two events rather
  than one. Chrome animates to the real height through `interpolate-size`; Safari and Firefox have
  `::details-content` but not `interpolate-size`, and there is nothing to load that would give it
  to them, so `scripts.js` measures each panel and hands the height to CSS as `--panel-height`.

  Closing is taken over in JavaScript as well. A `<details>` drops its content the moment the
  `open` attribute goes, so the panel is gone before a transition can run — `content-visibility`
  with `allow-discrete` is supposed to hold it there and Safari does not honour it. The element is
  kept open until the panel has travelled, and a `.closing` class turns the chevron back on the
  click rather than at the end. Where the CSS route works, none of this code runs at all.

- **A content item's tags are chips on its detail page.** The filter above an overview and the tags
  on the item itself are the same thing, but only the filter looked like it: the detail page put a
  "Tags" label beside the names glued together with commas. The chip is described once now and both
  places use it — the filter on its `<a>`, which Alpine intercepts, and the detail page on its
  `<li>`, which is only a label. The filter chips gained the rounded corners they lacked.

- **A news-shaped item is dated by its publication.** An event has a `date` column and always
  showed one; a news item has only `published_at`, so its cards and its detail page showed no date
  at all. Being published is what dates such an item, so a `date` accessor hands that to the shared
  item views. It sits on the model rather than in the views on purpose: a type with no meaningful
  date then has none, instead of every type inheriting a fallback it did not ask for.

  Dates now open with the weekday — written out on a detail page, abbreviated on a card where the
  line has to stay narrow. Dutch abbreviates with a full stop, which reads as a typo beside the
  number, so that is dropped.

- **Tags are filterable in the admin list.** The field exists so that content can be found by them,
  but in the overview it was only a column: no index, no filter. All three content archetypes ship
  the same field and now get the same treatment.

### Changed

- **Seeded events have varied times, and two deliberate edge cases.** Every seeded event ran
  20:00–22:00 on a date picked at random between a month back and three months on. That said
  nothing about how a card handles the width of a time, never produced either case the model has a
  rule for, and — because an overview shows upcoming events by default — made a set of six turn up
  as anywhere between two and six, differently on every reseed.

  Times land on the half hour and run one to four hours. The seeder asks for six upcoming and six
  finished, so a section set to past or both has as much to show as the default one, and two of the
  upcoming ones are deliberate: one running past midnight, which ends the next day, and one with no
  end time, which lasts until the end of its own day. Both are dated `future()` on purpose — being
  created is not the same as being seen, and a random date could hide the very thing they exist to
  demonstrate.

### Fixed

- **A select option is translated with `__()`, not with a per-locale array.** Leap resolves such an
  array for `label()` and `hint()`, but the options of a select are printed as they are — so an
  array reaches `htmlspecialchars()` and takes the whole editor down with a TypeError, on any page
  carrying that section. The events `period` field had been written that way from the start and
  was waiting for someone to open a page that used it.

  A test now walks every section the page resource offers and holds each option to being a string,
  because the failure only shows up in the one place nobody looks first.

- **A slug no longer falls back to another language.** `loadPages()` read the page's slug as a
  plain attribute (`$page->only()`), and laravel-translatable answers that with
  `config('app.fallback_locale')` filled in when the active locale has no translation. Harmless
  while the fallback is a language the site does not serve — Laravel's default `en` on a Dutch-only
  site — and silently wrong the moment it is one of its own: a page with no English slug then
  answered on `/en/{its Dutch slug}` and appeared in the English menu, rendering Dutch.

  A slug is an address, not prose. `buildLocalePath()`, which builds the sitemap, has always asked
  without the fallback and left such a page out, so the two halves of the same site disagreed about
  which URLs exist — decided by one line in `.env`, per environment, in a file that is not in
  version control. The same shape as the `APP_LOCALE` leak leap fixed in 0.10.8.

- **A translatable section heading no longer breaks the navigation.** `loadPages()` collects the
  headings of sections flagged as a menu item and hands them to the menu as titles. Every heading
  in `ContentSections` is `translatable()`, so on a multilingual site that heading is a per-locale
  array — and this reads the raw `sections` cast rather than `HasSections`, so nothing resolved it.
  `Str::slug()` turned the array into the string `"array"`, giving every anchor the same `#array`,
  and the layout then rendered the title, where `htmlspecialchars()` refuses an array outright.

  The navigation lives in the layout, so that was a `TypeError` on every page of the site, caused
  by an editor ticking a switch the admin offers. Nothing in the shipped seed switches `menuitem`
  on, which is why a default install never met it. The heading is now resolved to the active
  locale, falling back to the first translation there is — the rule `HasSections` already uses —
  so a half-translated heading still reads.

- **`leap:template` copies `tests/Concerns/ResolvesContentPaths.php`.** `SeoTest` uses the trait
  and the installer's file list did not mention it, so a fresh install landed a test suite that
  fatally errored on the first file PHPUnit read: `Trait "Tests\Concerns\ResolvesContentPaths" not
  found`. Introduced with the trait itself and never released.

  `TemplateManifestTest` only ever checked that each listed file has a matching stub — never that
  each shipped stub is listed, which is the direction that hides a file rather than a typo. It now
  checks both, with the deliberate exceptions named: the tag filter and translations ship only when
  the project asked for them, and `routes/web.php` is patched in place rather than copied.

- **An overview page is named in each locale, not English everywhere.** The seeders mapped one
  English string over every locale, so a Dutch site got a page called "News" at `/news`. The title
  goes through the lang files per locale now and the slug is derived from it: with a translation
  present, a Dutch site gets Nieuws at `/nieuws`. A locale without one falls back to the English
  word rather than to nothing, so this is safe for a type nobody has translated yet.

  All three seeder archetypes carried the same shape and are fixed together. Every shipped language
  translates News, Events and Projects — without that, a German site would quietly serve News at
  `/news`, which is this bug one language over. The translation test could not see those names at
  all, since a seeder reaches `__()` through the `{{ Models }}` placeholder and scanning the stubs
  finds a placeholder, not a string; they are declared as source strings in their own right now.

- **A content type is not registered twice when the config imports its model.** `registerInConfig`
  matched only the fully qualified form, so a `config/leap.php` that imports its models and writes
  `'news' => News::class` looked unregistered and the key was appended again on every run. PHP
  resolves duplicate keys to the last one without complaining, so the file quietly grew a pair of
  lines each time the template was published. The key decides now, not how the class is spelled,
  and it is looked for inside the content array only — the doc comment above it carries an example
  of the same shape.

- **The sitemap route is registered.** `PageController` has had a `sitemap()` method all along, but
  `routes/web.php` never pointed at it: the catch-all swallowed `/sitemap.xml`, so the template
  shipped a sitemap nothing could reach — and publishing over a project that had added the route
  itself silently took it away again.

- **A card's body text is body colour, and only its heading takes the accent.** A card carries
  `.article` for its prose typography, and that rule colours every link in the accent. Here the
  link wraps the whole card, so the date and the intro were tinted along with the title. The card
  link inherits its colour now and the heading takes the accent explicitly rather than by accident.
  On a dark section the title stays white: an accent picked to read on the page background does not
  hold up over a photo or the placeholder gradient.

- **The heading above a card row is sized like any other section heading.** The reset drops every
  heading to body size and `.article` puts the sizes back — but on a card row that class sits on
  the cards, not on the header above them. The title of a news or events row therefore rendered
  bold and in the heading face at body size: close enough to look intentional, and wrong next to a
  default section.

- **A card's hover wash stays inside the card, and its focus ring is a normal focus ring.** The
  wash was an outline: drawn outside the box, so it reached past the card's edge and doubled as its
  padding. A horizontal row scrolls with `overflow-x`, which clips exactly that — and because the
  outline was as wide as the padding, the keyboard focus ring inherited that width and came out far
  too heavy.

  It is padding and a background now, so the wash stays inside the card and the global focus ring
  applies at its own weight, drawn just inside the edge so a scrolling row cannot cut it off. Both
  parts fade together: the outline was never in the transition, so it snapped into place around a
  background that was still arriving. Padding insets a card's content, so the row is pulled back out
  by the same amount and its gaps shrunk by it — the distance from content to content is what it
  was, and the heading above still lines up with the first card's title. The scrollbar under a
  horizontal row gets the same inset on its start side; the end side runs off screen anyway.

  The `tabindex` on a scrolling row is conditional now. A scroll region has to be reachable without
  a mouse, but linked cards are focusable themselves and tabbing already scrolls the row along, so
  the extra stop only earns its place when a card in the row has no detail page.

- **The bundled tests ask for a content path instead of hardcoding `/news`.** An overview page is
  named after the translated type, so it lives at `/nieuws` on a Dutch site and `/news` on an
  English one, and `SeoTest` wrote `/news` — which made it pass or fail on the language the project
  happens to be in. The helpers live in a trait rather than on `TestCase`: every Laravel app owns
  its own `TestCase`, and publishing one over it would take whatever the project had put there.

## [0.10.11] — 2026-07-16

### Added

- **The accordion is styled.** TinyMCE's accordion button ships in leap's default toolbar, so
  every editor can already reach for one — and what came out was the browser's own `<details>`:
  a native triangle, a summary at body size, no rule to separate one from the next. The template
  dressed everything else the editor can make and left this to the user agent.

  It is styled on the element, not on the `mce-accordion` class the plugin adds, so a `<details>`
  written by hand in the code view is indistinguishable from one clicked into place — the editor
  should not be able to tell where its accordion came from. The summary is set like the heading it
  is (heading font, `--fs-h4`, bold, matching `h1`–`h6`), the native marker is dropped in both its
  dialects, and the chevron is the one `.nav-submenu-caret` already uses rather than a second idea
  about what a chevron is. Rule and chevron take `--accent`; on a `.dark` section they turn white,
  for the same reason the link beside them already does — the accent is picked to sit on the page's
  own background, not on a photo darkened to 45% black.

  Consecutive accordions close ranks (no margin, no doubled rule) so a series reads as one list
  with a line between the rows instead of as scattered boxes. `public/css/tinymce.css` carries the
  same rules, so the editor and the page agree.

## [0.10.10] — 2026-07-16

### Changed

- **Requires `nickdekruijk/leap: ^0.10.10`** — the layout, the JSON-LD and the search excerpt
  all read `HasDocumentMeta::metaDescription()`, which lands in that release.

### Added

- **A seeded content item now carries a section.** The factories filled in a title and an intro
  and left `sections` null, so every seeded news item and event rendered a detail page that was
  nothing but its own header — the one page whose whole point is the sections. Each item gets a
  "text with image" section (image right, placeholder prose) to look at and to edit.
- **An item's intro is searchable.** It is marked `->searchable()` in the admin Resource, but the
  site search only ever read title, description and sections — leaving an item whose words live
  in its intro findable in the admin and nowhere else. The intro is a listed item's card text and
  often its only prose. Pages have no intro column, and the same query serves both, so the clause
  is gated on the schema.

### Fixed

- **The meta description no longer disagrees with the structured data.** `description` and `intro`
  are both optional: the layout read only `description` and the JSON-LD read only `intro`, so an
  item with just an intro shipped no meta/OG description at all, and an item with both described
  itself two different ways. Both now read `HasDocumentMeta::metaDescription()` — the description,
  else the intro. The search excerpt reads it too, instead of its own copy of the same idea.
- **An item's first section no longer emits a second `<h1>`.** The first section carries the page's
  `h1`, which is right for a page and wrong for an item, whose header already has one. `item.blade.php`
  now says so and the section steps down to `h2`. Only visible now that items seed a section.

## [0.10.9] — 2026-07-16

### Changed

- **The page tree is one question, not six.** `PageController`, the `Page` model, its
  migration, the `/admin` module, the `ContentSections` concern and the `Search` component
  were asked for one at a time, as if you could take some and leave the rest. You cannot: the
  controller routes what the model holds, the model needs its table, the module is built from
  the concern, and `layouts/app.blade.php` renders `<livewire:search />` whether or not the
  component is there — so answering no to the search component fataled every page. They are
  now installed as a set, under one question.

  Only while none of them are there. A file you already have is a different question: your
  copy is at stake, and you may have edited one and not the others, so a re-run asks about
  those one by one — the same thing `copyDir` already did for a changed view.

  What is genuinely optional stays its own question: the seeder (sample content), the
  TinyMCE stylesheet, and `HasTags` (which `--no-tags` already gates).

- **The starter tests are one question too**, and now include `SearchTest` and `SeoTest`.

- **The tag filter is one question, not six.** "Add the shared tag filter to content types?"
  was already the decision; the trait, the `Tag` model, its admin module, the factory and the
  two migrations it is made of were then asked for one by one. Worse, `HasTags` was asked in
  the main run — *before* the tag question — so `--no-tags` left a trait behind referring to
  an `App\Models\Tag` that was never created. The set now follows the decision that was
  already taken, silently. A file you edited yourself is still asked about on a re-run.

- **The "Plural of X?" question is gone**, from `leap:template` and `leap:content` both.

  It rested on a misunderstanding — that the plural becomes the overview URL. It does not.
  URLs come from the slug of the page whose section lists the type, per locale, which is the
  only way a Dutch site can be `/berichten` and its English twin `/news`. The plural is code:
  the table, the `leap.content` key, the section name. Nobody visiting the site ever sees it.

  Which leaves it a question with one right answer. Content types are named in English —
  they are classes — and `Str::plural` is English, so it is right by construction. `News`,
  `Event`, `Project`, `Story` all guess correctly; only a Dutch class name would not, and a
  Dutch class name buys nothing (see leap 0.10.9's docs). `--plural` and `Name:archetype`
  stay for the exceptions.

- **"Run database migrations now?" defaults to yes.** It was no, and nothing on record says
  why — the commit that added it only says it offers to run migrate. The installer has just
  written a migration whose only purpose is to run, and without it there is no `pages` table,
  so no site and no `/admin`: another no that breaks what was just installed. `--fresh`
  already answered yes here, so the unattended path and the interactive default disagreed
  about the right answer.

  The one real argument for no — `migrate` runs every pending migration, not just the
  template's — is now in the hint, where it can inform the answer instead of deciding it.
  Seeding still defaults to no: sample content is genuinely optional.

- **The questions are asked in the order the install happens.** Every `routes/web.php` edit
  is now together — the welcome route out, the sitemap and the catch-all in — instead of the
  route questions sitting after a `composer require`. And `composer require` is the last
  question of the run: it is the only step that leaves your machine, and it has nothing to
  say about your project.

  It cannot be the last *step*, though: `nickdekruijk/settings` ships a migration, so
  installing it after `php artisan migrate` leaves the settings table missing and the
  homepage at a 500 (fixed in 0.10.4 — this keeps it fixed). It runs immediately before the
  migrations, which is as late as it can go.

- **`/` is one question.** "Delete Laravel's welcome page?" and "Add PageController route?"
  were two, and only one of the four answers left a working site: drop the welcome route
  without the catch-all and `/` is a 404; add the catch-all without dropping it and the
  welcome page shadows the homepage. The catch-all's own hint said "without it the site has
  no pages at all", which is not a choice. Now: "Serve / from the page tree?", defaulting to
  yes, doing both. The sitemap stays its own question and is registered first, since the
  catch-all takes everything left.

- **Laravel's welcome page is one question, asked next to the other deletions.** The view and
  the route were two prompts, eighteen lines and a `composer require` apart, with opposite
  defaults — the view yes, the route no. Take both and
  `Route::get('/', fn () => view('welcome'))` was left pointing at a view that was gone, so
  `/` threw *View [welcome] not found* on a site the installer had just built. Keep both and
  the welcome route shadows the homepage, because `/` is the page whose slug is `/`, not a
  static view.

  Neither half survives installing the template, so it is one question defaulting to yes —
  which is what the route prompt's own hint had been arguing while the prompt defaulted to no.

- **The templates are written in English; every other language is a translation.** The views
  used to say `__('Filter op label')` with a `lang/en.json` mapping Dutch keys to English —
  Dutch was the source language, baked into the Blade, so English was the only translation
  that could ever exist. The picker offered German, French, Spanish, Italian, Portuguese and
  Polish and shipped nothing for any of them: a German site rendered German content with a
  Dutch interface.

  The source strings are now English, and `lang/nl.json`, `de`, `fr`, `es`, `it`, `pt` and
  `pl` each translate all 29 of them. English ships no file at all — Laravel falls back to
  the key, which is the string.

  *The six non-Dutch translations are mine, not a native speaker's. They are worth a read.*

- **The translations question comes after the language question, and names the language.**
  "Copy English translations?" was asked before the picker had run, about a language you may
  not have chosen. It now asks once the languages are known, once per chosen language —
  "Copy Nederlands translations?" — and skips English. An unknown code (an extra locale you
  typed) says so instead of silently shipping nothing.

- **The language picker pre-selects `APP_LOCALE`** instead of hardcoding Dutch, so it agrees
  with the project you are standing in. It only seeds the suggestion: `leap.locales` decides
  which locale is unprefixed (see leap 0.10.8), and the installer writes `APP_LOCALE` back to
  match what you picked.

- **The content-type question dropped its parenthetical into the hint.** The label is now
  just "Which content types?", with the archetypes, the `Name:archetype:plural` form and the
  empty-for-none option explained underneath instead of crammed into the question.

### Added

- **The installer patches the User model** instead of printing four lines for you to add by
  hand. It already patched `routes/web.php`, `DatabaseSeeder` and `config/leap.php`, so the
  homework was out of step — and without `HasRoles`, `TwoFactorAuthenticatable` and the
  passkey pair, `/admin` has no roles, no 2FA and nobody can log in with a passkey.

  It asks first (and `--fresh` answers yes, like everything else). `User.php` is the most
  edited file in an app, so it follows `registerPageSeeder`: build the patch, only ask when
  it applies, and fall back to telling you what to add when the file is not a shape it
  recognises. An existing `implements` clause is kept.

  Everything is inserted in sorted position rather than appended, because pint's laravel
  preset orders both imports and trait names — a file the installer wrote has to survive the
  project's own `pint --test`. There is a test that runs pint over the result.

- **`--no-install`.** Skips the `composer require` for the packages the template needs and
  prints the command instead. `--fresh` means yes to everything, and that included reaching
  out to Packagist — right for an install, wrong for anything that has to be repeatable
  offline.

- **A test that every stub is valid PHP, in both of its forms.** The stubs are the product
  and nothing parsed them: they are copied as text, so a syntax error shipped green and
  surfaced in someone else's project. A duplicate import introduced while editing one got
  past a full suite run — this is the check that caught it.

  A `{{#tags}}` block renders two ways (the inner text kept, or the whole block dropped), so
  both are checked: a stub could be fine with tags and broken with `--no-tags`, and only one
  of those was ever rendered. Placeholders are filled in first, since that is the only form
  a project ever sees.

- **A test for `--fresh`.** It had none, so every change to the interactive flow was a guess
  about the unattended one. It now runs a full `--fresh --no-install` install and expects no
  prompts at all: a single question reaching the console fails it, which is what `--fresh`
  means. Verified by letting one prompt escape.

- **Every `leap:template` prompt now explains itself.** Each question carries a one-line hint
  under it, saying what the thing is for or what saying no costs — "Copy PageController?" is
  only obvious to someone who already knows the template. Uses Laravel Prompts' `hint:`, the
  way the language picker already did.

  Overwrite prompts get a different line: when the file already exists, what is at stake is
  your copy, not what the file does, so it says that instead.

  The hint is a required argument on `auto()`, `confirmStep()` and `copyOrReplace()`, so a
  prompt added without one does not compile past review — a question nobody can answer is
  the bug, not the missing string.

- **A test that every shipped language translates every source string, and translates nothing
  that no longer exists.** Nothing tied the two together: `en.json` covered 9 of 29 strings,
  leaving the search box, the video section and the slider in the source language on an
  English site, and nobody noticed. Verified by removing a translation on purpose.

### Fixed

- **The seeder is not registered when it was not copied.** `registerPageSeeder` only checked
  that `DatabaseSeeder.php` existed, never `PageSeeder.php`. Answer no to "Copy PageSeeder?"
  and yes to "Register PageSeeder in DatabaseSeeder?" — which defaulted to yes — and
  `DatabaseSeeder` called a class that was not there, so `php artisan db:seed` fatally failed
  on the whole project rather than skipping the sample pages.

- **The sample content is not offered when there is nothing to seed into.** Migrations and
  seeding were independent questions, so no to the first and yes to the second ran `db:seed`
  against a `pages` table that had never been created. It is only asked when the migrations
  ran, or when the table is already there — someone may well have migrated by hand. Declined,
  it prints the `db:seed` command to run later.

- **`PageSeeder` seeds the languages the site has, and only those.** Two bugs that met in
  the middle.

  The tags were created with a plain string (`'name' => 'Algemeen'`) on a translatable
  field, so Spatie stored it under whichever locale happened to be active while seeding and
  the filter chips above every other overview read Dutch. `TagFactory` had it too.

  Everything else was hardcoded to `nl` and `en` regardless of what you picked, so a German
  site got pages carrying Dutch and English titles and no German at all — rows of text that
  render nowhere, cannot be reached from the admin's language switcher, and stay forever.

  The seeds now carry every language `leap:template` can install, and `PageSeeder::forSite()`
  strips each translation set to the site's own locales before writing, falling back to
  English for a language the seeds have no text for.

  The content-type factories had the same plain-string bug on `title` and `intro`, which are
  translatable — so seeded items existed in one language and every other language of the
  admin showed them blank, while the overview page beside them was filled in. They now repeat
  the placeholder text across the site's locales, which is what `$translate()` in the same
  seeder already did. The text stays identical on purpose: it is nonsense prose, and faking a
  different sentence per language would read as a translation that says something else.

- **A re-run no longer resets `APP_LOCALE` on a hand-configured site.** The installer wrote
  it unconditionally, including on the branch where it had just decided to leave
  `leap.locales` untouched — so `leap:template` on a site deliberately running an English
  admin over a Dutch site quietly reset it to the first locale. The two settings mean
  different things (`leap.locales` decides the site's URLs, `APP_LOCALE` the admin, console,
  queues and mail — see leap 0.10.8), so once the languages were configured by hand, both are
  left alone and the warning says so.

- **`SearchTest` and `SeoTest` are actually installed.** Both shipped as stubs from the
  start and were never copied, nor listed in the manifest `--diff` reads — while testing
  features the template does ship: the live search and the SEO tags.

- **`--diff` no longer reports six phantom new files.** Translations are per site, so a lang
  file the project does not have was never meant to be there; only the ones it has are
  compared against the stubs.

## [0.10.8] — 2026-07-16

### Changed

- **The models use the package's traits directly; three stubs are gone.**
  `App\Traits\HasSections`, `App\Traits\HasSlug` and `App\Support\Video` are no longer
  copied into a project. `HasSections`' 70 lines of behaviour moved into
  `NickDeKruijk\Leap\Traits\HasSections` (leap 0.10.7, now the minimum requirement), joining
  `HasSlug` and `Classes\Video`, which were already there — and the models and the video
  section now reference all three straight from the package.

  `HasSections` never belonged in a project. It reads what Leap's own sections editor writes
  — the JSON shape, the `Mediable` rows, `_sort`/`_name`, `leap.locales` — so it has to move
  whenever the editor does, and as a copied stub it could not: the monolingual crash fixed in
  0.10.4 reached no existing site for that reason.

  The other two were already package behaviour behind a one-line wrapper whose only purpose
  was a central override point. That was speculative — no project has ever used it — and it
  cost a stub to copy, a prompt to answer, a file that could drift, and a second file to open
  before reaching the code. A project that wants a central override can still add the trait
  itself; a project that wants to override one model can define the method on that model.

  `App\Traits\HasTags` stays a stub: it hangs off `App\Models\Tag`, which is itself a stub
  and optional (`--no-tags`).

  **Upgrading:** nothing breaks. Your `App\Traits\*` and `App\Support\Video` keep working as
  long as your models reference them, and `leap:template` will not remove them. To pick this
  up, accept the overwrite of `app/Models/Page.php` (and re-run `leap:content` for generated
  types), then delete the orphaned files. Check `leap:template --diff` first if you edited
  any of them.

### Added

- **A test that a generated model's imports are in pint's order.** Pint formats the `.php`
  stubs in this repo but cannot see `Model.stub`, so nothing caught an unsorted import block
  — which would leave every scaffolded project failing a style check on a file it never
  wrote. Verified by breaking a stub on purpose.
- **A test that the package classes a generated model imports actually exist.** The stubs
  name them as plain text, so nothing tied them to the leap version `composer.json` requires:
  a renamed trait, or one that only ever existed on a branch, would produce a model that
  reads perfectly and fatals on use. The suite could not see it — it never loaded what it
  generated, and was green against a leap without `HasSections` in it. Also verified by
  breaking a stub on purpose.

## [0.10.7] — 2026-07-16

### Changed

- **The installer no longer asks to create directories.** Seven `Create <dir> directory?`
  prompts are gone; `copyOrReplace` creates the destination itself, silently, and only when
  the copy is actually going ahead — the same thing `copyDir` already did. They were two
  questions for one decision, and the no branch was a trap: `copy()` fails when the parent
  is missing, and the return value went unchecked, so the install answered "no" to the
  directory and then still reported `Copied public/css/tinymce.css` for a file that was
  never written. A failing copy or mkdir now says so.

## [0.10.6] — 2026-07-16

### Changed

- **The template no longer installs a `config/minify.php`.** It only existed to override two
  broken defaults in `nickdekruijk/minify` — relative import paths that resolve only when the
  working directory is `public/`, and `testing` in `skip_environment`, which left the suite
  reading whatever build an earlier browser request had left behind. Both are fixed at the
  source in minify 4.0, so every project gets them through `composer update` instead of a
  frozen copy per site. `leap:template` now requires `nickdekruijk/minify:^4.0`.

  Existing installs can delete their `config/minify.php` after upgrading to minify 4.0; a
  published config still wins, so keeping it is harmless but leaves you maintaining it.

## [0.10.5] — 2026-07-15

### Changed

- **Admin modules order like the frontend menu.** Each generated content type's Leap
  resource derives its nav priority from its `leap.content` registry position, so the
  `/admin` sidebar lists Page first, then the content types in `--models` order, then Tags
  (moved to priority 40, just before the file manager at 50, leaving room to slot other
  modules in between).

## [0.10.4] — 2026-07-15

### Fixed

- **Monolingual sites no longer crash on section fields.** The seeders always ship every
  locale for translatable section fields; `HasSections` only collapsed them to the current
  locale when `leap.locales` was set, so a monolingual install echoed an array and threw
  `htmlspecialchars(): ... array given`. It now resolves them in monolingual mode too.
- **`leap:template --fresh` actually seeds the content types.** Migrations, `vendor:publish`
  and the seed now run as fresh subprocesses, so packages `composer require`d during the
  same run (the settings migration/config) and the `leap.content` registry that
  `leap:content` just wrote are visible — previously the settings table stayed unmigrated
  (a 500 on the homepage) and every content type was skipped at seed time.
- **Content is seeded under the chosen locale.** The seed subprocess no longer inherits the
  installer's stale `APP_LOCALE`, so overview pages and items are stored under the locale
  picked in `--locales`, not Laravel's default.
- **`leap:content` registers into the real registry, in order.** Its patch matched the
  `'content' => [`	in the doc-comment example instead of the array, leaving the registry
  empty; it now anchors to the real array and **appends** (so `--models=News,Event` lists
  news before events).
- **Re-running no longer stacks duplicate migrations.** `leap:content` reuses an existing
  `*_create_<table>_table.php` instead of writing a new timestamped one, which had made a
  second `leap:template --fresh` fail to migrate with "table already exists".

### Changed

- **Menu/section/teaser order follows the command.** `leap:template --fresh` reorders
  `leap.content` to the `--models` order (other registered types kept after), each content
  type's overview page takes a `sort` from its registry position, and those sorts are
  realigned on every re-seed — so a re-run with a different `--models` order moves the menu.
- **"About us" and "Contact" sit last in the menu**, after the content-type overviews.

## [0.10.3] — 2026-07-15

### Added

- **Composer suggests `--dev` at install time.** Added the `dev` keyword, so
  `composer require nickdekruijk/leap-template` without `--dev` prints "recommended to be
  placed in require-dev" and offers to re-run with `--dev` — the same nudge debugbar and
  other dev tools give (Composer matches the `dev`/`testing`/`static analysis` keywords).

### Removed

- **The runtime "install with `--dev`" console warning** (`warnIfNotDev`, added in 0.10.1,
  reworked in 0.10.2). Composer's own keyword prompt above covers it, and a package
  inspecting its own install topology at runtime was needless. Drops the composer.lock
  read with it.

## [0.10.2] — 2026-07-15

### Fixed

- **The non-dev install warning no longer needs Composer 2.2+.** It called
  `Composer\InstalledVersions::isDevRequirement()`, which throws "Call to undefined
  method" on older Composer. It now reads `composer.lock` (packages vs packages-dev)
  directly, so it works on every Composer version. The `composer-runtime-api` requirement
  is dropped (no longer used).

## [0.10.1] — 2026-07-15

### Added

- **Console warning when installed without `--dev`.** This is dev-only tooling, so it
  should not ship to production; detected via
  `Composer\InstalledVersions::isDevRequirement()` (adds a `composer-runtime-api: ^2.0`
  requirement), shown on the console only and never while developing this package itself.

### Changed

- Dropped the local path repository and `minimum-stability: dev` from `composer.json`
  now that `nickdekruijk/leap` 0.10.0 is on Packagist — leap resolves as a normal stable
  dependency.

## [0.10.0] — 2026-07-15

### Added

- Initial release. The frontend website template scaffolding — `leap:template` and
  `leap:content` plus their stubs — extracted from `nickdekruijk/leap` into this
  dev-only package, so it has no production footprint (`composer install --no-dev`).
- Requires `nickdekruijk/leap: ^0.10` (which must be a normal, non-dev requirement of
  the host app — it is the runtime admin panel).
- Both commands refuse to run on production without `--force`.

See the [leap docs](https://github.com/nickdekruijk/leap/blob/master/docs/content-types.md)
for the template and content-type documentation.
