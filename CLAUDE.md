# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Cafébara ordering system: a Yii2 Basic app (PHP 8.3, MariaDB/MySQL, Bootstrap 5 + AdminLTE with the
Cafebara theme). It serves the web storefront, the staff/admin dashboards and the REST API used by the
Ionic app in `../ordering-mobile`. All business rules live here; the mobile app must not duplicate them.

Read before editing: `AGENTS.md` (quick rules + mandatory feature-map workflow) and
`docs/CODEBASE_CONVENTIONS.md`. API contract: `docs/API.md`.

## Commands

```bash
composer install
php yii migrate                     # apply migrations
php yii seed/test-data              # additive seed, safe to re-run
yes | php yii seed/fresh            # DESTRUCTIVE: wipe app data and reseed
php yii serve 0.0.0.0:8080          # dev server (web UI + /api); 0.0.0.0 is required for the Android emulator
```

Under Laragon the site is also served at `http://ordering_system.test`.

Tests (Codeception: `Unit`, `Functional`, `Acceptance` suites in `tests/`):

```bash
composer tests                                          # all suites (codecept run --env php-builtin)
vendor/bin/codecept run Unit                            # one suite
vendor/bin/codecept run Unit --filter ProductTest       # one test class
vendor/bin/codecept run Functional ApiCustomerCest      # one functional Cest
vendor/bin/codecept build                               # regenerate actors after suite config changes
```

Static checks: `composer cs` (phpcs), `composer cs-fix`, `composer static` (PHPStan). In CI both are
non-blocking because the code base still has findings. Before finishing any change, run `php -l` on
touched PHP files and `git diff --check`.

Seed accounts (password `CafebaraTest123!`): `seed_admin`, `seed_staff`, `seed_customer`.

Known noise: `web/css/cafebara-theme.css` is stored with CRLF, and some Unit tests that read the CSS
expect LF, so CSS-assertion failures in `ProductEditorFlagsTest`/`RoleNavigationTest` may come from
line endings rather than your change. Keep the file's existing line endings when editing it.

## Architecture

- **Routing is centralized in `services/Navigation.php`.** Every browser-facing route has a constant
  (`Navigation::ORDER_VIEW`, ...) mapped to a route ID and a pretty URL pattern; `config/web.php`
  builds `urlManager` rules from `Navigation::urlRules()` plus `modules/api/Module::urlRules()`.
  Build links with `Navigation::url(Navigation::X, [...])`, never hand-written paths. Add new pages
  there first.
- **Thin controllers, logic in `services/`.** Controllers handle access, request/response, flash and
  redirect. State changes go through services (`OrderStatusService`, `OrderService`,
  `InventoryService`, `LoyaltyService`, `NotificationService`, ...), wrapped in DB transactions when
  they write several rows. Order status changes fan out to status history, inventory, loyalty points
  and customer notifications, so always go through the service.
- **Access control** is DB-backed RBAC (`DbManager`) with fine-grained permissions (`order.view`,
  `order.process`, `user.assignRole`, ...). Check with `AccessControl` filters and
  `Yii::$app->user->can()`; views hide actions the user cannot perform. Policy helpers:
  `OrderAccessPolicy`, `ProductCatalogPolicy`, `RbacPermissionPolicy`.
- **REST API** is the `api` module (`modules/api/`): bearer-token auth, its own controllers, models and
  exceptions, consumed by the mobile app. Changing a response shape is a contract change: update
  `docs/API.md` and check `../ordering-mobile/src/services/*`.
- **Views**: action views are `views/<controller>/<action>.php`; partials start with `_`;
  cross-domain partials live in `views/shared/` (status badge, product card, inventory alert, drink
  options); reusable UI with behaviour or assets is a widget in `widgets/` (e.g. `ConfirmModal`,
  `AdminGridView`, `AdminActiveForm`).
- **Order statuses**: labels, tones (badge colours) and the next-status chain live on `models/Order.php`
  (`statusLabel`, `statusTone`, `nextStatus`, priority timers). `OrderBoardService` feeds the kitchen
  board and staff queue; `OrderStatistics` feeds dashboard counts.
- **Reports**: `*ReportService` classes build rows and columns. `views/report/_table.php` renders the HTML
  tables and `views/report/_export_pdf.php` renders the PDF export (`ReportExportService`).

## UI conventions

- Buttons by purpose: `btn-primary` = main action, `btn-outline-primary` = secondary action,
  `btn-outline-secondary` = neutral/back, `btn-outline-danger` = destructive (must be confirmed).
  Avoid filled success/warning/danger buttons for routine actions.
- Destructive actions: POST form with CSRF plus `data-confirm-modal="..."` (ConfirmModal). Never use
  browser `confirm()`/`data-confirm`.
- Prefer Bootstrap utilities; custom styles go in `web/css/cafebara-theme.css` and must work in both
  light and dark mode.
- `returnUrl` values must be same-site paths only (`/...`, not `//` or `/\`).

## Feature map (required)

Every code task starts at `features/README.md`. Use it to find the owning `features/<slug>.md` (open at
most 3), then go to the files it lists. After changing behaviour, update that node in the same commit:
keep its file and entry lists accurate, add a Changelog line and set `updated:`. End the commit or PR
description with `Feature map: updated features/<slug>.md` or `Feature map: n/a — <reason>`. Full rules
are in `AGENTS.md` and `features/_guide.md`.
