---
slug: activity-log
title: Activity log
kind: feature
domain: admin
status: active
summary: Audit web and API activity with retained actor and request details.
entry:
  - GET /activity-log/index
  - GET /activity-log/view
  - GET /admin/activity
files:
  - services/ActivityLogger.php
  - models/ActivityLog.php
  - models/ActivityLogSearch.php
  - views/activity-log/index.php
  - views/activity-log/view.php
  - views/admin/activity.php
  - modules/api/controllers/ApiController.php
  - modules/api/controllers/AuthController.php
  - modules/api/controllers/ActivityController.php
  - migrations/m261203_010000_add_activity_log_username_snapshot.php
tests:
  - tests/Functional/ActivityLogCest.php
  - tests/Functional/ApiCustomerCest.php
  - tests/Functional/LoyaltyCest.php
data: [activity_log, users]
config: [config/web.php]
connections: []
hubs: []
updated: 2026-12-07
---

# Activity log

## Summary
Authorized administrators review recorded activity across web and API requests.

## Example use
- Open `http://localhost:8080/activity-log/index` as an authorized administrator.
- Run `vendor/bin/codecept run Functional ActivityLogCest`.

## Entry points
| Entry | Handler | Access |
|---|---|---|
| Activity list and detail | `ActivityLogController::actionIndex`, `actionView` | Activity permissions |
| Legacy activity page | `AdminController::actionActivity` | Admin; redirects to the list |
| Request lifecycle | `ActivityLogger::bootstrap` | Web and API |

## Chain
- Controllers and response events invoke `ActivityLogger`.
- `ActivityLog` stores the actor and request fields; `ActivityLogSearch` filters the list.
- Activity views display the records.

## Flow
1. `ActivityLogger::bootstrap` registers request, authentication, and response handlers.
2. `ActivityLogger::record` stores explicit activity and a username snapshot.
3. `ActivityLogger::recordResponse` adds final response status and records other activity.
4. `ActivityLogSearch::search` retrieves activity for authorized viewers, including snapshot names.
5. `ActivityLog::actorLabel` displays the snapshot, legacy username, or unknown label.

## Gotchas
- Old records may not contain request details or a recoverable user identity.
- Username snapshots survive account deletion until activity-log retention removes the row.
- Final request status is unavailable until the response is sent; non-request records may omit it.
- Mobile screen views arrive from `POST /api/activity` (`ActivityController`) as `visit` rows with route `mobile/<screen>`; other mobile actions are logged server-side by the generic API handler.
- Explicit records preserve a caller-provided source when the request is already in a web controller; actor snapshots are kept when a known name is provided even if the user row is gone.
- Run the snapshot migration before deploying code that reads or writes the new column.

## Tests
- Functional activity, loyalty, and API customer tests cover audit details and retention.

## Changelog
- 2026-12-07 (fix, local): non-customer app requests were accepted -> no role guard -> reject them before actions. Test: ApiCest::customerAppOnlyAcceptsCustomerAccounts
- 2026-12-04 (feat, local): mobile navigation was unlogged -> no client report route -> add allow-listed POST /api/activity visits. Test: ActivityLogCest::mobileScreenViewsAreLoggedFromAllowListedScreensOnly
- 2026-12-03 (fix, local): missing audit details -> absent snapshots and request context -> capture actors and final statuses. Test: ActivityLogCest
