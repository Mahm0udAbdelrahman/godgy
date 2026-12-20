# Godgy — Gym booking platform (Backend + Admin dashboard)

Godgy connects gym owners with trainees. Trainees book in the app and pay **cash inside the gym**.
Reception confirms the cash in the app, the trainee approves the amount, and only then is the
platform commission deducted automatically from the gym owner's **prepaid credit package**.

- **Backend API** for one mobile app with two interfaces: trainee and gym owner/staff (`/api/...`)
- **Admin dashboard** (Blade) at `/{locale}/admin`
- Arabic & English (`Accept-Language: ar|en` on the API, `/ar` or `/en` in the dashboard)
- All money calculations (packages, commissions, balances) run on the server only

---

## 1. Setup

Requirements: PHP 8.2+, MySQL 8 / MariaDB 10.6+, Redis 5+, Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
# set DB_*, ADMIN_EMAIL, ADMIN_PASSWORD, BEON_TOKEN, FIREBASE_CREDENTIALS, GOOGLE_CLIENT_IDS
php artisan migrate --seed
php artisan storage:link
```

Seeders: permissions, super admin (`ADMIN_EMAIL` / `ADMIN_PASSWORD`; when the password is empty a random one
is printed once), Egypt with its governorates (Cairo and Giza switched on), service catalog, equipment
templates, three top-up packages and default settings. In `APP_ENV=local` a demo gym is added
(see `database/seeders/DemoSeeder.php` for the demo logins).

Scheduler (expiry of bookings/subscriptions/freezes, reminders, low-balance alerts, daily DB backup):

```bash
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

Queue worker. Notifications (in-app + FCM push) and admin broadcasts are sent by queued jobs on Redis,
so a worker must always run, or nothing reaches the users. Locally keep a terminal open with:

```bash
php artisan queue:work
```

Tests (MySQL database `godgy_testing`, configured in `phpunit.xml`; the queue runs `sync` there):

```bash
php artisan test
```

### Environment keys

| Key | Purpose |
|---|---|
| `BEON_TOKEN` | SMS OTP gateway token (never commit it) |
| `FIREBASE_CREDENTIALS` | Path under `storage/` to the Firebase service-account JSON (push notifications). Requires `composer require kreait/firebase-php` |
| `GOOGLE_CLIENT_IDS` | Comma separated OAuth client ids allowed for Google sign-in |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Super admin created by the seeder |
| `BACKUP_KEEP_DAYS`, `MYSQLDUMP_PATH` | Database backup retention and mysqldump binary |

---

## 2. Architecture

```
app/
  Enums/                 wire values of the mobile contract (window, booking status, roles, permissions, ...)
  Models/                one model per table (SubscriptionPlan = monthly/quarterly rows of gym_services)
  Services/              business logic (controllers stay thin)
    WalletService        the only place that changes a balance (row lock + ledger)
    CommissionService    commission rate of every operation (per catalog service)
    CashPaymentService   reception confirms cash -> trainee approves -> commission deducted
    GymRequestService    the owner "requests" queue (booking cash, subscription, freeze, resale)
    SubscriptionSaleService, RatingService, TicketService, MarketingService, TopupService
    Api/                 trainee side: Booking, Negotiation, Subscription, Freeze, GymSearch, Account, Login
    Gym/                 owner side: Reception, OwnerRequest, GymManagement, Catalog, Staff
  Http/Controllers/Api/V1/          mobile API (trainee + Owner/)
  Http/Requests/V1/                 validation per endpoint
  Http/Resources/V1/                JSON shapes of the contract
  Http/Controllers/Dashboard/       admin pages
  Support/ApiFormat.php             integer pounds, ISO-8601 UTC timestamps, absolute URLs
lang/                    ar.json, ar/validation.php + ar|en/{enums,notify,setting_labels,switch}.php
```

Key rules and where they live:

| Rule | Code |
|---|---|
| Commission deducted only after the trainee approves the cash amount | `CashPaymentService::approve` |
| Not enough balance -> `402`, no new operations | `GymRules::assertCanCoverCommission`, `WalletService::debit` |
| Low balance alert, repeated every N hours | `WalletService::alertIfLow` |
| Price windows (peak / mid / off_peak; subscriptions also any_time), capacity per service + window + day | `price_tiers`, `BookingService::availability` |
| Booking a monthly / quarterly service creates the subscription | `BookingService::create` |
| Freeze fee = price / days × 30% × days, packages 3/7/10, once, end early | `FreezeService` |
| Gym close freezes running subscriptions and extends them on re-open | `GymManagementService::setOpen` |
| Negotiation: accepted offer books at once, 3 attempts per service + day | `NegotiationService` |
| Feature works only when admin switch AND gym switch are on (`admin_locked`) | `GymRules::featureEnabled`, `GymManagementService::switches` |
| Signed QR payloads `godgy:booking:{id}:{hmac}` | `CodeGenerator::qrPayload / parseQr` |
| Idempotency-Key replay (24 h) on booking, reception confirm, request confirm, approve-cash | `Http/Middleware/Idempotency` |
| Owner account deletion moves the remaining balance to the platform | `AccountService::closeOwner` |
| Audit trail of sensitive operations | `AuditLogger` -> `audit_logs` |

### Booking flow

```
booked --reception check (QR/code)--> checked_in --reception confirm cash--> cash_confirmed
cash_confirmed --trainee approve-cash--> completed (commission deducted) --review--> is_reviewed
cash_confirmed --trainee dispute--> disputed          booked --cancel (free)--> cancelled
```

### Subscription resale flow

1. Seller lists at an asking price, capped by the app price (`remaining days / duration × paid price`).
2. Buyer may negotiate (server-owned threshold) and takes a one-time **trial pass**.
3. Gym confirms the buyer paid `price + buyer fee` (owner request of type `resale`).
4. Seller and buyer confirm in the app (`POST /market/listings/{id}/confirm`).
5. Subscription moves to the buyer; `seller fee + buyer fee` is deducted from the owner's package.

---

## 3. Mobile API (`/api/v1`)

The API implements `LARAVEL_API_CONTRACT.md` (paths, request names, envelopes, enums, status codes,
integer money, ISO dates, `Accept-Language: ar|en`). Run `php artisan route:list --path=api/v1` for the
full list. Feature tests in `tests/Feature/PlatformFlowTest.php` exercise it end to end.

Endpoints **added** on top of the contract (required by the operating specification):

| Method | Path | Why |
|---|---|---|
| POST | `/subscriptions/{id}/freeze/end` | "end freeze early" button, no refund |
| POST | `/market/listings/{id}/confirm` | seller and buyer confirm the resale (three-party confirmation) |
| GET | `/me/deletion-preview` | show subscriptions, bookings and owner balance before deleting the account |
| GET/POST | `/tickets`, `/tickets/{id}`, `/tickets/{id}/reply` | support tickets |

Decisions where the contract and the specification differ (the specification wins until the
owner decides otherwise in writing):

| Topic | Contract | Implemented |
|---|---|---|
| Commission rate | one `commission_rate_percent` | per service (admin catalog); `/app-configs` returns the day-pass rate in `commission_rate_percent` plus `commission_rates` per kind |
| When commission is deducted | at reception cash confirmation | after the trainee approves the amount (`approve-cash`) |
| Resale price | seller sets `asking_price` | seller sets it, capped by the app price; seller fee + buyer fee both apply |
| Freeze / renewal / resale cash | owner confirms | owner confirms (no trainee approval step exists in the contract for these) |
| `freeze_options[].fee` in `/app-configs` | fixed amount | `null` — it depends on the subscription price; use `freeze-quote` |
| Switch keys | `allow_negotiation, allow_resale, allow_offers, allow_walk_ins` | `allow_freeze, allow_negotiation, allow_resale, allow_offers` (no walk-ins in the specification) |

Staff accounts have no password: they sign in with `POST /auth/otp/send` + `/auth/otp/verify`.
Owners/trainees can use OTP sign-in only when the admin enables it.

## 4. Admin dashboard

Gym review & approval · Top-up requests approval · Owners' balances, movements and platform revenue ·
Service catalog with type, commission % and visibility switch · Top-up packages · Governorate switches ·
Marketing ads approval and user reports · Support tickets · Broadcast notifications · Settings
(OTP switch, subscription commissions, freeze and sale fees, feature switches, low-balance threshold,
marketing price, transfer numbers) · Audit log · Admins, roles and permissions (assistants with limited permissions).

Every dashboard route is protected by a Spatie permission (`{module}-{action}`), not only by hiding buttons.

---

## 5. Security

- Passwords hashed (bcrypt), API tokens via Sanctum, staff tokens revoked when disabled.
- Separate permissions per role (dashboard) and per gym staff role (API).
- Rate limiting on login, OTP and the whole API.
- No secret in the code: tokens and credentials only in `.env`.
- Balance changes use DB transactions with row locks; every movement is in `wallet_transactions`.
- Daily database backup: `php artisan app:backup-database` (gzip in `storage/app/backups`).
  Copy that folder to external storage (S3 / another server).

## 6. Production and scaling (target: 100k trainees, 5k gyms, 50k daily users)

`.env` on the server (on top of the keys above):

```dotenv
APP_ENV=production
APP_DEBUG=false          # true shows stack traces and secrets to anyone
LOG_LEVEL=warning
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
SESSION_SECURE_COOKIE=true  # dashboard cookie over HTTPS only
REDIS_CLIENT=phpredis    # faster than predis when the php-redis extension is installed
```

After every deploy:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize          # caches config, routes, events and views
php artisan queue:restart     # workers reload the new code
```

Queue worker, kept alive by Supervisor (`/etc/supervisor/conf.d/godgy-worker.conf`):

```ini
[program:godgy-worker]
command=php /path/to/project/artisan queue:work redis --sleep=1 --tries=3 --timeout=620 --max-time=3600
numprocs=2
autostart=true
autorestart=true
stopwaitsecs=630
user=www-data
redirect_stderr=true
stdout_logfile=/path/to/project/storage/logs/worker.log
```

`--timeout` stays above the longest job (`BroadcastNotification`, 600 s) and below the Redis queue
`retry_after` (660 s, `config/queue.php`). Add workers (`numprocs`) when the queue backs up.

PHP OPcache (`php.ini`), run PHP-FPM behind Nginx:

```ini
zend_extension=opcache
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0   ; production only: reload PHP-FPM on deploy
```

Notes:

- Indexes exist on every foreign key and on the hot filters (status, booking date, gym + status, ends_at).
- Settings are cached forever and flushed on save.
- `Notifier::send` queues `App\Jobs\SendUserNotification` after the DB transaction commits; the request
  never waits on Firebase. The Firebase client is built once per worker.
- The API is stateless (Sanctum tokens), so it scales horizontally behind a load balancer; keep uploads on S3
  (`FILESYSTEM_DISK=s3`) so every app server sees the same files.
- MySQL: start with one primary + one read replica; enable the slow query log and review it monthly.
- Gym search (`GymSearchService`) uses `LIKE '%q%'` and computes distance and the cheapest price per gym.
  Fine for a few thousand gyms; past that add a FULLTEXT index, a lat/lng bounding box and a stored `min_price`.
- Measure with a load test (k6 or similar) against the real server before launch.
