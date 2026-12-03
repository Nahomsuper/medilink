# MediLink — Hospital Appointment & Patient Management System

A complete, database-driven hospital management platform built with **Core PHP**, **MySQLi (prepared statements)**, **MySQL**, **Bootstrap 5**, **Chart.js** and **JavaScript**. No framework is used.

## Features

- Role-based access control: **Administrator**, **Doctor**, **Receptionist**, **Patient**
- Session authentication with bcrypt password hashing, CSRF tokens, login lockout and audit logs
- Full CRUD for doctors, patients, receptionists, departments, users, schedules, appointments, medical records, diagnoses and prescriptions
- Real appointment workflow: patient books → receptionist/doctor confirms → doctor consults → diagnosis + prescription → completed
- Double-booking prevention using doctor schedules + existing appointments, wrapped in transactions
- AJAX availability checker, search, filters, sorting and pagination on all listings
- Four role-specific dashboards with statistics from live database queries
- Reports & analytics with charts, notification centre, activity logs and system settings

## Installation (XAMPP)

1. Copy this folder to `C:\xampp\htdocs\medilink` (or any Apache document-root folder).
2. Start **Apache** and **MySQL** in XAMPP.
3. Open `http://localhost/phpmyadmin`, create/import `database/database.sql`.
   - Or from CLI: `mysql -u root < database/database.sql`
4. Seed demo data **once** by visiting `http://localhost/medilink/database/seed.php`.
   - This creates hashed demo accounts, departments, doctor schedules and sample appointments/records.
   - If users already exist, add `?force=1` (`http://localhost/medilink/database/seed.php?force=1`) to insert demo data anyway (duplicates may occur). Existing users are not removed.
   - CLI alternative: `php database/seed.php` or `php database/seed.php --force`.
5. **Existing databases:** apply the AI upgrade once — visit `http://localhost/medilink/database/ai_upgrade.php` or run `php database/ai_upgrade.php`. Fresh installs from `database/database.sql` already include these tables. Safe to run multiple times.
6. Open `http://localhost/medilink/` and sign in.

If your MySQL credentials differ, edit `config/database.php` (`DB_USER`, `DB_PASS`, `DB_NAME`).

### Linux (XAMPP for Linux / `/opt/lampp`)

- Folder lives at `/opt/lampp/htdocs/medilink`; open `http://localhost/medilink/`.
- The PHP CLI is **`/opt/lampp/bin/php`** (not always on `PATH`), e.g. `/opt/lampp/bin/php database/ai_upgrade.php`.
- MySQL is MariaDB (`/opt/lampp/sbin/mariadbd`); CLI is `/opt/lampp/bin/mysql -u root`. Default `DB_USER=root`, `DB_PASS=''` in `config/database.php`.
- If file permissions block writes (session files, logs, uploads) or you must edit files under `/opt/lampp`, use `sudo` and make the app folder readable by the web-server user `daemon`. **Do not** put your sudo password, the Gemini API key, or DB passwords in any file inside this project or commit them.
- `.htaccess` rules require `mod_rewrite`. Web-readable exposure of `config/`, `includes/`, `database/*.sql` is blocked; only `database/seed.php` and `database/ai_upgrade.php` are reachable over HTTP inside `database/`.

## Demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@medilink.com` | `Admin@123` |
| Doctor | `doctor@medilink.com` | `Doctor@123` |
| Receptionist | `reception@medilink.com` | `Reception@123` |
| Patient | `patient@medilink.com` | `Patient@123` |

**Run `database/seed.php` once after importing the SQL file.** (Keep on SQL/seed; not shown on the login page.)

After seeding, every demo role can open **Ask MediLink AI** (sidebar) at `http://localhost/medilink/ai/chat.php`. The seeder also creates extra doctors/receptionists/patients (e.g. `james@medilink.com`, `emily@medilink.com`, `lily@medilink.com`, `anna@medilink.com`, `ben@medilink.com`, `carla@medilink.com`, all `Doctor@123` / `Reception@123` / `Patient@123` by role).

Change these passwords before any real use. The seeder stores only `password_hash()` values.

## Project structure

```
medilink/
├── index.php, login.php, register.php, logout.php, profile.php, notifications.php
├── config/database.php              DB connection + prepared-statement helpers
├── includes/                        auth, helpers, header, navbar, sidebar, footer
├── admin/                           dashboard + all management modules
├── doctor/                          dashboard, appointments, consultation, records, etc.
├── receptionist/                    dashboard, patients, appointments, availability
├── patient/                         dashboard, doctors, booking, records, prescriptions
├── ajax/slots.php                   AJAX availability endpoint
├── ai/chat.php + ajax/chat.php      MediLink AI assistant (Gemini)
├── assets/css/style.css             UI design system
├── assets/js/app.js                 sidebar, confirmation and slot interactions
├── database/database.sql            schema + default settings
├── database/seed.php                secure demo-data seeder
├── database/ai_upgrade.php          one-time AI schema upgrade
└── README.md
```

## Security notes

- All user input is validated server-side and escaped with `htmlspecialchars()` on output.
- Every database query uses MySQLi prepared statements.
- Passwords are hashed with `password_hash()` and checked with `password_verify()`.
- CSRF tokens are required on every state-changing form.
- Sessions use HttpOnly cookies, strict mode and SameSite=Lax; ID is regenerated on login.
- Five failed logins lock the account for 15 minutes.
- Patients can only view their own appointments, records and prescriptions; doctors can only consult their own assigned patients.
- Sensitive files (`config/`, `includes/`, `database/*.sql`, `info.txt`, `README.md`) are blocked from direct web access; only `database/seed.php` and `database/ai_upgrade.php` remain web-runnable setup scripts.
- Secrets (Gemini API key, DB password, sudo password) live in `config/*.php`, never in web-readable files, logs, or version control; `config/` is denied over HTTP. **Remove `?force=1` seeding on any production install.**

## Troubleshooting

- **Database connection error** — start MySQL, confirm credentials in `config/database.php`, and import the SQL file.
- **Empty dashboards** — run `database/seed.php` once for demo content.
- **No bookable time slots** — add weekly availability under *Admin → Doctor Schedules* or *Doctor → My Schedule*.
- **Blank page / 500** — enable PHP error reporting in `php.ini`, check `/opt/lampp/logs/php_error_log` (Linux XAMPP) or `xampp/php/logs`, and Apache `error_log`.
- **PHP CLI not found on Linux** — use `/opt/lampp/bin/php`.
- **Permission denied on Linux** — run file/CLI operations with `sudo`, and make `/opt/lampp/htdocs/medilink` readable by `daemon`; check `sudo` with `sudo -v`. Never store your sudo password in project files.

## AI Assistant (MediLink AI)

An AI chat is available to every role from the sidebar (**Ask MediLink AI**). It uses the Google Gemini API through PHP cURL.

- **Patient:** explains their own diagnoses, records, prescriptions and appointments with links to the exact page; general first-aid advice with emergency warnings; can book an appointment by chat.
- **Receptionist:** looks up patients by name or date, summarizes appointments, checks availability and books visits.
- **Doctor:** reviews their appointments and records, and can create a clinic session by chat (title, purpose, date, time, capacity) or from *Clinic Sessions*.
- **Admin:** live hospital status, counts, departments and activity, with links to the right admin page.

### API key

The Gemini key is stored in config/ai.php as GEMINI_API_KEY. It is never sent to JavaScript or printed in responses. The key was removed from info.txt because that file is web-readable; .htaccess blocks `config/`, `includes/` and `database/` (with named exceptions for the two setup scripts).

To use a different key, edit config/ai.php. The primary model is gemini-3.5-flash, with automatic fallback to gemini-3.5-flash-lite when the primary is overloaded. Change GEMINI_MODEL and GEMINI_FALLBACK_MODEL there if needed.

### Database upgrade

Existing installations must apply the AI upgrade once:

- Visit http://localhost/medilink/database/ai_upgrade.php, or
- Run `php database/ai_upgrade.php` (Linux XAMPP: `/opt/lampp/bin/php database/ai_upgrade.php`).

This adds `ai_conversations`, `ai_messages`, `clinic_sessions` and `appointments.session_id`. Fresh installs already include these in database/database.sql.

If chat shows a connection error, confirm PHP cURL is enabled and that Apache can reach generativelanguage.googleapis.com.

---

## Fix applied (MediLink AI 500 + `database/seed.php` 403 on Linux)

### Symptom

- **MediLink AI shows HTTP 500** ("something went wrong"), even though it worked on Windows XAMPP.
- **`http://localhost/medilink/database/seed.php` returns HTTP 403** (and no demo users are created).

### Root causes (found in `/opt/lampp/logs/php_error_log` + `.htaccess`)

1. **Missing AI schema.** `includes/ai.php` and `ai/chat.php` query `ai_conversations` / `ai_messages`, and appointments use `appointments.session_id` + `clinic_sessions`, but this Linux database (created before the AI upgrade, or from a trimmed schema) did not contain them. With `mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT)` in `config/database.php`, the uncaught `mysqli_sql_exception: Table 'medilink_db.ai_conversations' doesn't exist` at `ai/chat.php` becomes **HTTP 500**. On Windows it worked because `database/ai_upgrade.php` (or a full `database/database.sql` re-import) had been applied there.
2. **`.htaccess` blocked `database/`.** The rule `RewriteRule ^(config|includes|database)/ - [F,L]` returned **403 Forbidden** for *every* file under `database/`, including `seed.php`, contradicting the documented "run `database/seed.php` in a browser" instruction. On Windows XAMPP `mod_rewrite` is often disabled, so the `<IfModule mod_rewrite.c>` rule silently did nothing; on this Linux XAMPP `mod_rewrite` is enabled, so the block takes effect. (A prior hit on `/medilink/seed.php`, note the missing `database/`, also 404'd; the correct path is `/medilink/database/seed.php`.)
3. **Seeder refuses non-empty DB.** With any existing user, `database/seed.php` stops with *"Database already contains users. Nothing was changed."* Use `?force=1` / `--force`. On CLI, `$_GET` is always empty, so the Linux `php database/seed.php` form could not request force; `--force` support was added.
4. **Linux CLI differences.** `php` is not on `PATH`; use `/opt/lampp/bin/php`. XAMPP runs as `daemon`; root-only file permissions or session/log directories can also cause 500s — fix ownership with `sudo`. These are environment differences vs Windows XAMPP, not application-code changes.
5. **`php.ini` cURL/OpenSSL.** MediLink AI needs `php_curl` + `openssl`. This XAMPP has `curl`, `openssl`, `mbstring`, `mysqli`, `json` enabled (`/opt/lampp/bin/php -m`). On Windows XAMPP enable `extension=curl` in `xampp/php/php.ini`. Without cURL, `geminiGenerate()` returns a graceful error (not 500); without network access to `generativelanguage.googleapis.com`, the chat shows a connection error.

### Fix applied in this repo

- **`.htaccess`** — keep `config/`, `includes/` and `database/` blocked, but allow exactly `database/seed.php` and `database/ai_upgrade.php` over HTTP:

  ```apache
  RewriteRule ^(config|includes)/ - [F,L]
  RewriteRule ^database/(seed|ai_upgrade)\.php$ - [L]
  RewriteRule ^database/ - [F,L]
  ```

  `database/database.sql`, `info.txt`, `README.md`, `config/*`, `includes/*` remain **403**.
- **Applied the AI schema** by running `/opt/lampp/bin/php database/ai_upgrade.php` (equivalent to visiting `http://localhost/medilink/database/ai_upgrade.php`). Adds `ai_conversations`, `ai_messages`, `clinic_sessions`, `appointments.session_id` (+ `fk_apt_session`). Safe to re-run. No application-code change needed; on Windows run `php database/ai_upgrade.php`.
- **Seeded demo users** by visiting `http://localhost/medilink/database/seed.php?force=1` (existing `nahsupit@gmail.com` user is left intact; nothing else was changed for it). Demo accounts + **Ask MediLink AI** verified working for all four roles (`admin`, `doctor`, `receptionist`, `patient`); a live test chat returned a Gemini answer with seeded data. **HTTP 500 → 200; HTTP 403 → 200.**
- **`database/seed.php`** — added `--force` / `force=1` CLI support alongside existing `?force=1`.
- **`.htaccess` line in `README` security notes** — documented the two-script exception.

### Re-apply on any Linux machine

```bash
sudo /opt/lampp/bin/php /opt/lampp/htdocs/medilink/database/ai_upgrade.php
# then seed once (drops nothing; inserts demo users/data; existing users are not removed).
# On an already-seeded DB add --force (re-inserts demo rows; duplicates roll back safely):
sudo -u daemon /opt/lampp/bin/php /opt/lampp/htdocs/medilink/database/seed.php [--force]
# or via web after the .htaccess fix:
#   http://localhost/medilink/database/seed.php?force=1
```

Then log in at `http://localhost/medilink/login.php` with a demo account above and open **Ask MediLink AI**.

### What was NOT changed

- No Gemini model/key values changed (`config/ai.php` untouched; key not exposed).
- `database/database.sql` untouched (fresh installs already have AI tables); `database/ai_upgrade.sql` untouched.
- No authentication, CSRF, role, or data-validation logic weakened; `database/` stays blocked except the two named setup scripts. **Note:** `seed.php?force=1` is unauthenticated by design for local setup — remove/block it on any non-local deployment. Your **sudo password is not stored** here; `sudo` reads it interactively.

---

## UI fix + fresh restyle

- **Bug:** clicking **Reports & Analytics** (or any admin `*/index.php` page) made the whole sidebar go purple. Cause in `includes/sidebar.php`: active state used `basename($_SERVER['SCRIPT_NAME']) === basename($item['path'])`, and `basename('admin/reports/index.php') === basename('admin/doctors/index.php') === 'index.php'`, so every `*/index.php` admin link got `.active` (the purple gradient). **Fix:** match the full app path against `BASE_URL`-stripped `SCRIPT_NAME`, so exactly one item is active.
- **Design:** `assets/css/style.css` rewritten as a clean, modern, minimal system — light neutral background, single blue accent, flat buttons, subtle 1px borders + light shadows, no gradients, no glassmorphism, no glow, no purple, system font, simple hover/focus states. **Sidebar** uses a dark-navy `--ml-sidebar-bg` (`#0F172A`) with light text + accent active state (`--ml-sidebar-bg` is one variable to recolor it). **All existing class names and Bootstrap 5 structure are preserved**, so no PHP/markup changes are needed. Purple semantic class `stat-icon purple` is mapped to the accent; no purple color remains. `.nav-link-item.active` is now a soft accent, not a purple fill. No build step; works on Windows or Linux XAMPP.

---

## Landing page + login redesign

- **`index.html`** (new) — standalone, non-AI-slop landing page at `/medilink/`. XAMPP `DirectoryIndex` lists `index.html` before `index.php`, so `http://localhost/medilink/` serves it (`/medilink/index.php` still works and redirects to login/app). Clean modern markup + Bootstrap 5 + `assets/css/style.css`, no build, no external fonts. Defines the project, features, roles, tech stack; **About Us** lists developers **Nahom Fikre, Natnael Getu, Degafeneh Alemu, Natnael Jonathan**; links to `login.php` / `register.php`. Simple inline-SVG art, no gradients/glass/purple.
- **Login (`login.php`)** — simplified two-column auth shell: minimal form + **art panel** with a hand-drawn inline SVG illustration, dark-navy accent sidebar, no slop. Single-column on small screens. `.auth-shell/.auth-panel/.auth-form-side/.auth-art` styles added; `.auth-panel` no longer hidden. (`register.php` shares the shell.)
- **Cleanup** — removed external Google Fonts; `<meta name="theme-color">` now `#2563EB`; no `#4F46E5`/purple anywhere.

---

## Logo + button fix

- **Project logo:** the source `medilink.jpg` (596×842, white bg, dark-blue **"MediLink"** wordmark, OCR-verified) was **cropped** to its content bounds and **copied into the project** as **`assets/images/medilink-logo.png`** (nothing is read from `~/Documents` at runtime; safe to zip the whole `medilink/` folder). Used as the **sidebar brand**, **landing-page brand**, **login art-panel brand**, and **favicon** (`rel="icon"`). Crop box `(30,162)-(541,560)` → 511×398; logo is shown on a small white chip for contrast on the dark-navy sidebar. Replace `assets/images/medilink-logo.png` to swap the logo.
- **Create-account button:** homepage **Create account** / **Create patient account** were `.btn-outline-secondary` (grey); now **`.btn-primary`** (solid accent, white text, `.btn-primary{color:#fff}` + `:hover`), and `.btn-outline-secondary` contrast was kept readable for the rest of the app. (**Note:** this model can't visually inspect images; the source image was processed with OCR + auto-crop and re-OCR'd to confirm "MediLink" remains. Verify the crop visually.)

---

## Landing nav fix

- **Create-account text white:** `.landing-nav .nav-links a { color: var(--ml-muted) }` (specificity 0,1,1) was overriding `.btn-primary{color:#fff}` on the nav button, rendering it grey. Added `.landing-nav .nav-links a.btn-primary { color:#fff; background:var(--ml-primary); border-color:var(--ml-primary); }` + `:hover` (→`--ml-primary-dark`), which wins on specificity. (Same fix applies to the homepage CTAs already made `.btn-primary`.)
- **Nav logo zoom:** landing `.brand-logo` height **34px→44px** (`max-width` 170→190, `height="44"`); nav `.container` has room. (Only the landing nav; app sidebar logo unchanged.)

---

## Project-contained assets + login background + Back

- **Logo is inside the project.** `assets/images/medilink-logo.png` (and no runtime dependency on `~/Documents`); all references (`url('assets/images/medilink-logo.png')`, `<img src="assets/images/medilink-logo.png">`, favicon `rel="icon"`) are project-relative, so zipping `medilink/` keeps the logo. Original source `medilink.jpg` is not required.
- **Login background.** Downloaded `medilinkbackground.jpeg` (612×281) **moved into the project** at `assets/images/medilink-background.jpeg`. Login-only scope: `public-header.php` now supports `$bodyClass`; `login.php` sets `$bodyClass='auth-login'`. CSS `.auth-body.auth-login { background-image: url('../images/medilink-background.jpeg'); background-size: cover; background-position:center; background-repeat:no-repeat; background-attachment:fixed; }`. The `.auth-shell` card stays opaque/readable. (`register.php` unaffected.) Asset served 200.
- **Back button.** Login `.auth-form-side` adds `<a class="btn btn-outline-secondary btn-sm" href=".../index.html"><i class="bi bi-arrow-left"></i>Back</a>` → returns to the **landing page** (`index.html`, also `/medilink/`). **Note:** this model can't visually inspect images; verify logo crop + background appearance after unzipping.
