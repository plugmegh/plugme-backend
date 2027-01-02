# PlugMe backend

Laravel app that holds all data and rules. It serves a JSON API for the website and two Filament dashboards: `/merchant` for merchants and `/admin` for platform admins.

## Start

You need Docker, and the `web` repository cloned beside this one as `../web`.

```sh
docker compose up
```

This starts everything. The first run builds the image, creates `.env` from `.env.example`, installs packages, sets the app key and migrates the database.

| What | Address |
| --- | --- |
| Website | http://localhost:3000 |
| API and dashboards | http://localhost:8000, http://localhost:8000/merchant, http://localhost:8000/admin |
| Test mailbox (Mailpit) | http://localhost:8025 |
| PostgreSQL | `localhost:5433`, database `plugme` |

The queue worker and the scheduler run in the background. Stop everything with `docker compose down`.

`DB_PASSWORD` is applied when the database volume is first created. Changing it later in `.env` does not change the existing database.

## Create an admin

```sh
docker compose exec backend php artisan admin:create
```

The command asks for an email, a name and a password. If the email already has an account, it asks first, then makes that person an admin and replaces the password. There is no web page for this.

Sign in at http://localhost:8000/admin straight away and set up an authenticator app. Until the app is set up, the password alone is enough to set it up. Save the recovery codes, because they are shown once. Every later sign-in needs the password and a code.

Five wrong passwords lock that email and internet address for 30 minutes. Five wrong codes lock the account's code step for 30 minutes from every address.

## Test

```sh
docker compose exec backend php artisan test
```

Tests run with `APP_ENV=testing` on `plugme_test`, a separate PostgreSQL database created on first start. `tests/TestCase.php` stops the run if either is different, so tests cannot touch development data.

Format code with `docker compose exec backend vendor/bin/pint`.

GitHub checks formatting and runs the tests on every pull request and push to `development` and `production`. Code that has already passed is not tested again. The workflow is `.github/workflows/tests.yml`.

## Configuration

The site name and addresses come from `.env`, never from code.

| Variable | Use | Production value |
| --- | --- | --- |
| `APP_NAME` | Name shown in dashboards and emails | `PlugMe` |
| `APP_URL` | Address of this app | A subdomain of `plugmegh.com`, not chosen yet |
| `FRONTEND_URL` | Address of the website, and the only origin allowed to call the API with cookies | `https://plugmegh.com` |
| `SANCTUM_STATEFUL_DOMAINS` | Website host that signs in with cookies | `plugmegh.com` |
| `SESSION_DOMAIN` | Shares the sign-in cookie between the website and this app | `.plugmegh.com` |

The website signs in with cookies through Laravel Sanctum. Bearer tokens are ignored. The merchant dashboard shares that session and has no sign-in page of its own. It stays closed to everyone until shops have members.

The admin dashboard has its own sign-in, so a website session never opens it. Both use one browser session, so signing out of either ends both.

## Versions

Checked against the official documentation and package registries on 31 December 2026.

| Package | Version |
| --- | --- |
| PHP | 8.5 |
| Laravel | 13.50.0 |
| Filament | 5.12.7 (needs PHP 8.2+ and Laravel 11.28+) |
| Laravel Sanctum | 4.5.0 |
| PostgreSQL | 19 |
| Mailpit | 1.35 |

## Security exception

`composer.json` ignores one advisory, `PKSA-ksz1-8djv-qfc9`. A crafted XLSX file can slow down the spreadsheet reader in `openspout`, which Filament requires. Filament uses only the writer, and this app reads no spreadsheets. When a fixed 4.x release exists, update `openspout/openspout` and remove the exception.
