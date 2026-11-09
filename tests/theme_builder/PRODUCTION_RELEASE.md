# Theme builder production release

Scope: `/admin/appearance/themes/Perfect/builder`, its APIs, preview renderer, saved layouts and public assets.

## Release evidence

Use `BUILDER_PRODUCTION_READINESS_REPORT.md` for the latest verified source and results. Historical passing runs do not validate later changes. A release must have passing JS/lint, PHP, database and authenticated browser suites, current public assets, and completed owner/device acceptance.

## Prepare the release

1. Back up the deployed application and database, including layouts, version history, theme settings and uploaded images.
2. Build the assets with `npm run build:builder`. Deploy the canonical assets and their `public/assets` copies from the same build with the changed PHP files and theme templates.
3. Apply missing builder migrations through the site's normal migration workflow. Check `themeBuilderSchemaStatus()` in `core/lib/theme_builder_schema.php` for required columns and unique indexes. Phone preview also requires `20261010_theme_builder_preview_snapshots.sql`; the legacy preview-links table alone does not provide immutable snapshots.
4. Configure the deployment's own database and allowed host settings. Keep production debugging disabled. Test fixture credentials, mutation flags, databases and authentication state belong only in the isolated verification environment.
5. Run `npm run test:builder:release` against a dedicated database ending in `_builder_test` and an application connected to that database. Supply its authenticated `THEME_BUILDER_STORAGE_STATE`, base URL, DSN and mutation flag. Never run mutation fixtures against the live database.

## Accept on staging

Complete `FIRST_TIME_OWNER_USABILITY_SESSION.md` with a first-time non-technical owner. Verify the published result as both a guest and a member, using a real phone, actual browser zoom and relevant IME input. Record problems and verify repairs before release.

## After deployment

Open the builder under the deployed admin account. Confirm pages, both shared audiences, the section library, branding, image upload and device previews load. Use a staging copy to confirm save/reload, preview link, publish and restore; inspect the actual storefront output. Verify asset URLs serve the current build and no startup errors appear. Record the deployed revision and acceptance evidence in the readiness report.

## Rollback

If release checks fail after deployment, restore the previous application build and matching public assets. Use the backup or the site's migration rollback procedure for database changes; retain layout/history data. Restoring a page in the builder restores its content and does not roll back application code.
