# AWG to Amps — OpenSpec

Specification tree for the ampacity calculator served at
<https://66ton99.org.ua/awg-to-amps> and <https://66ton99.org.ua/uk/awg-to-amps>.

- **Status:** deployed. Everything here describes behaviour that is live.
- **Source:** `src/template.html`, `src/build.php`, `src/lib.php`, `src/make_og.php`
- **Tests:** `src/test.js` (jsdom, run against the rendered pages)

## Layout

```
specs/awg-to-amps/
└── specs/<capability>/spec.md    the built truth, one file per capability
    ├── mode-toggle/              DC / AC 1-phase / AC 3-phase
    ├── conductor-material/       metal selector, %IACS
    ├── insulation-rating/        temperature rating selector
    ├── ampacity-interpolation/   current between tabulated gauges
    ├── shareable-links/          query-string state
    └── page-and-seo/             rendering, metadata, structured data
```

`specs/<capability>/spec.md` is deployed truth. Changes to it go through
`changes/<id>/` deltas first, in the same layout used by
`homepage-infra/specs/vehicles/`.
