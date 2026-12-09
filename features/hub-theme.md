---
slug: hub-theme
title: Cafébara light and dark theme
kind: hub
domain: public
status: active
summary: Shared Bootstrap color-mode contract for layouts, cards, charts, text and borders.
implicit: [public, auth, catalog, cart, orders, kitchen, inventory, loyalty, notifications, reports, admin, staff, customer]
exposed_as: [data-bs-theme, CSS custom properties]
files:
  - web/css/cafebara-theme.css
  - web/css/site.css
  - web/js/color-mode.js
  - views/loyalty/index.php
  - views/report/_chart.php
tests:
  - tests/Unit/Frontend/ThemeContrastTest.php
updated: 2026-12-09
---

# Cafébara light and dark theme

## Summary

The theme hub defines how every screen follows `data-bs-theme`. Layouts, cards, text, icons, borders and charts must read Bootstrap tokens or Cafébara tokens that have dark overrides. Hardcoded light backgrounds, dark text and fixed gray chart labels break the contract.

## Contract

- Surfaces use `bg-body`, `bg-body-tertiary`, `bg-body-secondary` or theme-aware cards.
- Text and icons use `var(--bs-body-color)`, `var(--bs-secondary-color)` or tokens with dark overrides.
- Borders use `var(--bs-border-color)`.
- Charts read computed color tokens from `document.documentElement` in both themes.
- Order badge tones use the shared semantic status palette with dark-mode contrast.
- `color-mode.js` broadcasts `cafebara:themechange` and repaints every Chart.js canvas without a reload.
- Any literal brown in text or icon styling needs a dark override to a light sand token.
- Background helper classes use `--bs-*-bg-rgb`; both hex and RGB tokens must follow the theme.
- Late-loaded `site.css` wins over `cafebara-theme.css`; login surfaces must use Cafébara tokens there too.
- Count badges use Bootstrap `text-bg-primary` with a compact pill rule in the themed sidebar.
- Order status badges use semantic tone classes with light/dark foreground and surface pairs; charts reuse each status color.

## Example use

`http://localhost:8080/rewards`

`http://localhost:8080/reports/sales`

`vendor/bin/codecept run Unit --filter ThemeContrastTest`

## Gotchas

- Bootstrap defines `bg-light` and `text-dark` only in the root color mode, so both stay light-mode colors in dark mode.
- Chart.js defaults to `#666` tick and legend text when no color is supplied.
- `--cafebara-brown` is a light-mode token; dark mode needs `--cafebara-cream` or `#e9b88c`.
- CSS changes can stay cached; hard-refresh before visual confirmation.
- `site.css` loads after `cafebara-theme.css`, so its declarations override earlier themed rules.
- Chart.js does not repaint from an attribute change alone; the theme script calls `chart.update` for each canvas.

## Changelog

- 2026-12-09 (fix, local): card buttons rounder than others; restyle left dead CSS -> card .7rem radius, unused receipt/dashboard rules -> removed both. Test: Unit Frontend
- 2026-12-09 (fix, local): long order numbers spilled out of kitchen tickets -> `nowrap` -> wrap ticket text; add shared back-office header, panel and role-group styles and right-aligned numeric columns. Test: ThemeContrastTest
- 2026-12-09 (feat, local): admin and staff screens looked generic -> soft cards and pale table headers -> espresso sidebar and table headers, `.ops-*` tiles and staff order queue. Test: ThemeContrastTest
- 2026-12-07 (feat, local): order status surfaces had neutral/mismatched colors -> no shared semantic tones -> add light/dark badge colors and align chart palette. Test: OrderTest
- 2026-12-02 (feat, local): rewards view stayed stale -> static content -> poll and replace themed content when safe. Test: rewards-live.js
- 2026-11-29 (feat, local): new sidebar badges inherited nav text size -> no compact rule -> added `.sidebar-nav-badge` with primary pill styling. Test: RoleNavigationTest
- 2026-11-28 (fix, local): page/login surfaces stayed stock white/gray -> RGB tokens missing and site.css forced gray-100 -> added themed tokens and surfaces. Test: ThemeContrastTest
- 2026-11-27 (fix, local): valid checkboxes turned green -> Bootstrap is-valid overrode brown -> forced brown for valid boxes. Test: ProductEditorFlagsTest
- 2026-11-27 (fix, local): mobile actions aligned left and menus stayed narrow -> flex-start and relative nesting -> actions align right. Test: RoleNavigationTest
- 2026-11-27 (feat, local): reward badge had no image rule -> product photo would not fill it -> added .cafebara-reward-image with cover fit. Test: RewardRedemptionTest
- 2026-11-27 (fix, local): chart labels stayed stale after a theme toggle -> Chart.js painted once -> toggle repaints every canvas. Test: ThemeContrastTest
- 2026-11-27 (feat, local): kitchen scroll and rank chip lacked themed colors -> raw colors -> used var(--bs-*) tokens. Test: KitchenBoardTest
- 2026-11-27 (feat, local): highlights had no themed surface -> no wrapping card -> added a token-based panel. Test: ProductHighlightsTest
