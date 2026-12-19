# Page rendering, metadata and data provenance

## Purpose

How the two AWG pages are produced and what a crawler finds on them.

## Requirements

### Requirement: One page per language, one URL each

The page SHALL exist in English and Ukrainian, generated from a single template
pair so the two languages cannot drift apart.

| source | file | URL |
|---|---|---|
| `src/template.html` + `src/build.php` | `site/_pages/awg-to-amps.html` | <https://66ton99.org.ua/awg-to-amps> |
| `src/template.html` + `src/build.php` | `site/_pages/uk-awg-to-amps.html` | <https://66ton99.org.ua/uk/awg-to-amps> |

`build.php` also emits `robots.txt` and `sitemap.xml`. Content SHALL be edited
in `src/build.php`, never in `site/_pages/*.html`, which is build output.

#### Scenario: Editing content
- **WHEN** page copy or data is changed
- **THEN** the change is made in `src/build.php` and both languages are
  regenerated

### Requirement: Open Graph cards

`src/make_og.php` SHALL render `site/og-awg-to-amps.png` and
`site/og-awg-to-amps-uk.png` at 1200×630. It is not run in CI: it needs GD,
FreeType and the macOS system fonts, and its output only changes when the cards
are redesigned.

### Requirement: The table is static HTML

All 17 ampacity rows SHALL be rendered into static HTML at build time, not by
JavaScript, so crawlers see them without executing scripts.

### Requirement: Language metadata

`en` / `uk` / `x-default` hreflang triples SHALL be declared on the page and in
`sitemap.xml`, and each language SHALL confirm its partner reciprocally.
Canonical URLs SHALL be the extensionless HTTPS ones.

#### Scenario: Crawler on the Ukrainian page
- **WHEN** a crawler fetches `/uk/awg-to-amps`
- **THEN** it finds a canonical for that URL and alternates pointing at the
  English page and at `x-default`

### Requirement: Structured data

The page SHALL emit JSON-LD for `Organization`, `WebSite`, `WebPage`,
`ImageObject`, `BreadcrumbList`, `WebApplication`, `Dataset` and `FAQPage`.

### Requirement: Tested against the rendered pages

`src/test.js` SHALL check the calculator through jsdom against the pages as
built, including the DC / AC 1-phase / AC 3-phase behaviour, and CI SHALL fail
if the committed `site/` differs from what the generators produce.

### Requirement: Data provenance is stated

The ampacity data SHALL be correctable against a datasheet or standard. The
AWG 24–30 rows are the least certain: they are indicative for fine-stranded
silicone wire rather than taken from one authoritative table.
