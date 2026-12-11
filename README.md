[README.md](https://github.com/user-attachments/files/36187917/README.md)
# Kidlat Electricity Billing App

A PHP + MySQL web app for the **Miralku (KIDLAT)** Jira project. Customers can log in, see their bill and usage, check the charges on each bill, pay by credit or debit card, and look back at past payments.

Plain PHP 8 and MySQL: no framework, no Composer, no internet needed. It runs on XAMPP, WAMP, Laragon or any PHP host.

---

## 1. Install (XAMPP)

1. Install [XAMPP](https://www.apachefriends.org/) with **PHP 8.0 or newer**.
2. Copy the `kidlat-billing` folder into `C:\xampp\htdocs\`.
3. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
4. Go to **http://localhost/kidlat-billing/setup.php** and click **Install / reset database**.
5. Log in at **http://localhost/kidlat-billing/** with:
   - Email: `jhon@example.com`
   - Password: `Password123`

If your MySQL root user has a password, set it in `config/config.php` (`DB_PASS`) before step 4.

To install without the browser: `php setup.php`. To import manually, load `database/schema.sql` in phpMyAdmin and then run `php setup.php` for the sample data.

> After installing, set `ALLOW_SETUP` to `false` in `config/config.php` so nobody can wipe the data.

## 2. Demo data

| What | Value |
|---|---|
| Demo login | `jhon@example.com` / `Password123`: Jhon Lorence Custodio, service account `ACC-1000-0001` (Makati, ~250 kWh/month) with a full payment history |
| Free accounts to register or link | `ACC-1000-0002` / `MTR-50002`: Calvin Castillo (Tagaytay, ~90 kWh/month, qualifies for promos)<br>`ACC-1000-0003` / `MTR-50003`: Eubert John Cachuela (Quezon City)<br>`ACC-1000-0004` / `MTR-50004`: Lawrence Custodio (Pasig City) |
| Usage | 12 months of daily meter readings, with a hot-season peak in April and May |
| Bills | 12 bills per account; the latest one is **Open**, the rest are **Paid** (the free accounts' older bills count as paid at the office, so they have no online payment history yet) |

All sample dates are worked out from today's date, so the demo always looks current.

### Test cards (simulated payment gateway)

Use any name and any future expiry date.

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
| KIDLAT-11 Login/Manage User | `login.php`, `register.php`, `set_password.php`, `forgot_password.php`, `profile.php` | Register with account number and meter number, pick three security questions, set a password through a one-time link, log in, change password. Forgot password asks for the three security answers before it sends the reset link (5 wrong tries lock recovery for 15 minutes). Existing users can set or change their questions in Settings. The account locks for 15 minutes after 5 failed logins. |
| KIDLAT-8 Creating Dashboard | `dashboard.php` | Amount due and due date, charges breakdown, bill status (Open/Paid/Overdue), current period kWh, trend vs. last month (%), daily average usage |
| KIDLAT-9 Usage History | `usage_history.php` | kWh per billing period bar chart (6/12/24 periods), month-over-month table with kWh and % change, the most recent period highlighted |
| KIDLAT-12 Usage Management | `usage_management.php` | Current period, consumption so far plus a daily chart, cost per kWh broken down, bill for the kWh used so far, projected bill, and a calculator for any kWh |
| KIDLAT-10 Bill Breakdown and Charges | `bill_breakdown.php` | Generation, transmission, distribution and system loss charges, VAT, universal charge, promotions (applied or not, and why), total amount due |
| KIDLAT-14 Service Account Management | `service_accounts.php` | Account name, account number, meter number, service address; link more accounts; switch between them |
| KIDLAT-13 Create Customer Payment | `pay.php`, `payment_result.php`, `includes/payment_gateway.php` | Card details, credit/debit choice, card check (Luhn, expiry, CVV), request sent to the gateway, real-time bank authorization, approval code, decline reason with **Try again**, bill set to Paid |
| KIDLAT-15 View Payment History | `payment_history.php` | Past payments with date, card used, amount, status and auth code or decline reason; filter by account or status; saved in MySQL so they persist across sessions |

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
├── config/config.php          database login, demo switches
├── database/schema.sql        all tables (users, service_accounts, daily_usage, rates,
│                              promotions, bills, bill_charges, payments, password_tokens, security_answers)
├── includes/
│   ├── bootstrap.php          loaded by every page (session, helpers)
│   ├── db.php                 PDO connection + query helpers
│   ├── auth.php               login, lockout, password tokens
│   ├── billing.php            charge calculation, bill generation, usage stats
│   ├── payment_gateway.php    CardValidator, BankingSystem, PaymentGateway, process_bill_payment()
│   ├── layout.php             sidebar layout
│   ├── helpers.php            escaping, CSRF, flash messages, SVG chart
│   └── seed.php               sample data
├── assets/css/style.css
├── tools/generate_bills.php   creates bills for finished months (run daily)
├── tests/run_tests.php        automated checks for the Test stories
├── *.php                      the pages
└── TESTING.md                 manual test steps for every Test story
```

## 5. Security
- Passwords are hashed with `password_hash()` (bcrypt). Reset links are random 64-character tokens; only their SHA-256 hash is stored, they work once, and they expire after 1 hour.
- Every query uses PDO prepared statements, so no SQL injection.
- Every output is escaped with `e()`, so no XSS.
- Every form has a CSRF token.
- Sessions use HttpOnly and SameSite cookies, and the session ID is regenerated at login.
- Users can only see and pay bills on their own service accounts.
- Full card numbers and CVVs are **never stored**; only the brand and last 4 digits are kept.
- Payments run in a database transaction with a row lock, so a bill can't be paid twice.
- Forgot password shows the same message whether or not the email exists. (In demo mode the on-screen inbox still reveals it.)

The payment gateway is a **simulation** for the class demo. For real payments, replace `BankingSystem::authorize()` with a provider such as PayMongo or Xendit, and serve the site over HTTPS.

## 6. Tests
- **Automated:** run `php tests/run_tests.php`. This runs 51 checks, each tagged with its Jira Test story. It **resets the database**, so run `setup.php` again before demoing.
- **Manual:** follow `TESTING.md` for a click-through script for each Test story.
