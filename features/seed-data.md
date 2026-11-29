---
slug: seed-data
title: Seed data commands
kind: feature
domain: catalog
status: active
summary: Seed commands rebuild users, catalog, inventory and recipes with packet-safe images.
aliases: []
entry:
  - cli php yii seed/test-data
  - cli php yii seed/products
  - cli php yii seed/fresh
files:
  - commands/SeedController.php
  - commands/seeders/CategorySeeder.php
  - commands/seeders/InventorySeeder.php
  - commands/seeders/ProductSeeder.php
  - commands/seeders/UserSeeder.php
  - services/InventoryService.php
  - services/NotificationService.php
tests:
  - tests/Unit/Models/ProductTest.php
data: [users, category, products, inventory, product_ingredient]
config: [DB_DSN, max_allowed_packet]
connections:
  - product-highlights: seeded highlight flags feed the shared special and featured lists.
  - rest-api: seeded catalog rows must satisfy the API Product contract.
hubs: []
updated: 2026-11-29
---

# Seed data commands

## Summary

The seed commands create local users, categories, products, inventory items and product recipes. `seed/fresh` clears application tables first; `seed/test-data` only adds missing rows, so both paths are safe to re-run.

## Example use

`php yii seed/test-data`

`yes | php yii seed/fresh`

`vendor/bin/codecept run Unit --filter ProductTest --no-colors`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| php yii seed/test-data | `SeedController::actionTestData` | CLI | Adds missing seed rows in parent-before-child order. |
| php yii seed/products | `SeedController::actionProducts` | CLI | Seeds only the product catalog. |
| php yii seed/fresh | `SeedController::actionFresh` | CLI, confirmed | Deletes application data, then calls `actionTestData`. |

## Chain

- entry: `SeedController::actionTestData` calls the four seeders; `actionFresh` confirms, deletes children before parents and reuses it.
- logic: `ProductSeeder::loadImage` re-encodes photos above the packet-safe threshold with GD as WebP; `Product::beforeSave` owns highlight exclusivity.
- data: `UserSeeder`, `CategorySeeder`, `ProductSeeder` and `InventorySeeder` write to `users`, `category`, `products`, `inventory` and `product_ingredient`.
- presentation/output: the command prints inserted counts; no browser view.
- config: DB credentials come from `.env`; `max_allowed_packet` limits the size of a single image insert.

## Flow

1. `SeedController::actionTestData` seeds users and RBAC assignments first.
2. `CategorySeeder::run` adds active categories used by products.
3. `ProductSeeder::run` skips existing names and requires an active category.
4. `ProductSeeder::loadImage` keeps small files as-is and re-encodes oversized files to WebP within 1000 px.
5. `Product::beforeSave` clears `is_featured` whenever `is_special` is set.
6. `InventorySeeder::run` adds stock items through `InventoryService::create`.
7. `NotificationService::notify` treats a missing console `user` component as no actor, so console seeding succeeds.
8. `InventorySeeder::run` syncs each product recipe through `ProductIngredientService::sync`.
9. The command prints users, categories, products, inventory items and recipes added.

## Gotchas

- `seed/fresh` uses `yii\console\Controller::confirm`; non-interactive runs need `yes |` or piped input.
- Seeders skip existing rows by name, so only `seed/fresh` repairs stale flag values on already-seeded products.
- MariaDB's default `max_allowed_packet` is 1 MB; a raw 1.4 MB image insert aborts before recipes are seeded.
- GD with WebP support is required when a source image exceeds the packet-safe threshold.
- `InventoryService::create` sends manager notifications; console runs must not assume a web `user` component.
- Special products are deliberately not featured; the model also clears the featured flag on every save.

## Tests

`vendor/bin/codecept run Unit --filter ProductTest --no-colors` checks highlight-flag normalization. The CLI self-check is `yes | php yii seed/fresh`, followed by row counts for users, categories, products, inventory and `product_ingredient`, and a zero count for products carrying both flags.

## Changelog

- 2026-11-29 (fix, local): fresh seeding stopped at an oversized image and then hit a missing console user -> raw blob insert and web-only actor lookup -> re-encode large photos and guard the actor. Test: `php yii seed/fresh`
