# Changelog

All notable changes to this project will be documented in this file.

## [1.0.6] - 2026-12-19

### Fixed
- Fixed `SnapshotDiff` to compare array values with `VehicleSnapshot::equal()` so MySQL JSON key reordering does not report unchanged spec values as changed.
- Wrapped `SchemaTool::dropSchema()` / `createSchema()` in `SET FOREIGN_KEY_CHECKS = 0` / `1` on MySQL in `DatabaseTestCase`.
- Moved front-end asset build steps before `PHP tests` in `.github/workflows/ci.yml` so `public/build/entrypoints.json` is present for controller tests.

## [1.0.5] - 2026-12-19

### Fixed
- Added Doctrine migration `Version20261219150000` to rename `attribute_proposal` foreign-key indexes (`IDX_proposal_*` → `IDX_23670E82*`) so database schema matches ORM metadata.
- Updated GitHub Actions `Vehicles wiki` job to warm up `dev` cache for `phpstan` and create `vehicles_test` database before running migrations.

## [1.0.4] - 2026-12-19

### Added
- Added trip fuel cost calculator (`/trip-calc` and `/uk/trip-calc`) and integrated it with Vehicles Wiki navigation and sitemaps.

### Changed
- Removed internal VCN relay IP address from public comments in `.env` and `deploy-vehicles.sh`.

### Fixed
- Fixed CI checks: removed `version` from `src/vehicles/composer.json` for `composer validate --strict` and added `@extends AbstractType<Make>` PHPDoc in `MakeType.php` for `phpstan`.

## [1.0.3] - 2026-11-02

### Changed
- Replaced legacy password manager nomenclature with Passly across deployment scripts, infrastructure configurations, and E2E testing environments.

## [1.0.2] - 2026-10-27

### Changed
- Enhanced YouTube video playback and navigation with bilingual audio track and language preferences:
  - Injected interface language (`&hl=uk` / `&hl=en`) and subtitle/dub preference (`&cc_lang_pref=uk` / `&cc_lang_pref=en`) into all YouTube timestamp links and the embedded player `iframe`.
  - Added dedicated UI guidance banner ("💡 Звукова доріжка та дубляж" / "💡 Audio Track Switcher") explaining how to switch between original English commentary and the Ukrainian dub track in the native YouTube player (`⚙️ Settings` → `Audio track`).
  - Synchronized language switching between the standalone `enduro-tier-list.html` and the Symfony Vehicles module (`irc_top.html.twig`).

## [1.0.1] - 2026-10-26

### Added
- Added `enduro-tier-list.html`: Interactive, fully bilingual (Ukrainian / English) motorcycle tier list based on Rich Larsen's (IRC Tire Guy) comprehensive hard enduro breakdown from YouTube (`https://www.youtube.com/watch?v=yzFRHV1r8vc`).
  - Covers 40+ enduro, motocross, dual-sport, and electric dirt bikes across S, A, B, C, and D tiers.
  - Interactive filters by tier (S-D), engine type (2T, 4T, Electric), and real-time text search.
  - Key technical evaluation metrics (DDS diaphragm vs 6-spring clutch durability, low-end lugability, boiling/overheating resistance, chassis compliance).
  - Pinned comment additions (Beta Xtrainer 300, KDX 220, KTM 200, TM Racing 300).
  - Direct timestamp jumps and embedded YouTube player.
