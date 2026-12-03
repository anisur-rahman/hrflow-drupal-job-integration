# USWDS theme (`hrflow_uswds`)

Custom Drupal 11 theme on USWDS 3.13: black-and-white base with restrained blue (`blue-60v`) accents,
Public Sans, compiled from Sass with `@use "uswds-core" with (...)`.

```bash
cd web/themes/custom/hrflow_uswds
npm ci && npm run build      # copies USWDS fonts/img/js to dist/ and compiles dist/css/styles.css
npm run watch                # Sass watch
npm run lint:js              # ESLint
```
`dist/` is committed so the site renders without a Node build; CI and the Docker build rebuild it.

## Single Directory Components (`components/`)
hero · job-search-form · job-card · featured-job-card · job-details (key facts) · salary-range ·
location-info · job-status · filter-sidebar · pagination · alert · empty-state · related-jobs ·
department-card · organization-card. Props accept `null` so missing provider data never breaks
rendering.

## Templates
`html` (skip link) · `page` (demo-site notice, USWDS header + mobile nav, breadcrumb, footer) ·
`menu--main` (accordion submenus) · `breadcrumb` · `pager` → pagination component ·
`status-messages` → USWDS alerts · `node--job-listing--full|teaser` · `node--page--full` ·
`node--landing-page--full` · paragraph templates (FAQ accordion, summary box, CTA) ·
`views-view--hrflow-job-listings` (filter sidebar + `aria-live` results) and unformatted list variants.

The header shows a "Demonstration career portal … not an official government website" notice
instead of the official U.S. government banner, because the site and its data are fictional.

## Behaviours (`js/`)
- `hrflow.js` — accessible keyword autocomplete (combobox, listbox, arrow keys, Escape, announcements).
- `job-search.js` — URL sync for AJAX filtering, result-count announcements, back-button support.
- `share.js` — copy-link with an announcement and a prompt fallback.
