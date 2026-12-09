# Deploying for free (Render + hosted MySQL)

Free setup with no payment card: the web app and API run on a **Render free web service** (Docker,
HTTPS on `https://<name>.onrender.com`). The database is a **free hosted MySQL**: Aiven's free MySQL
plan, or TiDB Cloud Starter (MySQL-compatible) as a backup. Free plan terms change, so check the
limits when you sign up.

Known limits of the free plan:

- **Sleep.** The service sleeps after about 15 minutes with no traffic, and the next request takes
  30–60 s. An UptimeRobot (free) monitor that opens `/` every 10 minutes keeps it awake. One service
  running all month fits Render's free hours.
- **No shell or cron.** Run migrations and admin commands from your own PC against the hosted
  database. Run scheduled jobs from GitHub Actions.
- **Throwaway disk.** Files written at runtime disappear on every restart. Photos and sessions live
  in the database, so nothing is lost. Only file-cache entries, such as login-attempt counters,
  reset.

When there are real customers, move to a small paid VPS (about $5 a month) or to a free cloud VM
once a card is available.

## 1. Database

1. Create a free MySQL service (Aiven: "Create service", MySQL, Free plan).
2. Note the host, port, user, password and database name, and download the **CA certificate**.
3. On your PC, copy `.env` to a backup and point `.env` at the hosted database:

   ```
   DB_DSN="mysql:host=<host>;port=<port>;dbname=<db>"
   DB_USERNAME=<user>
   DB_PASSWORD=<password>
   DB_SSL_CA=C:/path/to/ca.pem
   ```

4. Create the tables and the first admin:

   ```
   php yii migrate --interactive=0
   php yii rbac/make-admin you@example.com   # the account must exist; register it first or run the seed
   php yii seed/products                     # optional: menu data
   ```

5. Restore your local `.env`.

## 2. Web service on Render

1. Push the repository to GitHub.
2. In Render, choose New, then **Web Service**. Pick the repo, Runtime **Docker**, plan **Free**.
3. Under **Environment**, add:

   | Name | Value |
   | --- | --- |
   | `DB_DSN`, `DB_USERNAME`, `DB_PASSWORD` | from step 1 |
   | `DB_SSL_CA` | `/etc/secrets/ca.pem` |
   | `COOKIE_VALIDATION_KEY` | a new key: `php -r "echo bin2hex(random_bytes(32));"` |
   | `TRUST_PROXY` | `1` |
   | `MAIL_DSN` | optional SMTP DSN; leave it out to write mail to files |
   | `FCM_SERVICE_ACCOUNT_FILE` | `/etc/secrets/fcm.json` (optional, for push) |

   Do **not** set `YII_DEBUG` or `YII_ENV`. The app then runs in production mode and hides error
   details.
4. Under **Secret Files**, add `ca.pem` (the database CA) and, if you use push, `fcm.json`.
5. Deploy. Render builds the `Dockerfile` and serves `web/` on `https://<name>.onrender.com`.

Every later `git push` to the deployed branch redeploys. Run `php yii migrate` against the hosted
database (step 1.3) **before** pushing code that adds migrations.

## 3. Mobile app

Build the app against the live API, then rebuild the APK:

```
VITE_API_BASE_URL=https://<name>.onrender.com/api
```

## 4. Daily summary (optional)

The `php yii notification/daily-summary` command needs a scheduler. Render's cron is paid, so use a
GitHub Actions workflow on a schedule instead. It checks out the repo, runs `composer install`, and
runs the command with the database values stored as repository secrets.

## Checks after a deploy

- `https://<name>.onrender.com/api/products` returns 200.
- Logging in, the menu with photos, checkout, the staff queue and notifications all work.
- After 20 idle minutes the site wakes up, and you are still logged in (database sessions).
- An unknown URL shows the friendly error page, with no stack trace.
