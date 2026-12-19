# Shareable links

## Purpose

Mode and every calculator input are reflected in the query string, so a
configuration can be sent to someone else. There is a copy-link button next to
Calculate.

```
/awg-to-amps?mode=ac3&awg=4&u=400&a=50&f=400&mat=al&ins=thhn
```

## Requirements

### Requirement: Only non-defaults are written

The query string SHALL carry only values that differ from the defaults, and
Reset SHALL return the URL to a clean one.

`mode` disappears on DC; frequency and power factor are omitted outside the AC
modes.

#### Scenario: Page in its default state
- **WHEN** the page is in its default state, or has just been Reset
- **THEN** the URL carries no query string

### Requirement: Canonical ignores the query string

The canonical link SHALL be static and ignore the query string, so parameter
variants consolidate onto the clean URL rather than being indexed separately.
There is a test asserting this for both languages.

State SHALL be carried in the query string rather than the hash, because the
hash already carries the in-page anchors (`#chart`, `#faq`, …).

### Requirement: Debounced replaceState

URL updates SHALL use `replaceState`, debounced 350 ms.

Browsers rate-limit history writes — Safari throws above 100 in 30 seconds — and
typing in a field would otherwise trip it. No history entries are created, so
Back still leaves the page.

#### Scenario: Typing in a field
- **WHEN** the reader types continuously into an input
- **THEN** at most one URL write happens per 350 ms and Back still leaves the
  page

### Requirement: The load pass never writes

URL writing SHALL be armed only after the initial render, so restored state
stays out of the address bar. An explicit URL parameter SHALL always outrank
`localStorage`.

`localStorage` still holds the mode as a fallback for visitors arriving without
parameters.

#### Scenario: Remembered mode, clean URL
- **WHEN** a reader arrives at a clean `/uk/awg-to-amps` with `ac3` remembered
- **THEN** the page shows three-phase and the URL stays clean

### Requirement: Arriving parameters are made visible

Arriving with optional parameters SHALL open the optional section, so the values
in the link are visible rather than hidden behind a collapsed `<details>`.

### Requirement: A gauge travels as a gauge

A gauge picked from the table SHALL be written as `?awg=20`, not `?n=103`.

The strand count is only how that gauge is expressed in the calculator's own
units, and `103` means nothing to the person opening the link. It is derived at
write time — whenever the construction matches a row's representative 0.08 mm
build, the link says `awg`; type your own strand count and it goes back to `n`.

#### Scenario: Both parameters present
- **WHEN** a link carries both `n` and `awg`
- **THEN** the explicit `n` wins
