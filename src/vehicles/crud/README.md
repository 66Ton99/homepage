# CRUD skeletons

`make:crud` renders these instead of the ones inside MakerBundle.

There is no configuration option for that. `Generator::addOperation()` takes the
template name it is given, and only falls back to the bundle's own copy when no
file exists at that path *relative to the working directory*:

```php
$templatePath = $templateName;                       // ← this project's copy wins
if (!file_exists($templatePath)) {
    $templatePath = sprintf('%s/templates/%s', dirname(__DIR__), $templateName);
```

`MakeCrud` asks for `crud/controller/Controller.tpl.php` and
`crud/templates/*.tpl.php`, so a directory called `crud/` beside `bin/` is
enough. It is an accident of the implementation rather than a documented
contract — if a MakerBundle upgrade ever resolves templates differently, the
generated output reverts to the bundle's and looks wrong immediately, which is
the failure mode worth having.

## What these change, and what they do not

Two things were already right without touching anything, and they are the two
that matter most:

- **The design shell.** The stock skeletons emit `{% extends 'base.html.twig' %}`,
  so generated pages already get the top bar, breadcrumb, language switch and
  footer.
- **Client-side validation.** The stock `_form` renders through `form_start` and
  `form_widget`, so it picks up `templates/form/fields.html.twig` — and because
  `base.html.twig` emits `js_validator_config()` and `init_js_validation()`
  globally, every generated form is validated by
  `svaroh/jsformvalidator-bundle` from the same metadata the server enforces.
  No skeleton had to ask for that.

What these skeletons change is the page scaffolding the stock ones emit —
`<table class="table">` and a bare `<h1>` — for this site's panels, monospace
kickers and hairline borders. Plus `#[IsGranted]` on the controller, because an
admin CRUD that has to be *remembered* to be locked is one that eventually is
not.
