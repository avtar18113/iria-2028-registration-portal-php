# IRIA 2028 — Delegate Registration

Online registration for IRIA 2028, the 80th Annual Conference (3–6 Feb 2028, Ravindra Bhawan, Bhopal): an **Indian form (INR)** and an
**International form (USD)**, IRIA membership verification, coupons, accompanying
persons, Razorpay payment, confirmation email, status page and printable receipt.

PHP 8.1+ · MySQL 5.7+ / MariaDB · Tailwind CSS (prebuilt) · Razorpay · PHPMailer (server copy)

---

## Quick start (XAMPP)

1. Copy the project to `E:\xampp\htdocs\2028\app.iria2028.com`
2. phpMyAdmin → create database `iria2028` (utf8mb4_unicode_ci) → select it → **Import**
   `sql/iria_registration_schema.sql` (tables `registration`, `member_details`, `payment_logs`)
3. Localhost only: import `sql/sample_members_for_testing.sql` and `sql/complementary_person_allow.sql`
   (test Past President: `pastpresident@example.com`)
4. `copy config.sample.php config.php` and fill in DB, `$regPath`, Razorpay **test** keys, SMTP,
   `PHPMAILER_PATH`
5. Open `http://localhost/2028/app.iria2028.com/`

Test members: `IRIA/1001` (member) · `IRIA/PLM/2001` (provisional life) · `IRIA/EM/3001` (emeritus, free)
Razorpay test card: `4111 1111 1111 1111`, any future expiry, any CVV.

## Going live

1. Import `sql/iria_registration_schema.sql` (not the sample members) and your real member list into `member_details`.
2. `config.php`: live DB, `$regPath = 'https://app.iria2028.com'`, **live** Razorpay keys, `SHOW_ERRORS = false`,
   `TAILWIND_CDN = false`.
3. Razorpay → Webhooks → `https://app.iria2028.com/controler/razorpay-webhook.php`,
   events `payment.captured` + `order.paid`, secret = `RAZORPAY_WEBHOOK_SECRET`. Payment capture: **Automatic**.

## Registration slabs (`slab.php`)

Edit **only** `$REG_SLABS` in `slab.php`. Dates are inclusive; the first matching slab is used.
After the last slab ends, the forms redirect to the closed page.

> **The dates below are placeholders — update them before going live.**

| Slab | From | To |
|---|---|---|
| Early Bird | — | 30 Jun 2027 |
| Discounted | 01 Jul 2027 | 30 Sep 2027 |
| Regular | 01 Oct 2027 | 30 Nov 2027 |
| Late | 01 Dec 2027 | 31 Jan 2028 |
| Spot | 01 Feb 2028 | 06 Feb 2028 |

**Indian (INR, + 18% GST)**

| Category | Early Bird | Discounted | Regular | Late | Spot |
|---|---|---|---|---|---|
| IRIA Members | 9,000 | 10,500 | 11,500 | 13,000 | 20,000 |
| Provisional Life Members | 8,000 | 9,000 | 10,000 | 11,000 | 15,000 |
| Non-Member Radiologist / Resident | 10,000 | 11,500 | 13,000 | 15,000 | 20,000 |
| Accompanying Person | 7,500 | 8,000 | 9,000 | 10,000 | 15,000 |
| Trade | 10,000 | 11,500 | 13,000 | 15,000 | 20,000 |
| Emeritus Member | Complimentary | | | | |

**International (USD, + 18% GST, charged in INR at `$dollar_to_inr` = 97)**

| Category | Early Bird | Discounted | Regular | Late | Spot |
|---|---|---|---|---|---|
| Radiologist | 300 | 350 | 400 | 450 | 600 |
| Radiology Residents | 250 | 300 | 350 | 400 | 500 |
| Other Related Health Professionals | 250 | 300 | 350 | 400 | 500 |
| Accompanying Person | 200 | 250 | 300 | 350 | 400 |

Membership number decides the member category: contains `PLM` → Provisional Life Member,
`EM` as its own part (`EM123`, `IRIA/EM/5`) → Emeritus, anything else → IRIA Member.

## Where to change what

| Change | File |
|---|---|
| Prices, slab dates, categories, coupons, USD rate, GST, max accompanying | `slab.php` |
| Conference name/dates/venue, URLs, DB, Razorpay, SMTP, PHPMailer path | `config.php` |
| Countries, ISO codes, phone / WhatsApp dial codes | `includes/countries.php` |
| Workshops on/off/test, add-ons on/off | `config.php` (`WORKSHOP_MODE` …) |
| Workshop list, fees, seats | table `workshops` |
| Confirmation email | `registration_confirmation_email_template.php` |
| Form layout | `partials/registration_form.php`, `assets/js/registration-form.js` |
| Page shell (hero, footer, policies) | `header.php`, `footer.php` |

## Styling (Tailwind)

The site uses a **prebuilt** `assets/css/tailwind.css`, so no Node.js is needed on the server.

- While designing: set `TAILWIND_CDN = true` in `config.php` — any Tailwind class works instantly.
- Before going live: rebuild the CSS and set it back to `false`:
  ```bash
  npm install
  npm run build:css
  ```

## Email

PHPMailer is **not** in this repo. `config.php` → `PHPMAILER_PATH` points to the server copy
(e.g. `/home/username/php/PHPMailer`). PHPMailer 6 (`src/PHPMailer.php`) and 5 (`PHPMailerAutoload.php`) both work.
Resending the confirmation email is **admin-only**: `controler/email_script.php?srn=<srn>&key=<ADMIN_KEY>`
(add `&addon=<order id>` to resend an add-on receipt) or `reg_send_confirmation($conn, $row)` in PHP.

## Flow

`index.php` / `international.php` → `controler/registration-ccreg.php` (server re-validates and re-prices everything)
→ `check-out.php` → `controler/create_order.php` (Razorpay Checkout) → `controler/verify_payment.php`
(signature + amount check, Registration ID `IRIA0001…`, email) → `view-registration-status.php`.
Missed browser callbacks are confirmed by `controler/razorpay-webhook.php`.

## Past President (complimentary)

* Indian form only: a third option **Past President** next to "IRIA Member" / "Non-Member".
* The delegate verifies with their email (`api/verify-complimentary.php`). It must match an
  **active** row in `complementary_person_allow` for the conference year (2028, taken from `CONF_NAME`;
  define `CONF_YEAR` in config.php to override).
* The row's `category` (e.g. `past_president`) is the category key in `slab.php`; only that category unlocks.
  The registration fee is 0; accompanying persons and workshops are still charged.
* The email on the form is locked to the verified email. One confirmed registration per row:
  on confirmation `registered_srn` / `registered_at` are filled in.
* Table + sample row: `sql/complementary_person_allow.sql` (also in the schema and upgrade files).

```sql
INSERT INTO complementary_person_allow (year, folio_no, title, name, email, mobile, category, designation)
VALUES (2028, 'IRIA/1234', 'Dr.', 'Full Name', 'name@example.com', '9811111111', 'past_president', 'Past President 2019');
```

## Workshops (switch: `WORKSHOP_MODE` in config.php)

| Mode | Who sees workshops |
|---|---|
| `'off'` | Nobody |
| `'test'` | Only testers: open any page once with `?wstest=<WORKSHOP_TEST_KEY>` (e.g. `index.php?wstest=iria-ws-test-2028`). `?wstest=off` ends it. A purple **TEST MODE** label is shown. |
| `'on'` | Everyone — switch to this after committee approval |

- `WORKSHOP_DURING_REGISTRATION` / `WORKSHOP_AFTER_REGISTRATION` turn each place on or off.
- Workshop list, fees (`fee_inr`, `fee_usd`), seats: table `workshops` — starter list in `sql/workshops_seed.sql`
  (**`fee_usd` values are placeholders**). Set `is_active = 0` to hide one.
- One workshop per time slot per delegate; a *Full Day* workshop blocks both halves of that day.
- Seats used = paid + seats held while someone is paying (`WORKSHOP_HOLD_MINUTES`, default 30).
- Before testing payments, clear test bookings: `DELETE FROM workshop_registrations; DELETE FROM addon_order_items; DELETE FROM addon_orders;`

## After registration: add-ons (`add-ons.php`)

From **Check Registration Status** a confirmed delegate can:
- **Add accompanying persons** (up to 3 in total) at the accompanying fee of the slab running that day
  (`ACCOMPANY_ADDON_ENABLED`).
- **Book workshops** (when workshops are open).

Each add-on payment is a separate order (`addon_orders` + `addon_order_items`) with its own Razorpay payment,
confirmation email and receipt (`addon-receipt.php`). The original registration receipt is not changed.

## Admin portal (`/admin/`)

1. Import `sql/admin.sql` (or run `sql/upgrade_add_missing_columns.sql`): tables `admin_users`,
   `admin_activity_log` and the columns `registration.reg_slab` / `admin_note`.
2. Open `/admin/` and log in as **admin@iria2028.com / ChangeMe@2028**. You must set a new password first.
3. Add Manager accounts under **Admin Users**.

| | Admin | Manager |
|---|---|---|
| Dashboard, registration list, details, export CSV | ✓ | ✓ |
| Resend confirmation (email / WhatsApp) | ✓ | ✓ |
| Change registration status | ✓ | – |
| Edit contact details | ✓ | – |
| Offline registration at any slab | ✓ | – |
| Admin users, activity log | ✓ | – |

* **Dashboard:** Success registrations by default (filter by status, form, mode, dates). Shows category-wise,
  slab-wise and workshop-wise counts, accompanying persons and amounts.
* **Status rules:** Pending / Failed / Cancelled can be set to Success (payment mode + reference + date, and a
  Registration ID is given). Success can only be **Cancelled**, which releases workshop seats and a Past President
  entry but keeps the Registration ID. Every change needs a remark.
* **Offline registration:** pick a form, any slab and a category. The fee comes from `slab.php` for that slab
  and the registration is saved as Success.
* Every admin action is written to `admin_activity_log` and shown under **Activity Log** and on each registration.
* Security: hashed passwords, CSRF tokens on every form, 5 wrong passwords lock the account for 15 minutes,
  automatic logout after 2 hours idle, and blocking a user ends their session.

## WhatsApp (Meta API via Webglow Solution)

1. Import `sql/whatsapp.sql` (tables `whatsapp_templates`, `whatsapp_groups`, `whatsapp_logs`).
2. In `config.php` set `WA_API_KEY`, `WA_PHONE_NO_ID`, check `WA_API_URL` / `WA_AUTH_HEADER` with Webglow,
   put your own number in `WA_TEST_NUMBERS`, then `WA_ENABLED = true`.
3. **Templates** (`whatsapp_templates`, one row per `event_key`): `template_name`, `language`, `body_params`
   (JSON list of `{tokens}` in `{{1}} {{2}}` order), optional `header_type` + `header_media` (image path/URL).
   Set `is_active = 1` once Meta approves the template. Events:
   * `reg_confirmed`: after payment / complimentary confirmation (once per registration)
   * `addon_confirmed`: after an add-on payment
   * `payment_pending`: unpaid registrations, first after 24 h, then every 5 days, max 4
   * `slab_ending`: unpaid registrations, 2 days and 1 day before the running slab ends
4. **Delegate groups** (`whatsapp_groups`): filled in order by Registration number, `capacity` each (800):
   reg no 1–800 → group 1, 801–1600 → group 2 … The link appears in the confirmation email,
   the WhatsApp message (`{group_link}`) and the status page. Add a group before the last one fills.
5. **Daily job** (cPanel cron, 10:30 AM):
   `30 10 * * * /usr/local/bin/php /home/USER/public_html/app.iria2028.com/cron/whatsapp_reminders.php`
   Test first: `php cron/whatsapp_reminders.php --dry-run`.
   XAMPP: `E:\xampp\php\php.exe E:\xampp\htdocs\2028\app.iria2028.com\cron\whatsapp_reminders.php --dry-run`
6. Admin resend: `controler/email_script.php?srn=<srn>&key=<ADMIN_KEY>&wa=1` (email + WhatsApp) or `&wa=only`.
7. Every attempt is in `whatsapp_logs` (status `sent` / `failed` / `skipped` with the API response).

## Database upgrade (existing XAMPP database)

Run `sql/upgrade_add_missing_columns.sql` (adds new columns and the workshop / add-on / `complementary_person_allow` /
WhatsApp / admin tables; safe to run again), then import `sql/workshops_seed.sql` once.
For Past Presidents only, `sql/complementary_person_allow.sql` creates the table and adds one test row.
