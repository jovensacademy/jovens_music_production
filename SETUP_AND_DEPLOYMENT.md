# Jovens Academy — Music Production Enquiry & Course Application System

Core PHP 8.2+ / MySQL (MariaDB) / PDO application for the Jovens Academy website:
public homepage, free masterclass registration, course application, geolocation/timezone
autofill, Google Sheets sync, and an admin panel.

## 1. What is included

| Path | Purpose |
|---|---|
| `index.php` | Homepage (root `/`) — the complete original landing page, unchanged, wrapped in the shared header/footer. |
| `includes/header.php`, `includes/footer.php` | Shared header/footer used by the homepage, both forms, thank-you pages and admin login. |
| `music/masterclass-register.php` | Masterclass registration form (India / USA / Canada sessions, geolocation autofill). |
| `music/course-application.php` | Course application form. |
| `music/thank-you-masterclass.php`, `music/thank-you-course.php` | Session-token protected thank-you pages. |
| `api/location.php` | `?action=reverse&lat=..&lng=..&tz=..` and `?action=ip`. |
| `api/masterclass-list.php` | Active upcoming sessions grouped by country. |
| `api/masterclass-submit.php`, `api/course-submit.php` | Validated submissions (JSON for fetch, 303 redirect for plain posts). |
| `admin/` | Login, dashboard, masterclass enquiries, course applications, masterclasses, country schedules (India/USA/Canada tabs), settings + Sheets sync logs/retry. |
| `database/schema.sql`, `database/seed.php` | Schema + idempotent seeder. |
| `router.php` | Router for PHP's built-in development server (blocks `.env` and internals; the built-in server ignores `.htaccess`). |
| `.htaccess` | Apache configuration (DirectoryIndex, blocked files/directories, security headers). |

## 2. Requirements

- PHP **8.2+** with `pdo_mysql`, `curl`, `openssl`, `mbstring`, `json`.
- MySQL 8 or MariaDB 10.4+.
- Apache with `.htaccess` enabled (or Nginx with equivalent deny rules), HTTPS in production.
- Composer dependencies are already vendored in `vendor/`; run `composer install` only if you remove them.

## 3. Local setup

1. Start MySQL (for XAMPP: start MySQL from the XAMPP Control Panel, or run
   `C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini`).
2. Copy `.env.example` to `.env` if needed and set the database credentials. The local
   `.env` in this workspace uses the XAMPP defaults: host `127.0.0.1`, user `root`,
   empty password, database `music_production_ja`.
3. Seed the database (applies the schema, countries, states, capitals, active future
   masterclass sessions for India/USA/Canada and the admin user from `.env`):
   ```powershell
   php database/seed.php
   ```
   The seeder only adds sample sessions when no active upcoming session exists, so it is
   safe to re-run. It always refreshes the admin user from `ADMIN_USERNAME` /
   `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env`.
4. Start the development server **from the project root** using the router:
   ```powershell
   php -S 127.0.0.1:8000 router.php
   ```
   Do not use a plain `php -S` without the router in a shared environment: the built-in
   server ignores `.htaccess` and would expose `.env` and `database/schema.sql`.
5. Open <http://127.0.0.1:8000/>.

## 4. URLs

| URL | Description |
|---|---|
| `http://127.0.0.1:8000/` | Homepage (`index.php`) |
| `http://127.0.0.1:8000/music/masterclass-register.php` | Masterclass registration |
| `http://127.0.0.1:8000/music/course-application.php` | Course application |
| `http://127.0.0.1:8000/api/masterclass-list.php` | Upcoming sessions JSON |
| `http://127.0.0.1:8000/api/location.php?action=reverse&lat=..&lng=..&tz=..` | Reverse geocoding |
| `http://127.0.0.1:8000/api/location.php?action=ip` | IP geolocation (empty for private/local IPs) |
| `http://127.0.0.1:8000/admin/login.php` | Admin login |
| `http://127.0.0.1:8000/admin/dashboard.php` | Admin dashboard |
| `http://127.0.0.1:8000/admin/enquiries.php` | Masterclass enquiries |
| `http://127.0.0.1:8000/admin/applications.php` | Course applications |
| `http://127.0.0.1:8000/admin/masterclasses.php` | All masterclasses (India/USA/Canada sections) |
| `http://127.0.0.1:8000/admin/country-schedules.php?tab=India` | Country schedule tabs |
| `http://127.0.0.1:8000/admin/settings.php` | Profile/password, system health, Google Sheets sync logs & retry |

## 5. Admin login

The admin account is created from `.env`. Local development credentials in this workspace:

- **URL:** `/admin/login.php`
- **Username:** `admin`
- **Email:** `admin@jovensacademy.com`
- **Password:** `JovensAdmin@2026`

Change the password from **Admin → Settings → Change password** (or replace
`ADMIN_PASSWORD` in `.env` and re-run `php database/seed.php`) before going live.
Login is protected by CSRF, per-IP/account brute-force lockout (`LOGIN_MAX_ATTEMPTS`,
`LOGIN_LOCKOUT_MINUTES`) and session regeneration on success.

## 6. Geolocation, timezone and masterclass behaviour

- **Immediately on page load** the browser timezone is detected with `Intl` and the
  Timezone dropdown is set; the "detecting…" placeholders no longer exist.
- Browser geolocation is requested on `DOMContentLoaded` (non-blocking). If the visitor
  denies or the browser cannot locate them, the IP endpoint is tried; if that is empty
  (for example `127.0.0.1` / `::1`), the country is inferred from the browser timezone
  (`Asia/Kolkata` → India, US zones → USA, Canadian zones → Canada).
- Reverse geocoding (`api/location.php?action=reverse`) is server-side cURL with provider
  fallback: the configured `GEOCODING_PROVIDER` first, then Nominatim, then optional
  OpenCage/Google when their keys are set. Nominatim uses
  `NOMINATIM_USER_AGENT="JovensAcademy/1.0"` and a 5-second timeout by default.
  Successful results are cached in `location_cache`.
- If every provider fails or rate-limits, the API returns HTTP 200 with a valid
  **partial** result inferred from the timezone (`fallback: true`, `partial: true`,
  country + timezone, empty state/city/pincode). The visitor never sees an error-style
  message; they simply complete the remaining address fields.
- Private/local IPs return an empty, successful JSON result (`empty: true`) so the
  browser timezone is used.
- Changing **Country** updates the phone code (+91 / +1), state list, timezone options,
  masterclass session list and the left-panel "Your time" display immediately.
- `location_source` stores `gps` when coordinates were captured, `ip` when autofilled
  from network geolocation, or `manual` otherwise. Even when reverse geocoding falls
  back to the timezone, captured coordinates remain `gps`.
- Upcoming sessions are filtered on the exact UTC start instant (not just the date) and
  returned grouped by country with `id`, `country_code`, `country`, `region`, `title`,
  `session_date`, `start_time`, `timezone`, `starts_at_utc`, display strings and
  `sort_order`. The registration form is a styled radio list with local-time hints.

Relevant `.env` settings:

```
GEOCODING_PROVIDER=nominatim            # nominatim | opencage | google
NOMINATIM_USER_AGENT="JovensAcademy/1.0"
NOMINATIM_BASE_URL=https://nominatim.openstreetmap.org
OPENCAGE_API_KEY=                       # optional
GOOGLE_MAPS_API_KEY=                    # optional
IP_LOOKUP_PROVIDER=ipwhois              # ipwhois | ipapi | ip-api
LOCATION_HTTP_TIMEOUT=5
```

## 7. Google Sheets sync

> **Why creating a Google Sheet alone is not enough:** A Google Sheet has no public,
> unauthenticated REST endpoint that PHP can write to directly. To let your PHP backend
> append rows automatically, you must connect **either** a **Google Apps Script Web App
> webhook** (Option A — recommended, takes 2 minutes, no Google Cloud project or Composer
> SDK required) **or** a Google Cloud Service Account key (Option B).

### Option A (Recommended): Google Apps Script Web App Webhook

1. Create or open your Google Sheet in Google Drive.
2. Click **Extensions → Apps Script**.
3. Replace the default `Code.gs` with [`tools/google-sheets-webhook.gs`](tools/google-sheets-webhook.gs) and click **Save** (`Ctrl+S`).
   - *(Optional)* Set `const WEBHOOK_SECRET = 'your-secret';` at the top of the script to require a shared secret.
4. Click **Deploy → New deployment**:
   - **Select type:** `Web app`
   - **Execute as:** `Me`
   - **Who has access:** `Anyone` *(required so server-to-server cURL requests do not hit a Google sign-in screen)*
5. Authorize the script when prompted and copy the **`/exec` Web App URL**.
6. Paste the URL (and optional secret) into `.env`:
   ```env
   GOOGLE_SHEET_WEBHOOK_URL=https://script.google.com/macros/s/YOUR_DEPLOYMENT_ID/exec
   GOOGLE_SHEET_WEBHOOK_SECRET=
   GOOGLE_SHEET_WEBHOOK_TIMEOUT=5
   ```
7. On the first submission, the script automatically creates two separate tabs with bold, frozen headers if they do not exist yet:
   - **`Masterclass`** — `ID`, `Full Name`, `Email`, `Phone`, `Country`, `State`, `City`, `Pincode`, `Specialization`, `Selected Masterclass`, `Timezone`, `Created At (UTC)`
   - **`Course Applications`** — `ID`, `Full Name`, `Email`, `Phone`, `Date of Birth`, `Country`, `Specialization`, `Course Opted For`, `Created At (UTC)`

### Option B (Alternative): Google Sheets API v4 Service Account

If `GOOGLE_SHEET_WEBHOOK_URL` is left blank, `GoogleSheetsService` can also sync using a
Google Cloud service-account JSON key stored **outside the web root**:

- Set `GOOGLE_SHEET_ID` and `GOOGLE_SERVICE_ACCOUNT_JSON_PATH` in `.env`, share the spreadsheet with the service account `client_email` as **Editor**, and create tabs matching `GOOGLE_SHEET_MASTERCLASS_TAB` and `GOOGLE_SHEET_COURSE_TAB`.

### Sync & Retry Behaviour

- Every submission is committed to MySQL **first**. Sync then runs via cURL with a short timeout (`5s` default); an empty `.env` URL or unreachable Google endpoint **never** loses the lead or blocks the thank-you redirect.
- When `GOOGLE_SHEET_WEBHOOK_URL` is empty, sync is skipped in `0ms` and records stay `pending` in MySQL so they can be pushed later in one click from **Admin → Settings → Google Sheets sync logs** (`Retry all failed`) once the webhook URL is configured.
- Each live webhook/API attempt updates `google_sheet_sync_status` (`success` / `failed`) and writes an audit entry in `google_sheet_sync_logs`.
- Both the PHP service and the Apps Script check the record `ID` to prevent duplicate rows on retries.

## 8. Security checklist (implemented)

- PDO prepared statements everywhere; server-side validation mirrors and overrides the
  client-side checks.
- Per-session CSRF tokens on every public and admin POST (constant-time comparison).
- Honeypot field on both public forms.
- Per-IP sliding-window rate limits for submissions and location lookups
  (`rate_limits` table); brute-force login lockout (`login_attempts` table).
- Session cookies: `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS/production,
  `use_strict_mode`, `use_only_cookies`; session ID regenerated on login.
- Security headers from `config/bootstrap.php`: CSP, `X-Content-Type-Options`,
  `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` (geolocation self-only), HSTS
  on HTTPS.
- Errors are logged to `logs/app.log`, never displayed (`display_errors=0`).
- `.env`, `config/`, `includes/`, `services/`, `database/`, `logs/`, `tools/` and docs are
  denied by `.htaccess` (Apache) and `router.php` (built-in dev server).
- Thank-you pages require the one-time session token created by a successful submit;
  direct access redirects to the matching form.
- CSV exports neutralise spreadsheet formula injection.

## 9. Production deployment (Apache)

1. Point the virtual host `DocumentRoot` at this project directory and allow `.htaccess`
   (`AllowOverride All`). For Nginx, deny dotfiles and the internal directories listed
   above and route PHP through `php-fpm`.
2. Serve HTTPS only. Set `APP_ENV=production`, `APP_DEBUG=false`,
   `APP_URL=https://yourdomain.com`, and a strong `SESSION_NAME`.
3. Use a dedicated least-privilege MySQL user for the database (SELECT/INSERT/UPDATE/
   DELETE on `music_production_ja` only) rather than `root`; update `DB_*` in `.env`.
4. Change the admin password (Settings or `.env` + re-run the seeder).
5. Configure the Google service-account key outside the web root and set the sheet env
   values.
6. Ensure `logs/` is writable by the web server user.
7. Run `php database/seed.php` only as a CLI user with access to `.env`; it is not
   web-accessible.
8. Create real upcoming sessions for all three countries in **Admin → Masterclasses**
   (or keep the seeded future sessions). Past sessions are hidden automatically.

## 10. Verification commands

```powershell
# Lint every PHP file
Get-ChildItem -Recurse -Filter *.php | Where-Object { $_.FullName -notmatch '\\vendor\\' } |
  ForEach-Object { php -l $_.FullName }

# Check the database state
mysql -uroot music_production_ja -e "SELECT id,country_code,session_date,start_time,timezone,is_active FROM masterclass_sessions ORDER BY session_date;"

# API smoke checks
curl.exe -s http://127.0.0.1:8000/api/masterclass-list.php
curl.exe -s "http://127.0.0.1:8000/api/location.php?action=reverse&lat=19.0760&lng=72.8777&tz=Asia/Kolkata"
curl.exe -s "http://127.0.0.1:8000/api/location.php?action=ip"
```

Note: the local PHP build may print `Module "openssl" is already loaded` at startup; that
is a local `php.ini` duplicate-extension warning, not an application error.
