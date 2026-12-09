---
slug: drink-customization
title: Drink customization
kind: feature
domain: cart
status: active
summary: Customers pick size, temperature, sweetness, milk and extras; price changes show live and reach orders.
aliases: [drink options]
entry:
  - POST /sales/cart/add/{id} (options[...])
  - POST /api/cart/items (options)
  - GET /api/products/{id} (customization)
  - screen /menu
files:
  - services/DrinkOptions.php
  - services/ShoppingCart.php
  - services/OrderService.php
  - services/OrderItemSelection.php
  - services/ReorderService.php
  - models/OrderItem.php
  - migrations/m261208_000000_add_drink_options.php
  - views/shared/_drink_options.php
  - views/shared/_product_card.php
  - web/js/drink-options.js
  - modules/api/controllers/CartController.php
  - modules/api/controllers/ProductController.php
tests:
  - tests/Unit/Services/DrinkOptionsTest.php
data: [cart_items.options, order_items.options]
config: [DrinkOptions::GROUPS]
connections:
  - cart-quantity: ShoppingCart stores one selection per product beside its quantity.
  - rest-api-customer: cart and product payloads expose customization, options and options_label.
hubs: []
updated: 2026-12-08
---

# Drink customization

## Summary

Drinks can be customized before adding them to the cart: size, temperature, sweetness, milk and extras. The unit price changes with the choices, and the same choices travel from cart to order item, kitchen ticket, receipt and reorder. Pastries and other food categories are not customizable.

## Example use

http://localhost:8080/menu (open "Customize your drink" on a coffee card)

`curl -X POST http://localhost:8080/api/cart/items -H 'Authorization: Bearer <token>' -H 'Content-Type: application/json' -d '{"product_id":1,"quantity":1,"options":{"size":"large","milk":"oat"}}'`

`vendor/bin/codecept run Unit DrinkOptionsTest`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| POST /sales/cart/add/{id} | `CartController::actionAdd` | route, cart.add | Reads `options[group]` from the form. |
| POST /api/cart/items | `api\CartController::actionAdd` | API, cart.add | Optional `options` object. |
| GET /api/products | `api\ProductController::serializeProduct` | API, public | `customization` lists groups and price changes, or null. |

## Chain

- entry: web card form and API add send an options map; unknown groups or choices are rejected with 400.
- logic: `DrinkOptions::normalize` fills defaults, `unitPrice` applies price changes (never below 0), `label` builds the ticket text; `ShoppingCart::add` stores one selection per product, replacing the earlier one.
- data: `cart_items.options` and `order_items.options` hold the selection as JSON.
- presentation: `_drink_options.php` chips with `drink-options.js` live price; cart, checkout, order, receipt and kitchen views print `options_label`.
- config: `DrinkOptions::GROUPS` is the only catalog; no admin screen and no new permission.

## Flow

1. The customer adds a drink with options; `ShoppingCart::add` normalizes and stores them.
2. `ShoppingCart::summary` prices each line with `DrinkOptions::unitPrice` and returns `options` and `options_label`.
3. Checkout passes each line's options to `OrderService::create`, which prices the order item and stores the JSON.
4. `OrderService::update` keeps an item's existing options when an edit only changes quantities.
5. `ReorderService` copies a past item's options into the cart.

## Gotchas

- RBAC is unchanged on purpose: choosing options is part of adding to the cart, already gated by `cart.add` and `cart.update`. A future admin-editable catalog would need its own permission.
- One selection per product in the cart: adding the same drink again with different options replaces the earlier choice.
- A request with no options keeps the listed price and stores nothing, so older clients keep working.
- Food categories are detected by name in `DrinkOptions::FOOD_CATEGORY`.

## Tests

`DrinkOptionsTest` covers defaults, pricing, rejection and round-tripping.

## Changelog

- 2026-12-08 (feat, mobile-redesign): customers could not choose size, milk or temperature -> options were not modelled -> add DrinkOptions, cart and order storage, API and web chips. Test: DrinkOptionsTest
