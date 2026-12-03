# Accessibility

Target: Section 508 and WCAG 2.2 level AA. **Automated results do not prove conformance**; the
manual procedure below must be completed for each release.

## Built in
Skip link to `#main-content`; landmark structure (banner, navigation, main, contentinfo);
one H1 per page and ordered headings; visible focus outlines (4px blue-40v); labelled form
controls and fieldsets; errors with `aria-invalid` and USWDS error styles; accessible combobox
autocomplete; result counts in `aria-live="polite"` regions and `Drupal.announce()` after AJAX;
removable filter chips with "(remove filter)" text; USWDS accordion FAQ with `aria-expanded`;
pagination as a labelled `nav` with `aria-current`; 24×24 px minimum targets; colour contrast ≥ 4.5:1;
charts on the dashboard are SVG `role="img"` with `<title>/<desc>` and a data-table alternative;
"opens in a new tab" announced on Apply links; responsive layouts without horizontal scrolling.

## Automated testing
`tests/playwright/tests/accessibility.spec.ts` runs axe-core (WCAG 2.0/2.1/2.2 A and AA tags) on 17
pages including job details, and keyboard tests (skip link, filters without a mouse), on desktop
and Pixel 7 viewports. Fails on any serious or critical violation.
Latest local run (2026-12-03): all pass. Issues found and fixed during development: low-contrast
initials avatars, hint text at 4.49:1, small local-task and pagination targets, unfocusable
scrollable code samples, mobile pagination arrows hidden.

## Manual test procedure
**Keyboard (each key page):** Tab through everything; focus always visible and in a logical order;
skip link works; menus open with Enter/Space and close with Escape; filters, autocomplete
(arrows/Enter/Escape), pagination, Save job and Apply now usable; no keyboard traps.

**Screen readers:** NVDA + Firefox, JAWS + Chrome (Windows), VoiceOver + Safari (macOS/iOS),
TalkBack (Android). Check: page title and H1; landmarks list; job card headings list; filter labels
and group names; result count announced after applying filters; chip removal announced; FAQ
accordion state; form error announcements on job alerts and contact form; dashboard charts read via
the data tables.

**Zoom & reflow:** 200% text zoom and 320 CSS px width without loss of content or 2-D scrolling.

**Other:** reduced motion, Windows high contrast, colour-blind simulation of status tags.

Record findings, browser/AT versions and fixes in `PROJECT_STATUS.md`.
