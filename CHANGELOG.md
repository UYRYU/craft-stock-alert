# Changelog — Stock Alert for Commerce

## 1.0.0 — Unreleased

- Pre-release fixes (2026-12-27, found by the first real CP screenshot
  session — the GitHub 1.0.0 tag predates these and must not be submitted):
  templates moved to `src/templates/` (Craft registers plugin template
  roots from the plugin class path + `/templates`, so the CP section,
  settings screen and e-mail templates previously failed to load);
  the plugin's templates directory is also registered as a site
  template root so e-mail templates render outside the CP; history
  screen shows recipients as a plain list instead of raw JSON.
- Initial release for Craft CMS 5 / Craft Commerce 5.
- Periodic stock checks via the `stock-alert/check` console command,
  plus an auxiliary check when a Commerce order completes.
- Crossing-only notifications: one e-mail when stock drops to or below
  the threshold, re-armed after restocking; out of stock reported
  separately from low stock.
- Global threshold (default 5) with per-variant overrides managed from
  the plugin's CP section (SKU search).
- CP screens: currently alerting variants and notification history
  (latest 100).
- Optional daily digest via `stock-alert/check/digest`.
- Craft mailer delivery with customisable Twig e-mail templates and a
  plain-text fallback.
