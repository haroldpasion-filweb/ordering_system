---
slug: cart-quantity
title: Cart quantity updates
kind: feature
domain: cart
status: active
summary: Update or clear cart line quantities from the cart page and mini cart.
aliases: []
entry:
  - POST /cart/update
  - POST /sales/cart/clear
  - screen /sales/cart
files:
  - controllers/CartController.php
  - services/ShoppingCart.php
  - views/cart/index.php
  - views/layouts/_mini_cart_body.php
  - services/Navigation.php
  - web/js/mini-cart.js
tests:
  - tests/Unit/Services/ShoppingCartTest.php
  - tests/Unit/Services/NavigationTest.php
  - tests/Unit/Frontend/CartAddFeedbackTest.php
  - tests/Functional/CartSummaryCest.php
data: [cart_items]
config: [Navigation::CART_UPDATE_QUANTITY, Navigation::CART_CLEAR, Navigation::CART_INDEX]
connections: []
hubs:
  - hub-navigation: cart update and clear forms use mapped POST actions.
  - hub-audit-columns: Cart rows carry created_by and updated_by from ShoppingCart::storeDatabaseItems.
updated: 2026-12-07
---

# Cart quantity updates

## Summary

Shoppers update or remove cart lines in place on the cart page or mini cart. Clear cart is a confirmed POST; server responses refresh totals and the header count.

## Example use

http://localhost:8080/sales/cart

`vendor/bin/codecept run Unit --filter 'ShoppingCartTest|NavigationTest'`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| POST /cart/update | `CartController::actionUpdate` | route, cart.update | Quantity comes from the POST body. |
| POST /sales/cart/clear | `CartController::actionClear` | POST, cart.remove | Clears the signed-in user's cart after confirmation. |
| screen /sales/cart | `CartController::actionIndex` | screen, cart.index | Renders quantity forms for owned lines. |

## Chain

- entry: `CartController::actionUpdate` reads `postedQuantity(true)`.
- logic: `ShoppingCart::update` validates quantity and rewrites stored lines; `clear` removes all stored lines.
- data: `cart_items` rows scoped by `Yii::$app->user->id`.
- presentation: cart-page and mini-cart forms share `CartController`; `mini-cart.js` updates the page and drawer from the server response.
- config: `Navigation::CART_UPDATE_QUANTITY` owns the generated URL.

## Flow

1. `CartController::actionIndex` builds a cart summary with `ShoppingCart::summary`.
2. The cart view renders AJAX POST forms per line and a confirmed Clear cart form.
3. Update, remove or clear actions mutate only the signed-in user's cart through `ShoppingCart`.
4. `cartResponse` returns mini-cart HTML and, for cart-page requests, current line quantities, subtotals, count and total.
5. `mini-cart.js` updates cart rows, empty state, totals and header badge after success; it leaves the last server-confirmed view on failure.
6. Non-AJAX posts keep the redirect fallback.

## Gotchas

- The route key is `cart.update-quantity`, but the controller action is `actionUpdate`; changing one side alone makes the form 404.
- The mini cart shares update/remove actions with the cart page; only cart-page forms request the extra page summary payload.
- Quantity zero removes the line instead of storing a zero row; Clear cart is a separate POST guarded by `cart.remove`.

## Tests

`CartSummaryCest` covers drawer responses, page quantity/clear responses and cart counts; `NavigationTest` covers the clear route. `CartAddFeedbackTest` checks in-place page update hooks.

## Changelog

- 2026-12-07 (feat, local): cart-page edits reloaded the page and clear was missing -> only the mini cart was AJAX -> update the page in place and add confirmed Clear cart. Test: CartSummaryCest
- 2026-11-27 (fix, local): cart `Update` posted to a route with no action -> map pointed at `cart/update-quantity` -> route now maps to `CartController::actionUpdate`. Test: NavigationTest
