<?php
// Database installer and sample data, called by setup.php:
//   run_schema()     (re)creates every table from database/schema.sql - ERASES existing data
//   seed_database()  loads the demo customer, accounts, usage, bills and payments
// This file only defines functions, so opening it in a browser does nothing.
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/billing.php';

// Must match the demo account shown on login.php.
const SEED_LOGIN_EMAIL    = 'jlcustodio0809@gmail.com';
const SEED_LOGIN_PASSWORD = 'lorence09';
const SEED_LOGIN_NAME     = 'Jhon Lorence Custodio';

// Local test account that can see every user. Change its password in Profile after the first log in.
const SEED_ADMIN_NAME     = 'Super Admin';
const SEED_ADMIN_EMAIL    = 'superadmin@kidlat.test';
const SEED_ADMIN_PASSWORD = 'Kidlat#Admin2026';

const SEED_PAST_YEARS = 2; // full calendar years of history before this one

/** Sample history starts in January, SEED_PAST_YEARS years ago. */
function seed_first_month(): DateTimeImmutable
{
    $year = (int)date('Y') - SEED_PAST_YEARS;
    return new DateTimeImmutable("$year-01-01 00:00:00");
}

/** Finished months from seed_first_month() up to last month: one bill each. */
function seed_month_count(): int
{
    return SEED_PAST_YEARS * 12 + (int)date('n') - 1;
}

// The first account belongs to the demo user; the rest are free to register or link.
const SEED_ACCOUNTS = [
    ['name' => 'Jhon Lorence Custodio',  'number' => 'ACC-1000-0001', 'meter' => 'MTR-50001', 'monthly_kwh' => 250, 'address' => '123 Ayala Avenue, Makati City, Metro Manila'],
    ['name' => 'Calvin Castillo',        'number' => 'ACC-1000-0002', 'meter' => 'MTR-50002', 'monthly_kwh' => 90,  'address' => '45 Aguinaldo Highway, Tagaytay City, Cavite'],
    ['name' => 'Eubert John Cachuela',   'number' => 'ACC-1000-0003', 'meter' => 'MTR-50003', 'monthly_kwh' => 320, 'address' => '78 Katipunan Avenue, Quezon City, Metro Manila'],
    ['name' => 'Lawrence Custodio',      'number' => 'ACC-1000-0004', 'meter' => 'MTR-50004', 'monthly_kwh' => 180, 'address' => '9 Ortigas Avenue, Pasig City, Metro Manila'],
    ['name' => 'Napoleon Bonaparte',     'number' => 'ACC-1000-0005', 'meter' => 'MTR-50005', 'monthly_kwh' => 210, 'address' => '12 Emperor Street, Mandaluyong City, Metro Manila'],
];

// Usage by calendar month: hot-season peak in April and May, dip in the cool months.
const SEED_SEASON = [
    1 => 0.85, 2 => 0.90, 3 => 1.08, 4 => 1.28, 5 => 1.32, 6 => 1.12,
    7 => 1.00, 8 => 0.97, 9 => 0.96, 10 => 0.95, 11 => 0.92, 12 => 0.90,
];

/** Add the super admin if there is none yet. Returns true when one was created. */
function seed_superadmin(): bool
{
    if (db_one('SELECT id FROM users WHERE role = "superadmin" OR email = ?', [SEED_ADMIN_EMAIL])) {
        return false;
    }
    db_exec(
        'INSERT INTO users (full_name, email, password_hash, status, role) VALUES (?, ?, ?, "active", "superadmin")',
        [SEED_ADMIN_NAME, SEED_ADMIN_EMAIL, password_hash(SEED_ADMIN_PASSWORD, PASSWORD_DEFAULT)]
    );
    return true;
}

/** Create the database if it is missing, then rebuild every table. Erases existing data. */
function run_schema(): void
{
    $file = __DIR__ . '/../database/schema.sql';
    $sql = is_file($file) ? file_get_contents($file) : false;
    if ($sql === false) {
        throw new RuntimeException('Cannot read database/schema.sql.');
    }

    ensure_database_exists();

    // Drop comment lines, then run the statements one by one (each ends with ";" at end of line).
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            db()->exec($statement);
        }
    }
}

/**
 * Creates DB_NAME only when MySQL says it does not exist. Shared hosts such as InfinityFree
 * create the database for you and refuse CREATE DATABASE, so it is never tried needlessly.
 */
function ensure_database_exists(): void
{
    $server = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    try {
        new PDO($server . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $options);
    } catch (PDOException $ex) {
        if ((int)$ex->getCode() !== 1049) { // 1049 = unknown database
            throw $ex;
        }
        $name = str_replace('`', '``', DB_NAME);
        (new PDO($server, DB_USER, DB_PASS, $options))
            ->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
}

/**
 * Load the sample data into empty tables. All dates are relative to today.
 * Returns the notes setup.php displays: ['login' => string, 'register' => string].
 */
function seed_database(): array
{
    mt_srand(20240809); // same usage pattern on every install
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $thisMonth = new DateTimeImmutable('first day of this month midnight');
        $firstMonth = seed_first_month();

        seed_rates($firstMonth);
        seed_promotions($firstMonth);

        db_exec(
            'INSERT INTO users (full_name, email, password_hash, status, created_at) VALUES (?, ?, ?, "active", ?)',
            [SEED_LOGIN_NAME, SEED_LOGIN_EMAIL, password_hash(SEED_LOGIN_PASSWORD, PASSWORD_DEFAULT), $firstMonth->format('Y-m-d H:i:s')]
        );
        $userId = (int)$pdo->lastInsertId();

        seed_superadmin();

        foreach (SEED_ACCOUNTS as $i => $account) {
            $owner = $i === 0 ? $userId : null;
            db_exec(
                'INSERT INTO service_accounts (user_id, account_name, account_number, meter_number, service_address, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$owner, $account['name'], $account['number'], $account['meter'], $account['address'], $firstMonth->format('Y-m-d H:i:s')]
            );
            $accountId = (int)$pdo->lastInsertId();
            seed_usage($accountId, $account['monthly_kwh'], $firstMonth);
            seed_bills($accountId, $owner, $firstMonth);
        }
        $pdo->commit();
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $t;
    } finally {
        mt_srand(); // back to a random seed
    }

    $free = array_map(fn($a) => $a['number'] . ' / ' . $a['meter'], array_slice(SEED_ACCOUNTS, 1));
    return [
        'login'    => SEED_LOGIN_EMAIL . ' / ' . SEED_LOGIN_PASSWORD,
        'register' => implode(', ', $free) . ' (account number / meter number)',
    ];
}

/** Two price lists: one from the start of the sample data, one starting six months ago. */
function seed_rates(DateTimeImmutable $firstMonth): void
{
    $sql = 'INSERT INTO rates (effective_from, generation_rate, transmission_rate, distribution_rate, system_loss_rate, universal_charge_rate, vat_percent)
            VALUES (?, ?, ?, ?, ?, ?, ?)';
    $thisMonth = new DateTimeImmutable('first day of this month midnight');
    // keyed by date, so a later list replaces an earlier one that starts the same day
    $lists = [
        $firstMonth->format('Y-m-d') => [6.3500, 0.9800, 1.3800, 0.5800, 0.1600],
        $firstMonth->modify('+12 months')->format('Y-m-d') => [6.6000, 1.0200, 1.4200, 0.6000, 0.1700],
        $thisMonth->modify('-12 months')->format('Y-m-d') => [6.8500, 1.0500, 1.4500, 0.6200, 0.1800],
        $thisMonth->modify('-6 months')->format('Y-m-d') => [7.1200, 1.1200, 1.4900, 0.6500, 0.2000],
    ];
    foreach ($lists as $from => $rates) {
        db_exec($sql, [$from, ...$rates, 12]);
    }
}

function seed_promotions(DateTimeImmutable $firstMonth): void
{
    $promos = [
        // title, description, type, value, applies to, max kWh
        ['Lifeline Discount', 'For households that use 100 kWh or less in a billing period.', 'percent', 20, 'total', 100],
        ['Energy Saver', 'Discount on generation for using 200 kWh or less in a billing period.', 'percent', 5, 'generation', 200],
        ['Go Paperless Rebate', 'Thank you for viewing and paying your bill online.', 'fixed', 25, 'total', null],
    ];
    foreach ($promos as $p) {
        db_exec(
            'INSERT INTO promotions (title, description, discount_type, discount_value, applies_to, max_kwh, valid_from, valid_to, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 1)',
            [...$p, $firstMonth->format('Y-m-d')]
        );
    }
}

/** One meter reading per day from the first month up to today. */
function seed_usage(int $accountId, float $monthlyKwh, DateTimeImmutable $from): void
{
    $today = new DateTimeImmutable('today');
    $rows = [];
    for ($day = $from; $day <= $today; $day = $day->modify('+1 day')) {
        $kwh = $monthlyKwh / 30 * SEED_SEASON[(int)$day->format('n')];
        $kwh *= (int)$day->format('N') >= 6 ? 1.15 : 0.95; // people are home on weekends
        $kwh *= mt_rand(88, 112) / 100;
        $rows[] = [$accountId, $day->format('Y-m-d'), round($kwh, 2)];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        $marks = implode(', ', array_fill(0, count($chunk), '(?, ?, ?)'));
        db_exec("INSERT INTO daily_usage (service_account_id, usage_date, kwh) VALUES $marks", array_merge(...$chunk));
    }
}

/**
 * Give a service account that was just created (by registering or linking) 12 months of meter
 * readings and monthly bills, the latest one Open so there is something to pay. The readings
 * are the same for the same account number. Call it inside the caller's transaction.
 */
function seed_new_account(int $accountId, string $accountNumber, int $userId, string $holderName): void
{
    mt_srand(crc32($accountNumber));
    $monthlyKwh = mt_rand(90, 330);
    $firstMonth = seed_first_month();
    seed_usage($accountId, $monthlyKwh, $firstMonth);
    seed_bills($accountId, $userId, $firstMonth, $holderName); // paid by card, so Payment History has entries
    mt_srand(); // go back to normal randomness
}

/**
 * Bill every finished month. The latest bill stays Open and the rest are Paid: by card for the
 * demo user, or "at the office" (no payment record) for accounts nobody has registered yet.
 */
function seed_bills(int $accountId, ?int $userId, DateTimeImmutable $firstMonth, string $holderName = SEED_LOGIN_NAME): void
{
    $count = seed_month_count();
    for ($m = 0; $m < $count; $m++) {
        $start = $firstMonth->modify("+$m months");
        $end = $start->modify('last day of this month');
        $billId = generate_bill($accountId, $start->format('Y-m-d'), $end->format('Y-m-d'));
        db_exec('UPDATE bills SET created_at = ? WHERE id = ?', [$end->modify('+1 day')->format('Y-m-d 06:00:00'), $billId]);

        if ($m === $count - 1) {
            continue; // latest bill: left Open
        }
        $paidAt = $end->modify('+' . mt_rand(4, BILL_DUE_DAYS - 2) . ' days')->setTime(mt_rand(8, 20), mt_rand(0, 59));
        if ($userId !== null) {
            if ($m === $count - 9 || $m === $count - 4) { // two declined attempts, to make the history realistic
                seed_payment($billId, $userId, $paidAt->modify('-6 minutes'), $m === $count - 9 ? 'Insufficient funds' : 'Incorrect CVV', 0, $holderName);
            }
            seed_payment($billId, $userId, $paidAt, null, $m, $holderName);
        }
        db_exec('UPDATE bills SET status = "Paid", paid_at = ? WHERE id = ?', [$paidAt->format('Y-m-d H:i:s'), $billId]);
    }
}

/** Record a card payment attempt for a bill: declined if a reason is given, approved otherwise. */
function seed_payment(int $billId, int $userId, DateTimeImmutable $when, ?string $declineReason, int $n = 0, string $holderName = SEED_LOGIN_NAME): void
{
    $cards = [['credit', 'Visa', '1111'], ['credit', 'Mastercard', '4444'], ['debit', 'Visa', '5556']];
    $declinedCard = $declineReason === 'Insufficient funds' ? ['credit', 'Visa', '9995'] : $cards[0];
    [$type, $brand, $last4] = $declineReason === null ? $cards[$n % count($cards)] : $declinedCard;
    $amount = db_one('SELECT total_amount FROM bills WHERE id = ?', [$billId])['total_amount'];

    // Same formats as PaymentGateway: "GW" + 12 hex digits, and a 6-character approval code.
    db_exec(
        'INSERT INTO payments (bill_id, user_id, amount, card_type, card_brand, card_last4, cardholder_name, status, authorization_code, decline_reason, gateway_reference, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $billId, $userId, $amount, $type, $brand, $last4, $holderName,
            $declineReason === null ? 'Approved' : 'Declined',
            $declineReason === null ? strtoupper(bin2hex(random_bytes(3))) : null,
            $declineReason,
            'GW' . strtoupper(bin2hex(random_bytes(6))),
            $when->format('Y-m-d H:i:s'),
        ]
    );
}
