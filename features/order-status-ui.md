---
slug: order-status-ui
title: Order status presentation
kind: feature
domain: orders
status: active
summary: Shared order status labels and semantic badges across customer, staff, admin and reports.
aliases: []
entry:
  - GET /sales/orders
  - GET /sales/orders/<id>
  - GET /sales/kitchen-board
  - GET /reports/orders
files:
  - models/Order.php
  - controllers/OrderController.php
  - controllers/ReportController.php
  - services/ReportFormat.php
  - views/shared/_order_status_badge.php
  - views/order/index.php
  - views/order/view.php
  - views/order/receipt.php
  - views/customer/index.php
  - views/kitchen/_order_card.php
  - views/report/_table.php
  - views/report/orders.php
  - views/shared/_order_status_chart.php
  - web/css/cafebara-theme.css
tests:
  - tests/Unit/Models/OrderTest.php
  - tests/Unit/Frontend/ReportTablePaginationTest.php
  - tests/Unit/Frontend/KitchenBoardTest.php
data: [orders.status]
config: []
connections:
  - kitchen-board: staff tickets render the same status tone and badge as customer views.
  - report-tables: order rows, status breakdown and chart use this mapping.
hubs:
  - hub-theme: badge tones have light/dark theme colors.
updated: 2026-12-07
---

# Order status presentation

## Summary

One mapping supplies the label, tone and chart color for each order workflow state. Customer history, order details, kitchen tickets, admin tables and reports render the same readable status badge.

## Example use

`$this->render('../shared/_order_status_badge', ['status' => $order->status])`

`vendor/bin/codecept run Unit --filter OrderTest`

## Entry points

| Entry | Handler | Kind / access | Note |
|---|---|---|---|
| `/sales/orders` | `OrderController::actionIndex` | screen, order.index | Customer and staff/admin order list. |
| `/sales/kitchen-board` | `KitchenController::actionIndex` | screen, order.process | Staff queues use the same tones. |
| `/reports/orders` | `ReportController::actionOrders` | screen, reports.view | Report table and chart share the mapping. |

## Chain

- entry: order and report views receive `Order` status values.
- logic: `Order::statusLabel`, `statusTone` and `statusColor` define labels, badge tones and chart colors.
- presentation: `_order_status_badge` renders readable labels; the report chart uses the mapped color.
- theme: `cafebara-theme.css` gives each tone light and dark colors.

## Flow

1. `Order::statusValues` defines the six workflow states.
2. The presentation map yields a human label, semantic tone and chart color.
3. Customer, admin, kitchen and report views render the shared badge.
4. Report exports use the shared text formatter, while on-screen tables and charts use the same status colors.

## Gotchas

- Keep labels and tone keys together when adding a workflow status; unknown values fall back to a neutral badge.
- Priority badges describe waiting time, not order status, so they keep their separate warning/critical colors.
- Labels remain visible: color is never the only status cue.

## Tests

`OrderTest` checks every label, tone and chart color. `ReportTablePaginationTest` covers the report badge path; `KitchenBoardTest` covers kitchen status styling.

## Changelog

- 2026-12-07 (feat, local): order states had inconsistent plain text/colors -> status maps were split across screens -> centralize labels/tones and render semantic badges. Test: OrderTest::testOrderStatusesHaveSharedLabelsAndSemanticTones
