---
slug: kitchen-board
title: Kitchen order board
kind: feature
domain: kitchen
status: active
summary: Four ticket rails with live timers, filters, and a TV display mode for kitchen staff.
aliases: []
entry:
  - GET /sales/kitchen-board
  - GET /sales/kitchen-board?display=1
files:
  - controllers/KitchenController.php
  - models/Order.php
  - views/kitchen/index.php
  - views/kitchen/_order_card.php
  - views/layouts/tv.php
  - views/shared/_order_status_badge.php
  - web/css/cafebara-theme.css
tests:
  - tests/Unit/Frontend/KitchenBoardTest.php
  - tests/Unit/Models/OrderTest.php
data: [orders.confirmed_at, orders.status]
config: [Navigation::KITCHEN_BOARD]
connections:
  - order-status-ui: kitchen tickets use the shared Order status tone and badge.
hubs:
  - hub-navigation: The board route comes from Navigation::KITCHEN_BOARD.
  - hub-theme: Rail and ticket colors use Cafébara tokens with dark overrides.
updated: 2026-12-09
---

# Kitchen order board

## Summary

Staff see pending, confirmed, processing and ready orders as four rails of tickets. Each rail scrolls its own ticket container so the page header and rail headings stay put when a queue grows. Timers advance from `confirmed_at` in the browser. TV display mode (`?display=1`) uses a clean layout for a monitor; controls provide search, rail filter, fullscreen, manual refresh, and auto-refresh.

## Example use

http://localhost:8080/sales/kitchen-board

`vendor/bin/codecept run Unit --filter KitchenBoardTest`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| GET /sales/kitchen-board | `KitchenController::actionIndex` | screen, order.process | Loads the four status rails. |
| GET /sales/kitchen-board?display=1 | `KitchenController::actionIndex` | screen, order.process | TV/monitor display layout. |

## Chain

- entry: `KitchenController::actionIndex` groups orders by status and passes `columns`, `counts`, stats, and display mode.
- logic: `Order::queueElapsedSeconds` and `Order::priorityLevel` seed the server-rendered timer.
- data: `orders.confirmed_at` drives the live browser timer; `orders.status` selects the rail.
- presentation: `views/kitchen/index.php` renders rails/controls; `_order_card.php` renders each ticket and next action.
- config: `Navigation::KITCHEN_BOARD` supplies the pretty URL.

## Flow

1. `KitchenController::actionIndex` builds `$columns` for the four active statuses; `display=1` selects the `tv` layout.
2. `views/kitchen/index.php` renders one `.kitchen-rail` per status with controls (search, rail filter, refresh, auto-refresh, fullscreen, TV link).
3. The `.kitchen-rail-body` container holds tickets and scrolls when they exceed its viewport cap.
4. JS updates timers every second, applies search/rail filters, and can auto-reload every 20s (state saved in localStorage).
5. Ticket actions (advance/cancel) post back and return to the same board/display URL.

## Gotchas

- The scroll cap lives on `.kitchen-rail-body`; styling `.kitchen-rail` alone will not contain the cards.
- Auto-refresh reloads the page every 20s while on (default on); search/filter/auto-refresh state is browser-local.
- "Cast" is implemented as a TV display URL plus browser Fullscreen API (no Chromecast/AirPlay device protocol).
- Dark mode uses the `.kitchen-board` token overrides, not raw light backgrounds.

## Tests

Focused unit test checks scroll CSS/focusable rails and presence of display/interactive control hooks. No browser/device fullscreen or auto-refresh runtime smoke.

## Changelog

- 2026-12-09 (fix, local): opening TV mode reset the normal board filter in that browser -> TV mode saved filter "all" on each refresh -> saveState skips display mode. Test: manual
- 2026-12-07 (feat, local): board lacked monitor mode/interaction -> hard to run on TV -> add TV display layout+URL, fullscreen, search/rail filters, auto-refresh. Test: KitchenBoardTest
- 2026-12-07 (feat, local): ticket status was implied by its rail only -> no badge on the ticket -> show the shared status badge. Test: KitchenBoardTest
- 2026-11-27 (feat, local): long ticket queues scrolled the whole kitchen page -> the rail body had no height cap -> added internal overflow scrolling and a focusable rail. Test: KitchenBoardTest
