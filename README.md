<p align="center">
    <picture>
        <source media="(prefers-color-scheme: dark)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_dark.svg">
        <source media="(prefers-color-scheme: light)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg">
        <img src="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg" alt="Yii Framework" height="100">
    </picture>
    <h1 align="center">Ordering System</h1>
    <br>
</p>

Yii2 application for Cafébara: the web storefront, staff/admin dashboards and the REST API used by the
companion Ionic app in the sibling `../ordering-mobile` directory. All business rules live here; clients
do not duplicate them.

- Agent rules: `AGENTS.md`
- Conventions: `docs/CODEBASE_CONVENTIONS.md`
- API contract: `docs/API.md` (Postman collection: `docs/cafebara-api.postman_collection.json`)
- Feature map: `features/README.md` (index), `features/_guide.md` (format)

## Requirements

- PHP 8.3 or higher, Composer, Git
- MariaDB 10.4+ or MySQL 8.0+
- GD with WebP support (the seeder re-encodes oversized product photos)
- Laragon 6 is an optional all-in-one substitute: <https://laragon.org/download/>

## Local setup

Run these from the repository root, in order.

```bash
composer install
```

Create the database (or use Laragon's database manager):

```sql
CREATE DATABASE ordering_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Copy `.env.example` to `.env`, set the database connection and a random `COOKIE_VALIDATION_KEY`. Free hosting: see `docs/DEPLOY.md`. A typical Laragon configuration is:

```dotenv
DB_DSN="mysql:host=127.0.0.1;port=3306;dbname=ordering_system"
DB_USERNAME=root
DB_PASSWORD=
```

Run migrations, then seed:

```bash
php yii migrate
php yii seed/test-data
```

For a database where Yii's original RBAC migration already created the RBAC tables, mark the
replacement once before migrating. New databases do not need this step:

```bash
php yii migrate/mark m261112_000000_create_rbac_tables
```

`seed/test-data` is additive: it inserts only missing users, categories, products, inventory and
recipes, so it is safe to re-run. To discard local application data and rebuild it from the seeders,
use the destructive reset (it prompts for confirmation; pipe `yes` for non-interactive runs):

```bash
yes | php yii seed/fresh
```

`seed/fresh` deletes child rows before parents and then calls `seed/test-data`. It re-encodes product
images larger than MariaDB's default 1 MB `max_allowed_packet` to WebP at ≤1000 px, and
`Product::beforeSave` keeps `is_special` and `is_featured` exclusive. A successful run prints counts
for users, categories, products, inventory items and recipes.

### Seed accounts

| Username | Email | Password | Role |
|---|---|---|---|
| `seed_admin` | `seed.admin@cafebara.test` | `CafebaraTest123!` | Admin |
| `seed_staff` | `seed.staff@cafebara.test` | `CafebaraTest123!` | Staff |
| `seed_customer` | `seed.customer@cafebara.test` | `CafebaraTest123!` | Customer |

## Run and reproduce

Web storefront: <http://localhost/ordering_system/web/> with Laragon Apache, or the PHP dev server:

```bash
php yii serve 0.0.0.0:8080
```

Use the explicit `0.0.0.0:8080` argument when the mobile app needs the API. Plain `php yii serve`
binds only `[::1]:8080`, which the Android emulator cannot reach. The same server serves the web UI
at <http://localhost:8080/> and the API at <http://localhost:8080/api>.

Quick smoke checks:

```bash
curl -sS http://localhost:8080/api/products/highlights
vendor/bin/codecept run Unit --filter ProductTest --no-colors
vendor/bin/codecept run Functional ApiCustomerCest --no-colors
```

`ApiCustomerCest` covers login, cart, account, loyalty, notifications, favorites and reviews. Order
status changes create in-app notifications for the customer; sign in and open Notifications to read
or dismiss them. Notifications are created for future status changes, not past history.

Verify touched PHP files and whitespace before committing:

```bash
php -l path/to/file.php
git diff --check
```

In this checkout the full Unit suite still has two pre-existing CSS assertion failures in
`ProductEditorFlagsTest` and `RoleNavigationTest`: the tests expect LF while
`web/css/cafebara-theme.css` is stored with CRLF. They are unrelated to API or seed changes.

## Mobile app

Setup, API base overrides, Android build and guest routes are documented in
`../ordering-mobile/README.md`. The mobile app expects this API at `http://localhost:8080/api` on web
and `http://10.0.2.2:8080/api` in the Android emulator.
