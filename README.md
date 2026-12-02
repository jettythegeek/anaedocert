# GLAD Solar & CCTV Academy — Certificate Verification & Issuance Portal

Official certificate generation, cohort management, and QR/number verification portal for **GLAD Solar & CCTV Academy** (*A Vocational Arm of ANAEDO UNIVERSAL SOLUTIONS LTD.*).

## Features
- **Public Verification Portal (`index.php`, `verify.php`, `/v/{CERT_NO}`)**
  - Look up any certificate by Certificate / Registration Number (e.g. `GSUM/00019/2026`, `GSNNE/00020/2026`, `GSOW/00020/2026`).
  - Built-in **Scan QR Code** modal supporting live mobile/desktop camera scanning AND QR image upload fallback.
  - Instant verification badge (`Active` / `Revoked` / `Not Found`) with full graduate details and high-resolution certificate preview.
- **Admin Portal (`admin/`)**
  - **Dashboard:** KPI metrics, recent cohorts with 1-click ZIP/PDF downloads, and recent certificates.
  - **Courses & Study Centers CRUD:** Manage programs and centers (`GSUM` Umuahia, `GSNNE` Nnewi, `GSOW` Owerri) with configurable sequence counters.
  - **Single Certificate Issuance (`admin/issue.php`):** Auto-generates approved registration/certificate numbers, supports custom training duration (`two (2) weeks` up to `one (1) year` or custom), award date, and optional cohort assignment.
  - **Bulk Excel Issuance (`admin/bulk-upload.php`):**
    1. Download the styled Excel template (`Student Name`, `Course`, `Study Center`, optional `Certificate No`).
    2. Upload `.xlsx` / `.xls` / `.csv` → preview every row; unrecognized courses or study centers are automatically flagged for inline correction before issuance.
    3. Choose **Cohort** (create new or attach existing), **Training Duration**, and **Award Date**, then issue the entire batch in one click.
    4. Immediately download all cohort certificates as **PDF ZIP**, **PNG ZIP**, or a **Combined Print-Ready Multi-Page PDF**.
  - **Certificates Manager (`admin/certificates.php`):** Search, filter, **Download by Cohort**, bulk select & download, preview, edit, revoke/reinstate, or delete.

---

## Local Development Setup (Laragon / XAMPP / PHP 8.1+)
1. Install PHP dependencies:
   ```bash
   composer install
   ```
2. Copy `.env.example` to `.env` and configure your local MySQL credentials (`DB_DATABASE=anaedocert`).
3. Run the database initializer (creates database, tables, starter courses, study centers, and default admin):
   ```bash
   php database/setup.php
   ```
4. Default Admin Login:
   - **Email:** `admin@anaedogroup.net`
   - **Password:** `GladAdmin@2026` *(change immediately in **Admin → Settings** after first login!)*

---

## Deploying to Hostinger hPanel
1. Upload the project files into `public_html` (or your subdomain's document root, e.g. `verify.anaedogroup.net`).
2. Ensure the `vendor/` folder is uploaded (or run `composer install --no-dev --optimize-autoloader` via Hostinger SSH if available on your plan).
3. In **Hostinger hPanel → Databases → MySQL Databases**, create a new database and user, then import:
   - `database/schema.sql`
   - `database/seed.sql`
4. Create an admin user row in `admins` (or run `php database/setup.php` once via SSH, or insert a `password_hash()` bcrypt hash via phpMyAdmin).
5. Copy `.env.example` to `.env` and fill in your Hostinger `APP_URL`, `DB_HOST=localhost`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` (`APP_DEBUG=false`).
6. Ensure `storage/certificates/` and `storage/tmp/` are writable (`755`).
7. Log into `/admin/login.php`, go to **Settings**, set **Public Portal Base URL** to your live domain (e.g. `https://verify.anaedogroup.net`) so QR codes point to the live verification URL, and update your admin password.
