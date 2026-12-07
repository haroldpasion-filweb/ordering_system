---
slug: rest-api
title: REST API
kind: feature
domain: orders
status: active
summary: Bearer-token REST API for login/register/profile image, catalog browsing and customer orders.
aliases: []
entry:
  - POST /api/login
  - POST /api/register
  - GET /api/products
  - GET /api/profile/image
  - GET /api/products/highlights
  - POST /api/orders
files:
  - modules/api/Module.php
  - modules/api/controllers/ApiController.php
  - modules/api/controllers/AuthController.php
  - modules/api/controllers/ProductController.php
  - modules/api/controllers/CategoryController.php
  - modules/api/controllers/OrderController.php
  - modules/api/models/ApiToken.php
  - modules/api/models/OrderCreateForm.php
  - modules/api/exceptions/ApiException.php
  - models/Product.php
  - models/ProductSearch.php
  - models/RegisterForm.php
  - models/User.php
  - services/RegistrationService.php
  - services/ReviewService.php
  - services/UserImageService.php
  - migrations/m261127_140000_create_api_tokens.php
  - migrations/m261201_000000_add_user_profile_image_columns.php
  - config/params.php
  - config/web.php
  - config/test.php
  - docs/API.md
tests:
  - tests/Functional/ApiCest.php
  - tests/Unit/Controllers/ApiCorsTest.php
  - tests/Unit/Controllers/AdminUserRoleAssignmentTest.php
  - tests/Unit/Models/UserImageUploadTest.php
  - tests/Unit/Models/UserTest.php
data: [api_tokens, users.image_data]
config: [ApplicationSettings::pagination, API_CORS_ORIGINS]
connections:
  - rest-api-customer: sub-feature: customer self-service endpoints for cart, loyalty, rewards, notifications, favorites and reviews.
hubs:
  - hub-navigation: API pretty routes live in Module::urlRules; Navigation owns only browser-facing patterns.
updated: 2026-12-07
---

# REST API

## Summary

External clients authenticate with a revocable bearer token and use JSON endpoints to browse the catalog and place, list, view and cancel orders. Register/profile accept optional multipart `imageFile`; profile payloads include `image_url`. Orders go through the same services as web checkout and are scoped to the token owner unless an admin or staff token is used.

## Example use

`curl -X POST http://localhost:8080/api/login -H 'Content-Type: application/json' -d '{"username":"customer","password":"<password>"}'`

`curl -X POST http://localhost:8080/api/register -F username=... -F email=... -F fullName=... -F password=... -F passwordConfirm=... -F imageFile=@photo.jpg`

`curl http://localhost:8080/api/products -H 'Authorization: Bearer <token>'`

`vendor/bin/codecept run Functional ApiCest --no-colors`

## Entry points

| Entry | Handler (Symbol) | Kind / access | Note |
|---|---|---|---|
| POST /api/login | `AuthController::actionLogin` | public JSON | Issues a bearer token; reuses `LoginForm` validation. |
| POST /api/register | `AuthController::actionRegister` | public JSON/multipart | Reuses web signup rules; optional `imageFile`; creates customer and issues token. |
| POST /api/logout | `AuthController::actionLogout` | bearer | Revokes the presented token. |
| GET /api/profile | `AuthController::actionProfile` | bearer | Returns profile fields including `image_url`. |
| GET /api/products | `ProductController::actionIndex` | public JSON | Paginated active products with `q`, `category_id`, `page`, rating and stock fields. |
| GET /api/products/highlights | `ProductController::actionHighlights` | public JSON | Specials, featured products and top five best sellers. |
| GET /api/products/{id} | `ProductController::actionView` | public JSON | One active product. |
| GET /api/categories | `CategoryController::actionIndex` | public JSON | Active categories. |
| POST /api/orders | `OrderController::actionCreate` | bearer, cart.checkout | Calls `OrderService::create` with validated items. |
| GET /api/orders | `OrderController::actionIndex` | bearer, order.view | Owner-scoped; optional `status` (or `active` group) filter. |
| GET /api/orders/{id} | `OrderController::actionView` | bearer, order.view | Owner-scoped unless staff/admin. |
| POST /api/orders/{id}/cancel | `OrderController::actionCancel` | bearer, order.cancel | Calls `OrderStatusService::cancel`. |

## Chain

- entry: `modules/api/Module` maps `/api/...` patterns and disables sessions for API routes.
- logic: `ApiController` handles bearer auth, JSON errors and envelopes; `OrderCreateForm` and `RegisterForm` validate input; `RegistrationService::register` owns signup writes shared with the website.
- data: `ApiToken` stores only hashed tokens with expiry/revocation; `Product::beforeSave` keeps highlight flags exclusive; `OrderService` and `OrderStatusService` own order writes.
- presentation/output: `yii\rest\Serializer` renders JSON; no views.
- config: `config/web.php` and `config/test.php` register the module; `config/params.php` supplies `apiCorsOrigins` from `API_CORS_ORIGINS`; `docs/API.md` documents the endpoints.

## Flow

1. A client posts credentials to `/api/login`; `LoginForm::validate` checks them, and customer-app requests require an eligible customer role before token issuance.
2. A client posts signup fields to `/api/register` (JSON or multipart); `RegisterForm` validates fields and optional `imageFile`.
3. `RegistrationService::register` creates an active user, applies `UserImageService` image when present, credits audit columns to itself and assigns `customer`; `actionRegister` issues token payload.
4. `HttpBearerAuth` calls `User::findIdentityByAccessToken`, which resolves the token hash through `ApiToken::findActive`.
5. `AccessControl` checks endpoint permissions; customer-app requests also verify the account role on protected requests.
6. `ProductController` uses `ProductSearch::searchMenu` for the public catalog, `ReviewService::summaries` for card ratings and `Product::stockStatus` for availability; highlights reuse `ProductReportService::bestSellers` and add each best seller's `image_url`; every product payload adds `category_name` with a `Cafébara menu` fallback.
7. `OrderCreateForm::validateItems` rejects malformed items before any write.
8. `OrderController::actionCreate` delegates to `OrderService::create`, which snapshots prices and computes the total.
9. `OrderController::actionIndex` scopes with `OrderAccessPolicy::scopeToOwner`, applies `status` before pagination; `actionView` scopes the same way.
10. `OrderController::actionCancel` delegates to `OrderStatusService::cancel` with the token user's permission flag.
11. `ApiController::runAction` converts any exception into the same JSON error envelope with an appropriate HTTP status.

## Gotchas

- Only token hashes are stored; raw token shows once. `findActive` rejects expired/revoked tokens; logout revokes the presented token.
- API requests use a stateless user component (`enableSession = false`, `loginUrl = null`) that is restored after the request; browser cookies do not authenticate API calls.
- Guests can read the catalog, but every order endpoint requires a bearer token even if the browser has a session.
- Staff/admin tokens can read all orders; customers are scoped to `user_id` by `OrderAccessPolicy`.
- Profile/register image upload is optional multipart `imageFile` (png/jpg/jpeg/webp/gif/avif, 3MB); browser `image_url` is session-protected; bearer clients fetch `/api/profile/image`. User and registration models validate uploads without mass-assigning Yii's hidden string file field.
- `ApplicationSettings::pagination()` supplies the same page size for API and web lists; `ProductSearch::searchMenu($params, false)` keeps that list size.
- Product/user image URLs carry `v=<updated_at>` so replaced images are not served from stale cache.
- `category_name` and `stock_label` are presentation fields; best-seller rows also include `image_url` so mobile can render them without fetching a menu page.
- Validation failures return 422 with field errors (registration reuses the web `RegisterForm` and `RegistrationService::register`); authentication failures return 401 and permission failures 403.
- The checkout token from `ShoppingCart` is not an API credential and is never accepted as a bearer token.
- Browser calls need an allowed `Origin`; `Cors` runs before `verbFilter`. Verb-specific rules miss `OPTIONS`, so generic fallbacks such as `api/notifications/<id>/read` keep preflight out of the 404 path.
- CORS allows `X-Cafebara-Client` and `X-Cafebara-App`; the latter is client-supplied and is not a security boundary for the shared API.
- Customer-app requests require an assigned customer role without staff/admin roles; requests without the app header retain existing API access.

## Tests

`tests/Functional/ApiCest.php` exercises login, registration, logout, profile, catalog, order create/list/view/cancel, ownership and error envelopes. It runs against `yii2basic_test` and creates its own users, products and orders.

## Changelog

- 2026-12-07 (fix, local): staff could sign in to customer app -> no app role guard -> check login and sessions. Test: ApiCest::customerAppOnlyAcceptsCustomerAccounts
- 2026-12-03 (fix, local): user image forms crashed -> hidden file field was assigned to UploadedFile -> exclude it from mass assignment but retain validation. Test: UserImageUploadTest, AdminUserRoleAssignmentTest::testAdminUpdateUploadsAndPreservesProfileImage
- 2026-12-03 (feat, local): mobile best sellers had no product photos -> highlights omitted image metadata -> include each product `image_url`. Test: ApiCest
- 2026-12-03 (fix, local): API login actor missing -> token login lacked request identity -> capture actor. Test: ActivityLogCest::mobileLoginAndLogoutRecordTheTokenOwner
- 2026-12-02 (fix, local): menu page "cannot reach server" on phone -> `GET api/products/highlights` had no verb-less rule, so the OPTIONS preflight 404'd -> added `api/products/highlights`. Test: ApiCorsTest
- 2026-12-02 (fix, local): app requests failed CORS preflight -> client header was not allowed -> allow X-Cafebara-Client. Test: ApiCorsTest
- 2026-12-01 (fix, local): mobile photo failed -> browser image required a session -> add owner-only bearer image endpoint. Test: ApiCest::profileImageIsPrivateToTokenOwner
- 2026-12-01 (feat, local): API had no profile image support -> register/profile payloads lacked image -> added optional multipart `imageFile`, `UserImageService`, `image_url`, and user image migration. Test: php -l AuthController/User
- 2026-11-30 (fix, local): mobile order chips filtered only the first page -> REST ignored status -> apply `status`/`active` in `actionIndex` before pagination. Test: ApiCustomerCest
- 2026-11-29 (feat, local): REST route table lacked bulk inbox read -> no POST /notifications/read-all -> added the action route and OPTIONS fallback. Test: ApiCustomerCest
- 2026-11-29 (fix, local): special products could also appear featured -> flags were trusted on save -> Product::beforeSave clears is_featured when is_special. Test: ProductTest
- 2026-11-29 (feat, local): mobile detail had no category label -> payload omitted category -> eager-load categoryRecord and add category_name. Test: ApiCest::catalogIsPublicAndPaginated
- 2026-11-28 (fix, local): notification preflight 404'd before Cors -> POST-only URL rule -> added generic read route for OPTIONS. Test: curl OPTIONS /api/notifications/9/read
