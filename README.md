# Kidlat Electricity Billing App

A PHP + MySQL web app for the **Miralku (KIDLAT)** Jira project. Customers can register, log in, see their bill and usage, check the charges on each bill, pay by credit or debit card, and look back at past payments.

Plain PHP 8 and MySQL: no framework, no Composer, no internet needed. It is set up to run **locally on XAMPP** (also works on WAMP or Laragon).

---

## 1. Install (XAMPP)

1. Install [XAMPP](https://www.apachefriends.org/) with **PHP 8.0 or newer**.
2. Copy the `kidlat-billing` folder into `C:\xampp\htdocs\`.
3. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
4. Go to **http://localhost/kidlat-billing/setup.php** and click **Install / reset database**. This creates the `kidlat_billing` database if it is missing, then loads the tables and sample data.
5. Open **http://localhost/kidlat-billing/**. Register a customer with one of the sample accounts below, or log in as the super admin.

The defaults are `localhost`, user `root`, no password. If your MySQL root user has a password, set it in `config/config.php` (`DB_PASS`) before step 4.

To install without the browser: `php setup.php`. To import manually, load `database/schema.sql` in phpMyAdmin and then run `php setup.php` for the sample data.

> **Setup erases all data.** `ALLOW_SETUP` is `false` by default, so `setup.php` refuses to run in the browser until you set it to `true` in `config/config.php` (running `php setup.php` from the command line also works). Set it back to `false` afterwards.

### Using Supabase (PostgreSQL)
The app runs on MySQL by default and can use a Supabase database instead. Load the tables with Supabase's SQL Editor, enable `pdo_pgsql` in PHP, then copy `config/config.local.example.php` to `config/config.local.php` and fill in the **Session pooler** values from the dashboard's **Connect** button. `setup.php` does not work with Supabase. Keep row-level security on: the app connects directly to the database, so the public API needs no access.

### Hosting it online later
The project ships with localhost settings only. To host it, create a new database at your host, copy `config/config.local.example.php` to `config/config.local.php` and fill in the host's values. `config.local.php` is git-ignored, so real passwords never reach GitHub.

## Super admin

A super admin sees every user's electricity usage and manages the system. Sign in on the normal
login page with `superadmin@kidlat.test` / `Kidlat#Admin2026`, then change the password under
**Profile**. This is a local test account: change it before using the app anywhere else.

| Page | What it does |
|---|---|
| Overview | Totals for users, accounts, usage, billing and overdue amounts; 12-month usage chart; top consumers; run billing now |
| All Usage | Usage of every registered user (or every account), search, year filter, CSV download |
| Account detail | Charts, add or correct meter readings, bills, mark paid at the office, edit details, link or unlink the owner |
| Users | Add, rename, deactivate or reactivate, unlock, send a password link |
| Service Accounts | List and add electricity accounts |
| Bills | Every bill with breakdown, filters, record office payments, CSV download |
| Payments | Card and office payments, filters, CSV download |
| Rates & Promos | Add future rates; add promotions and turn them on or off |
| Activity Log | Every change made by the super admin |

On an existing database, the `role` column, the `disabled` status, the `admin_log` table and the
super admin account have to be added once; a fresh install (`setup.php`) includes them.

## 2. Sample data

| What | Value |
|---|---|
| Accounts to register or link | `ACC-1000-0001` / `MTR-50001`: Jhon Lorence Custodio (Makati City)<br>`ACC-1000-0002` / `MTR-50002`: Calvin Castillo (Tagaytay, ~90 kWh/month, qualifies for promos)<br>`ACC-1000-0003` / `MTR-50003`: Eubert John Cachuela (Quezon City)<br>`ACC-1000-0004` / `MTR-50004`: Lawrence Custodio (Pasig City)<br>`ACC-1000-0005` / `MTR-50005`: Napoleon Bonaparte (Mandaluyong City) |
| Usage | Daily meter readings from January two years ago, with a hot-season peak in April and May |
| Bills | One bill per finished month since then; the latest one is **Open**, the rest are **Paid** (older bills count as paid at the office and are listed that way in Payment History) |

All sample dates are worked out from today's date, so the sample data always looks current.

### Test cards (simulated payment gateway)

Use any name and any future expiry date. The 3-digit code on the back of the card is the CVV.

| Card number | Result |
|---|---|
| `4111 1111 1111 1111` | Approved (Visa) |
| `5555 5555 5555 4444` | Approved (Mastercard) |
| `4000 0566 5566 5556` | Approved (Visa debit) |
| `4000 0000 0000 9995` | Declined: Insufficient funds |
| `4000 0000 0000 0002` | Declined: Card declined by issuing bank |
| `4000 0000 0000 0119` | Declined: Bank system unavailable, please retry |
| Any card with CVV `000` | Declined: Incorrect CVV |

### Emails in demo mode
There is no email server, so the "set password" and "forgot password" emails show up on screen in a **Demo inbox** box with a clickable link. Set `DEMO_MODE` to `false` in `config/config.php` and connect PHPMailer in `send_demo_mail()` (`includes/helpers.php`) to send real emails.

## 3. Features by Jira epic

| Epic | Page | What it does |
|---|---|---|
| KIDLAT-11 Login/Manage User | `login.php`, `register.php`, `set_password.php`, `forgot_password.php`, `profile.php` | **Register** with a full name, email, account number and meter number (type digits and dashes only; `ACC-` and `MTR-` are added for you). A **new** account and meter number creates a new service account; an existing free pair claims it. Pick **three security questions**, then set a password through a one-time link. Passwords need 8+ characters, a capital letter, a number and a special character, with a live Weak/Medium/Strong meter and a show/hide eye on every password box. **Forgot password** asks for the email, then the three security answers, before it sends the reset link (5 wrong tries lock recovery for 15 minutes). **Profile** lets users change their name, password and security questions (users without questions are reminded to add them). The account locks for 15 minutes after 5 failed logins. Logging out asks for confirmation. |
| KIDLAT-8 Creating Dashboard | `dashboard.php` | Equal-size cards that fit one screen without scrolling: amount due and due date, bill status with a pop-up explaining Open / Overdue / Paid, charges breakdown, current period kWh, trend vs. last month (%), daily average usage |
| KIDLAT-9 Usage History | `usage_history.php` | Two filters, **Year** (a calendar year) and **Periods** (the last 6/12/24), drive the kWh bar chart, the summary cards (with the change in monthly average vs. the year before) and the month-over-month table (newest first, 10 rows per page) |
| KIDLAT-12 Usage Management | `usage_management.php` | Current period, consumption so far plus a daily chart, cost per kWh broken down, bill for the kWh used so far, projected bill, and a calculator for any kWh |
| KIDLAT-10 Bill Breakdown and Charges | `bill_breakdown.php` | Generation, transmission, distribution and system loss charges, VAT, universal charge, promotions (applied or not, and why), total amount due |
| KIDLAT-14 Service Account Management | `service_accounts.php` | Account name, account number, meter number, service address; link more accounts; switch between them. A "service account" is one electricity connection (one meter), and one user can hold several |
| KIDLAT-13 Create Customer Payment | `pay.php`, `payment_result.php`, `includes/payment_gateway.php` | Card details, credit/debit choice, card check (Luhn, expiry, CVV), request sent to the gateway, real-time bank authorization, approval code, decline reason with **Try again**, bill set to Paid |
| KIDLAT-15 View Payment History | `payment_history.php` | Past payments in two sections: **Card payments** (date, card used, amount, status, auth code or decline reason) and **Paid at the office** (date, bill, amount); totals for each; filter by account or status; saved in MySQL so they persist across sessions |

The sidebar can be collapsed with the burger icon next to "Kidlat Billing" (the choice is remembered); on phones it becomes a slide-in menu.

### Automatic bill generation (`includes/cycle.php`)
Every finished month is billed automatically, and meter readings are kept up to date, in two ways:
- **When anyone uses the app.** The first page a customer opens each day brings their accounts up to date, so bills appear even if nothing is scheduled.
- **On a schedule (recommended).** Run `tools/generate_bills.php` once a day to cover every account, even ones nobody has opened:
  ```
  C:\xampp\php\php.exe C:\xampp\htdocs\kidlat-billing\tools\generate_bills.php
  ```
  To schedule it with Windows Task Scheduler (daily at 1:00 AM), run this once in PowerShell:
  ```
  schtasks /Create /SC DAILY /ST 01:00 /TN "Kidlat bills" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\kidlat-billing\tools\generate_bills.php"
  ```

It is safe to run as often as you like: it only fills what is missing. If the system was switched off for a while, the next run creates every skipped month. New bills start **Open** with the usual due date 15 days after the period ends. There are no real meters, so the daily readings are simulated from each account's own recent usage and the season; replace `fill_readings()` in `cycle.php` with a real meter import to use real data.

### How a bill is calculated (`includes/billing.php`)
1. Generation, transmission, distribution and system loss: kWh × each rate in the `rates` table.
2. Promotions are subtracted. Some have a kWh limit; for example Lifeline needs 100 kWh or less.
3. VAT (12%) is added on the discounted subtotal.
4. The universal charge (kWh × rate) is added; it is not subject to VAT.

To change prices, add a row to `rates` with a new `effective_from` date. To add a promotion, add a row to `promotions`.

## 4. Project structure

```
kidlat-billing/
├── index.html                 public landing page (Log in / Register)
├── index.php                  sends logged-in users to the dashboard, others to login
├── config/
│   ├── config.php             localhost database login, demo switches
│   └── config.local.example.php  template for an online host (copy to config.local.php)
├── database/schema.sql        all tables (users, service_accounts, daily_usage, rates, promotions,
│                              bills, bill_charges, payments, password_tokens, security_answers)
├── includes/
│   ├── bootstrap.php          loaded by every page (session, helpers)
│   ├── db.php                 PDO connection + query helpers
│   ├── auth.php               login, lockout, password rules, password tokens, security questions
│   ├── billing.php            charge calculation, bill generation, usage stats, status guide
│   ├── cycle.php              automatic readings and monthly bills
│   ├── payment_gateway.php    CardValidator, BankingSystem, PaymentGateway, process_bill_payment()
│   ├── layout.php             sidebar layout, burger toggle, logout confirmation
│   ├── helpers.php            escaping, CSRF, flash messages, SVG chart, form widgets
│   └── seed.php               schema runner and sample data
├── assets/css/style.css
├── tools/generate_bills.php   daily job: readings and bills for every account
└── *.php                      the pages
```

## 5. Security
- Passwords are hashed with `password_hash()` (bcrypt). Reset links are random 64-character tokens; only their SHA-256 hash is stored, they work once, and they expire after 1 hour.
- Security-question answers are hashed the same way (not case sensitive); repeated wrong answers lock recovery.
- Every query uses PDO prepared statements, so no SQL injection.
- Every output is escaped with `e()`, so no XSS.
- Every form has a CSRF token.
- Sessions use HttpOnly and SameSite cookies, and the session ID is regenerated at login.
- Users can only see and pay bills on their own service accounts.
- Full card numbers and CVVs are **never stored**; only the brand and last 4 digits are kept.
- Payments run in a database transaction with a row lock, so a bill can't be paid twice.
- Forgot password shows three questions whether or not the email exists (decoys for unknown emails). In demo mode the on-screen inbox still reveals real accounts.

The payment gateway is a **simulation** for the class demo. For real payments, replace `BankingSystem::authorize()` with a provider such as PayMongo or Xendit, and serve the site over HTTPS.

## 6. Known limits
- Meter readings are simulated; there is no real meter import yet.
- There is no admin side, no late fees and no real email sending.
- No automated test suite is included.
