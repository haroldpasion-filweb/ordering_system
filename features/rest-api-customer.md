---
slug: rest-api-customer
title: Customer Self-Service REST API
kind: feature
domain: customer
status: active
summary: Customer APIs for account/profile image, cart, stats, loyalty, rewards, inbox, favorites and reviews.
aliases: []
entry:
  - PATCH /api/profile
  - POST /api/profile/change-password
  - POST /api/profile/deactivate
  - GET /api/cart
  - GET /api/customer/summary
  - GET /api/loyalty
  - GET /api/rewards
  - GET /api/notifications
  - POST /api/notifications/read-all
  - GET /api/favorites
  - GET /api/reviews
files:
  - modules/api/Module.php
  - modules/api/controllers/AuthController.php
  - modules/api/models/ApiToken.php
  - models/ProfileForm.php
  - models/ChangePasswordForm.php
  - models/DeactivateForm.php
  - modules/api/controllers/CartController.php
  - modules/api/controllers/CustomerController.php
  - modules/api/controllers/LoyaltyController.php
  - modules/api/controllers/NotificationController.php
  - modules/api/controllers/FavoriteController.php
  - modules/api/controllers/ReviewController.php
  - services/UserImageService.php
tests:
  - tests/Functional/ApiCustomerCest.php
  - tests/Functional/PushNotificationCest.php
  - tests/Unit/Models/UserImageUploadTest.php
data: [device_token, api_tokens, shopping-cart, loyalty_point_transactions, notifications, favorites, product_reviews, users.image_data]
config: [ApplicationSettings::pagination]
connections:
  - rest-api: parent: bearer auth, JSON envelope and shared /api routing.
  - reward-redemption: POST /api/rewards/{id}/redeem calls LoyaltyService::redeem.
  - notification-navigation: notification list and single-row actions reuse Notification::visibleTo.
  - cart-quantity: cart writes reuse ShoppingCart add, update, remove and clear.
hubs: []
updated: 2026-12-09
---

# Customer Self-Service REST API

## Summary

Authenticated clients manage their profile/photo, password, account status, cart, loyalty, rewards, inbox,
favorites and reviews through JSON endpoints. Profile updates accept optional multipart `imageFile` and return `image_url`. Every write reuses the web form or service and stays scoped to the token owner.

## Example use

`curl -sS http://localhost:8080/api/cart -H 'Authorization: Bearer <token>'`

`curl -sS -X POST http://localhost:8080/api/favorites -H 'Authorization: Bearer <token>' -H 'Content-Type: application/json' -d '{"product_id":33}'`

`vendor/bin/codecept run Functional ApiCustomerCest --no-colors`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| PATCH /api/profile | `AuthController::actionUpdateProfile` | bearer | Updates name, username, email and optional `imageFile` via `ProfileForm`; also accepts POST multipart. |
| POST /api/profile/change-password | `AuthController::actionChangePassword` | bearer | Validates with `ChangePasswordForm`, then revokes all tokens. |
| POST /api/profile/deactivate | `AuthController::actionDeactivate` | bearer | Disables the account and revokes all tokens. |
| GET /api/cart | `CartController::actionIndex` | bearer, cart.index | Returns `ShoppingCart::summary`. |
| GET /api/customer/summary | `CustomerController::actionSummary` | bearer, customer.access | Order count, completed spend and favorite figures. |
| POST /api/cart/items | `CartController::actionAdd` | bearer, cart.add | Adds `{product_id, quantity}`. |
| PATCH /api/cart/items/{id} | `CartController::actionUpdate` | bearer, cart.update | Quantity 0 removes the line. |
| DELETE /api/cart/items/{id} | `CartController::actionRemove` | bearer, cart.remove | Removes one line. |
| DELETE /api/cart | `CartController::actionClear` | bearer, cart.remove | Empties the cart. |
| GET /api/loyalty | `LoyaltyController::actionIndex` | bearer, loyalty.view | Current balance, lifetime totals, tier and affordable reward count. |
| GET /api/loyalty/transactions | `LoyaltyController::actionTransactions` | bearer, loyalty.view | Paginated caller-owned ledger. |
| GET /api/rewards | `LoyaltyController::actionRewards` | bearer, loyalty.view | Active rewards and mapped product image URLs. |
| POST /api/rewards/{id}/redeem | `LoyaltyController::actionRedeem` | bearer, loyalty.redeem | Calls `LoyaltyService::redeem`. |
| GET /api/notifications | `NotificationController::actionIndex` | bearer, notification.index | Paginated, owner-scoped inbox. |
| GET /api/notifications/unread-count | `NotificationController::actionUnreadCount` | bearer, notification.index | Returns `{"count": int}`. |
| POST /api/notifications/read-all | `NotificationController::actionReadAll` | bearer, notification.read | Marks caller-owned unread rows read; returns `{"updated": int}`. |
| POST /api/notifications/{id}/read | `NotificationController::actionRead` | bearer, notification.read | Marks one visible notification read. |
| DELETE /api/notifications/{id} | `NotificationController::actionDelete` | bearer, notification.delete | Deletes one visible notification. |
| GET /api/favorites | `FavoriteController::actionIndex` | bearer, favorite.index | Paginated favorites with products. |
| POST /api/favorites | `FavoriteController::actionAdd` | bearer, favorite.add | Adds `{product_id}`. |
| DELETE /api/favorites/{id} | `FavoriteController::actionRemove` | bearer, favorite.remove | Removes one favorite by product id. |
| GET /api/reviews?product_id={id} | `ReviewController::actionIndex` | public; bearer adds eligible orders | Reviews, summary, customer and order labels. |
| POST /api/reviews | `ReviewController::actionCreate` | bearer, review.create | Calls `ReviewService::create`. |

## Chain

- entry: `modules/api/Module` maps the customer routes; each controller extends `ApiController`.
- logic: `ProfileForm`, `ChangePasswordForm`, `DeactivateForm`, `ShoppingCart`, `LoyaltyService`, `Notification::visibleTo`, `FavoriteService` and `ReviewService` own writes and ownership checks.
- data: account cart rows, loyalty ledger, notifications, favorites and product reviews; no new tables.
- presentation/output: `ApiController::ok` and `paginationMeta` render JSON; no views or flashes.
- config: `ApplicationSettings::pagination()` sets list page size; `docs/API.md` and the Postman collection document calls.

## Flow

1. `ApiController::init` installs the stateless bearer user and `HttpBearerAuth` resolves the token.
2. `AccessControl` checks endpoint RBAC; customer-app requests also require a customer account, including account settings.
3. Profile, password and deactivation actions reuse the website's form rules; profile applies optional `UserImageService` image and saves to the token owner.
4. Password change and deactivation call `ApiToken::revokeAllForUser`; logout still revokes one token.
5. Cart actions call `ShoppingCart::add`, `update`, `remove` or `clear`, then return `summary()` with product image URLs.
6. The customer summary scopes `Order` and `FavoriteService` reads to the token owner.
7. Loyalty reads call `LoyaltyService::summary` and scoped ledger queries; redeem calls `LoyaltyService::redeem`.
8. Notification actions scope rows with `Notification::visibleTo` before count, single read or delete; read-all follows the web user-id rule.
9. Favorite actions call `FavoriteService::add`/`remove` with the token user's id; lists include each product's image URL.
10. Review reads are public with optional bearer auth; signed-in calls add `ReviewService::eligibleOrders`, and creation calls `ReviewService::create`.
11. `ApiController::runAction` converts exceptions into the shared JSON error envelope.

## Gotchas

- Push is a no-op until `.env` `FCM_SERVICE_ACCOUNT_FILE` points to a Firebase service-account JSON; the app also needs `android/app/google-services.json`. Run the `device_token` migration first. Web-request sends are capped (50 users/100 tokens, 1 attempt) and deferred to after response; CLI/worker sends keep retries.
- `POST /api/activity` accepts only allow-listed screen names plus a numeric id, is limited to 60 reports a minute per user, and is excluded from the generic request log.
- `POST /api/devices` and `POST /api/devices/unregister` require `notification.index` and are throttled per user (10/min).
- The web checkout token is not accepted here; checkout remains `POST /api/orders`.
- Staff/admin notification tokens can view all rows, but read-all only touches `user_id` rows like the web action; single-row actions still use `visibleTo`.
- Staff lose favorite permissions; `favorite.*` failures return 403 as they do in the web UI.
- Reward redemption creates a pending free order through `LoyaltyService`; it does not bypass stock and balance checks.
- Review creation requires a completed order owned by the caller that contains the reviewed product.
- Guests read reviews without `eligible_orders`; `customer_name` and `order_number` are display labels from joined relations.
- Quantity 0 in `PATCH /api/cart/items/{id}` deletes the line; invalid quantities return 422.
- Password change and deactivation revoke every bearer token; clients must sign in again.
- Profile image upload is optional multipart `imageFile`; response includes `image_url`; PATCH and POST accepted for multipart clients. `ProfileForm` validates the uploaded file without mass-assigning the hidden string field.
- Verb-specific routes need a generic URL rule for `OPTIONS`; `POST /notifications/{id}/read` had none, so mobile mark-read failed preflight until `api/notifications/<id>/read` was added.

## Tests

`tests/Functional/ApiCustomerCest.php` creates users, products, inventory, rewards and notifications, then exercises each endpoint group, ownership and validation, including guest review reads, bulk read ownership, profile update, token revocation and deactivation. Run with `vendor/bin/codecept run Functional ApiCustomerCest --no-colors`.

## Changelog
- 2026-12-09 (fix, local): favorite toggle always went to Favorites -> full-URL referrer failed "/" check -> parse referrer, same host only. Test: FavoriteStaffAccessCest
- 2026-12-09 (fix, local): app notifications had blank headings -> toArray() dropped label/categoryLabel/targetUrl getters -> Notification::fields() lists them. Test: ApiCustomerCest::notificationsAreOwnerScopedAndCanBeReadOrDeleted
- 2026-12-07 (fix, local): customer app accepted staff tokens -> no role guard -> check account on protected requests. Test: ApiCest::customerAppOnlyAcceptsCustomerAccounts
- 2026-12-04 (feat, local): pushes had no retry or test seam -> single attempt, untestable -> bounded retry (3 attempts, 429/5xx/network) and injectable transport; rewards payload gains expires_at. Test: PushNotificationCest
- 2026-12-04 (feat, local): mobile screens and pushes were unlogged/unsent -> no report or device route -> add allow-listed POST /activity, POST /devices and FCM sender hooked into NotificationService. Test: ApiCustomerCest::deviceTokensAreRegisteredPerUserAndPushIsSafeWithoutFirebase

- 2026-12-03 (fix, local): profile image form could crash -> file field string was mass-assigned -> keep file validation while excluding mass assignment. Test: UserImageUploadTest
- 2026-12-03 (fix, local): mobile audit actor and status missing -> login and explicit events lacked context -> capture it. Test: ApiCustomerCest::loyaltyAndRewardsUseExistingService
- 2026-12-02 (feat, local): cart images were unavailable to mobile -> summary omitted image_url -> serialize each product URL. Test: cartEndpointsReuseShoppingCart
- 2026-12-02 (feat, local): mobile rewards lacked images and count -> API omitted both -> expose product_image_url and permission-gated count. Test: ApiCustomerCest
- 2026-12-01 (fix, local): favorite images missing -> product payload omitted image_url -> include the product image URL. Test: ApiCustomerCest::favoritesAreOwnerScopedAndStaffIsForbidden
- 2026-12-01 (feat, local): profile API had no image field -> added optional multipart `imageFile`, `image_url` in profile payload, and POST/PATCH multipart support. Test: php -l AuthController
- 2026-11-30 (fix, local): order status chips could miss older orders -> REST had no status filter -> added `orderListFiltersByStatus` to ApiCustomerCest. Test: ApiCustomerCest
- 2026-11-29 (feat, local): inbox lacked web bulk read -> no REST read-all route -> added caller-owned POST /notifications/read-all. Test: markAllReadOnlyTouchesOwnerNotifications
- 2026-11-29 (feat, local): guests could not match web review detail -> read required a bearer token -> made index optional-auth with bearer-only eligibility. Test: reviewsArePublicForGuests
