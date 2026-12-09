---
slug: product-options
title: Product options
kind: feature
domain: catalog
status: active
summary: Staff define each product's own options (size, temperature, add-ons...) with price and inventory effects; customers choose them when ordering.
aliases: [drink customization, drink options, customer options]
entry:
  - screen /product/create and /product/update/{id} (Customer options section)
  - POST /sales/cart/add/{id} (options[groupId])
  - POST /api/cart/items (options)
  - GET /api/products/{id} (customization)
files:
  - services/ProductOptions.php
  - services/ProductOptionService.php
  - services/ProductIngredientService.php
  - services/ShoppingCart.php
  - services/OrderService.php
  - services/ReorderService.php
  - models/ProductOptionGroup.php
  - models/ProductOptionChoice.php
  - models/OrderItem.php
  - migrations/m261208_000000_add_drink_options.php
  - migrations/m261209_000000_create_product_options.php
  - views/product/_options.php
  - views/shared/_drink_options.php
  - web/js/drink-options.js
tests:
  - tests/Unit/Services/ProductOptionsTest.php
data: [product_option_group, product_option_choice, cart_items.options, order_items.options]
connections:
  - cart-quantity: ShoppingCart stores one selection per product beside its quantity.
  - rest-api-customer: product payloads expose customization; cart and order lines expose options and options_label.
hubs: []
updated: 2026-12-09
---

# Product options

## Summary

Options belong to a product, not to a category. A "Brown sugar cold brew" can offer only sweetness and add-ons while a latte offers size, temperature and milk, and a pastry offers nothing. Staff edit them in the product form. Each choice can change the price and use inventory, so a Large or an Oat milk takes the right stock when the order is completed.

## Example use

Admin: Products > edit a product > Customer options > "Start from: Size", then link "Large" to Milk, amount 100.

`curl -X POST http://localhost:8080/api/cart/items -H 'Authorization: Bearer <token>' -H 'Content-Type: application/json' -d '{"product_id":1,"quantity":1,"options":{"<groupId>":"<choiceId>"}}'`

`vendor/bin/codecept run Unit ProductOptionsTest`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| POST /product/create, /product/update/{id} | `ProductController::saveWithIngredients` | route, product.create / product.update | Saves `option_groups` through `ProductOptionService::sync`. |
| POST /sales/cart/add/{id} | `CartController::actionAdd` | route, cart.add | Reads `options[groupId]`. |
| POST /api/cart/items | `api\CartController::actionAdd` | API, cart.add | Optional `options` object keyed by group id. |
| GET /api/products | `api\ProductController::serializeProduct` | API, public | `customization` lists this product's groups, or null. |

## Chain

- entry: product form posts groups and choices; cart add and API add post the customer's selection (group id => choice id, or a list for multi-select groups). Unknown groups or choices return 400.
- logic: `ProductOptions::normalize` fills each group's default, `unitPrice` adds price changes (never below 0), `label` builds the ticket text.
- inventory: `ProductIngredientService::requirementsForQuantities` adds each chosen choice's inventory amount (times quantity) to the recipe; totals below zero are dropped. Order completion validates and deducts from the order item's snapshot.
- data: `product_option_group`, `product_option_choice`; `cart_items.options` holds the live selection; `order_items.options` holds a snapshot (names, prices, inventory use) so later menu edits never change past orders.
- presentation: `_drink_options.php` chips with a live price; mobile renders the same `customization` payload.

## Flow

1. Staff save option groups; existing groups and choices keep their ids, rows removed from the form are deleted.
2. The customer adds the product with a selection; `ShoppingCart::add` normalizes and stores it. Adding again without options keeps the stored selection.
3. `ShoppingCart::summary` prices lines leniently: a choice removed from the menu falls back to the default.
4. `OrderService::create` stores the snapshot; `OrderService::update` keeps it when an edit only changes quantities.
5. Completing the order validates stock and deducts recipe plus option inventory in one movement per item.

## Gotchas

- RBAC is unchanged on purpose: editing options is part of editing the product (`product.create`, `product.update`) and choosing them is part of `cart.add`.
- Inventory amounts are signed integers per single product. Negative means the choice uses less than the recipe; the total for an item never goes below zero.
- Deleting a choice never alters old orders (snapshot), but carts holding it fall back to the default.
- Orders placed before this change store a plain map; `snapshotLabel` still prints it, but they have no inventory effects.
- Inventory created through the product form's quick-create modal appears in recipe rows only; reload the page to pick it in option rows.

## Tests

`ProductOptionsTest` covers per-product catalogs, defaults, pricing, rejection, snapshots, inventory validation and the editor.

## Changelog

- 2026-12-09 (fix, local): customer edit could change an order staff just confirmed -> status check before lock -> re-check under FOR UPDATE. Test: StaffQueueCest
- 2026-12-09 (feat): fixed category-based drink catalog was illogical (cold brew showed hot/iced, no admin control, no stock effect) -> per-product options with price and inventory effects, admin editor. Test: ProductOptionsTest
- 2026-12-08 (feat, mobile-redesign): first version with a fixed catalog.
