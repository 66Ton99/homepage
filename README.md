# 66ton99.org.ua

[![CI](https://github.com/66Ton99/homepage/actions/workflows/ci.yml/badge.svg)](https://github.com/66Ton99/homepage/actions/workflows/ci.yml)

Static site served by nginx on the OCI edge VM.

## Layout

```
site/                       mirrors /var/www/66ton99.org.ua exactly
  _pages/                   page HTML, not publicly reachable (nginx `internal`)
    index.html                -> https://66ton99.org.ua/
    uk-index.html             -> https://66ton99.org.ua/uk
    awg-to-amps.html          -> https://66ton99.org.ua/awg-to-amps
    uk-awg-to-amps.html       -> https://66ton99.org.ua/uk/awg-to-amps
    trip-calc.html            -> https://66ton99.org.ua/trip-calc
    uk-trip-calc.html         -> https://66ton99.org.ua/uk/trip-calc
  robots.txt  sitemap.xml
  favicon.svg  apple-touch-icon.png  site.webmanifest
  og-home.png  og-home-uk.png
  og-awg-to-amps.png  og-awg-to-amps-uk.png
  og-trip-calc.png  og-trip-calc-uk.png
src/                        generator for the pages
specs/awg-to-amps/          OpenSpec tree for the AWG page
deploy.sh                   rsync to the server
```

Pages live under `_pages/` so that each one has exactly one public URL. nginx maps
the extensionless URL onto the file with `try_files` and marks `/_pages/` as
`internal`, so there is no `.html` duplicate for search engines to index.

**If you maintain that config: do not add an `index` directive to the vhost.** `index` issues an internal
redirect to `/index.html` which re-enters location matching; combined with a
`= /index.html` redirect back to `/` it loops forever and takes the homepage
down. `try_files` resolves a file in place without re-entering, which is why
every page — the homepage included — is wired up with `try_files` instead.

## Generating the pages

Every page exists in English and Ukrainian, generated from one template per page
type so the two languages cannot drift apart.

- `src/template.html` / `src/build.php` — the AWG page: content, translations,
  JSON-LD, the data table, `robots.txt` and `sitemap.xml`
- `src/template-trip-calc.html` / `src/build_trip_calc.php` — the trip fuel cost
  calculator page: content, translations, JSON-LD and vehicle profile comparison table
- `src/template-home.html` / `src/build_home.php` — the homepage
- `src/system-map.svg` — homepage artwork, inlined as a data URI at build time
  with its labels translated per language
- `src/lib.php` — the shared template renderer and JSON encoder
- `src/make_og.php` — the 1200×630 Open Graph cards
- `src/test.js` — jsdom checks of the calculators against the rendered pages,
  including the DC / AC 1-phase / AC 3-phase behaviour and trip cost scenarios
- `src/make_home_template.php` — one-shot, only rerun if the homepage is redesigned

The generators need **PHP 8.5** with `mbstring`; `make_og.php` additionally
needs `gd` built with FreeType. There are no Composer dependencies.

`flake.nix` pins that exact toolchain, so the shortest path to a working
checkout is:

```bash
nix develop
```

That puts PHP 8.5 and Node 24 on `PATH`. Without Nix, install PHP 8.5 yourself
and check `php -m` lists `gd` and `mbstring`.

```bash
cd src
php build.php           # AWG pages + robots.txt + sitemap.xml
php build_trip_calc.php # trip fuel cost calculator pages
php build_home.php      # homepages
php make_og.php         # ../site/og-*.png (pass filenames to build only specific cards)
npm install && npm test # jsdom checks against the pages just built
```

Edit content in `src/build.php` / `src/build_trip_calc.php`, never in `site/_pages/*.html` — those are build
output and get overwritten.

## Deploy

```bash
./deploy.sh
```

`site/` mirrors the web root exactly, so this is a plain `rsync --delete`:
whatever is committed here is what gets served.

The nginx/NixOS configuration is **not** in this repo — it names internal
addresses, so it lives in a separate private one. The notes below describe how
it is wired, which is what you need to understand the URLs.

## Contributing

Corrections to the ampacity data are welcome, especially with a datasheet or
standard to back them. The AWG 24–30 rows are the least certain: they are
indicative for fine-stranded silicone wire rather than taken from one
authoritative table.

Edit `src/build.php`, never `site/_pages/*.html` — those are build output. Run
`php build.php && npm test` before opening a pull request.

`CLAUDE.md` holds the instructions for coding agents. Most of it is imported
from the private infra repo, so a clone without that checkout beside it keeps
only the repo-specific half — which is the part that matters here.

`.github/workflows/ci.yml` runs on every commit on every branch and on every
pull request, through the same `nix develop` shell described above, so CI and a
local checkout are on the same PHP. It rebuilds the pages, fails if the
committed `site/` differs from what the generators produce — the deploy is a
plain rsync of `site/`, so a stale build here is a stale site — and then runs
the jsdom suite against the pages it just built. `make_og.php` is not in CI: it needs GD, FreeType and the macOS
system fonts, and its output only changes when the cards are redesigned.

## The AWG to Amps page

Everything about <https://66ton99.org.ua/awg-to-amps> and its Ukrainian twin —
the DC / AC toggle, conductor material, insulation rating, ampacity between the
gauges, shareable links, and the page's metadata — is specified in OpenSpec form
under [`specs/awg-to-amps/`](specs/awg-to-amps/README.md):

- [mode-toggle](specs/awg-to-amps/specs/mode-toggle/spec.md) — DC / AC 1-phase / AC 3-phase
- [conductor-material](specs/awg-to-amps/specs/conductor-material/spec.md) — metal selector, % IACS
- [insulation-rating](specs/awg-to-amps/specs/insulation-rating/spec.md) — temperature rating
- [ampacity-interpolation](specs/awg-to-amps/specs/ampacity-interpolation/spec.md) — current between tabulated gauges
- [shareable-links](specs/awg-to-amps/specs/shareable-links/spec.md) — query-string state
- [page-and-seo](specs/awg-to-amps/specs/page-and-seo/spec.md) — rendering, metadata, structured data
