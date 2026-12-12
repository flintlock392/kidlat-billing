<?php
// Billing logic shared by the dashboard, usage pages, bill breakdown, seeder and tests.

const CHARGE_LABELS = [
    'generation'       => 'Generation charge',
    'transmission'     => 'Transmission charge',
    'distribution'     => 'Distribution charge',
    'system_loss'      => 'System loss charge',
    'government_tax'   => 'Government taxes (VAT)',
    'universal_charge' => 'Universal charge',
    'promotion'        => 'Promotion',
];

/** Rates in effect on a date. */
function rates_on(string $date): array
{
    $r = db_one('SELECT * FROM rates WHERE effective_from <= ? ORDER BY effective_from DESC LIMIT 1', [$date]);
    if (!$r) {
        $r = db_one('SELECT * FROM rates ORDER BY effective_from ASC LIMIT 1');
    }
    if (!$r) {
        throw new RuntimeException('No electricity rates are configured.');
    }
    return $r;
}

/** Promotions valid on a date (kWh limit checked in compute_charges). */
function promotions_on(string $date): array
{
    return db_all(
        'SELECT * FROM promotions WHERE is_active = 1 AND valid_from <= ? AND (valid_to IS NULL OR valid_to >= ?) ORDER BY id',
        [$date, $date]
    );
}

/**
 * Pure calculation of every charge for a kWh amount.
 * Returns ['lines' => [...], 'total' => float, 'promotions' => [eligible promos]].
 *
 * Order: generation, transmission, distribution, system loss -> promotions on those
 * -> VAT on the discounted subtotal -> universal charge (not subject to VAT).
 */
function compute_charges(float $kwh, array $rate, array $promotions = []): array
{
    $kwh = max(0, round($kwh, 2));
    $base = [
        'generation'   => (float)$rate['generation_rate'],
        'transmission' => (float)$rate['transmission_rate'],
        'distribution' => (float)$rate['distribution_rate'],
        'system_loss'  => (float)$rate['system_loss_rate'],
    ];
    $lines = [];
    $amounts = [];
    $order = 1;
    foreach ($base as $type => $perKwh) {
        $amounts[$type] = round($kwh * $perKwh, 2);
        $lines[] = ['type' => $type, 'label' => CHARGE_LABELS[$type], 'rate' => $perKwh, 'amount' => $amounts[$type], 'sort' => $order++];
    }
    $subtotal = array_sum($amounts);

    $eligible = [];
    $discountTotal = 0.0;
    foreach ($promotions as $p) {
        if ($p['max_kwh'] !== null && $kwh > (float)$p['max_kwh']) {
            continue;
        }
        $target = $p['applies_to'] === 'total' ? $subtotal : ($amounts[$p['applies_to']] ?? 0);
        $discount = $p['discount_type'] === 'percent'
            ? round($target * (float)$p['discount_value'] / 100, 2)
            : round(min((float)$p['discount_value'], $target), 2);
        if ($discount <= 0) {
            continue;
        }
        // never discount below zero overall
        $discount = min($discount, round($subtotal - $discountTotal, 2));
        $discountTotal += $discount;
        $eligible[] = $p + ['discount' => $discount];
        $lines[] = ['type' => 'promotion', 'label' => 'Promo: ' . $p['title'], 'rate' => null, 'amount' => -$discount, 'sort' => $order++];
    }

    $taxable = max(0, $subtotal - $discountTotal);
    $vat = round($taxable * (float)$rate['vat_percent'] / 100, 2);
    $lines[] = ['type' => 'government_tax', 'label' => CHARGE_LABELS['government_tax'] . ' ' . rtrim(rtrim(number_format((float)$rate['vat_percent'], 2), '0'), '.') . '%', 'rate' => null, 'amount' => $vat, 'sort' => $order++];

    $uc = round($kwh * (float)$rate['universal_charge_rate'], 2);
    $lines[] = ['type' => 'universal_charge', 'label' => CHARGE_LABELS['universal_charge'], 'rate' => (float)$rate['universal_charge_rate'], 'amount' => $uc, 'sort' => $order++];

    $total = round($taxable + $vat + $uc, 2);
    return ['lines' => $lines, 'total' => $total, 'promotions' => $eligible, 'kwh' => $kwh];
}

/** All-in cost of one kWh before promotions (energy charges + VAT + universal charge). */
function cost_per_kwh(array $rate): float
{
    $energy = (float)$rate['generation_rate'] + (float)$rate['transmission_rate']
            + (float)$rate['distribution_rate'] + (float)$rate['system_loss_rate'];
    return round($energy * (1 + (float)$rate['vat_percent'] / 100) + (float)$rate['universal_charge_rate'], 4);
}

/** Estimate a bill for any kWh using today's rates and promotions. */
function estimate_bill(float $kwh, ?string $date = null): array
{
    $date = $date ?? date('Y-m-d');
    return compute_charges($kwh, rates_on($date), promotions_on($date));
}

/**
 * Create the bill for a finished period from the meter's daily usage.
 * Returns the new bill id (or the existing one if already billed).
 */
function generate_bill(int $accountId, string $periodStart, string $periodEnd): int
{
    $existing = db_one('SELECT id FROM bills WHERE service_account_id = ? AND period_start = ?', [$accountId, $periodStart]);
    if ($existing) {
        return (int)$existing['id'];
    }
    $kwh = (float)(db_one(
        'SELECT COALESCE(SUM(kwh),0) AS k FROM daily_usage WHERE service_account_id = ? AND usage_date BETWEEN ? AND ?',
        [$accountId, $periodStart, $periodEnd]
    )['k']);
    $calc = compute_charges($kwh, rates_on($periodEnd), promotions_on($periodEnd));
    $due = date('Y-m-d', strtotime($periodEnd . ' +' . BILL_DUE_DAYS . ' days'));
    $number = 'B' . date('Ym', strtotime($periodStart)) . '-' . str_pad((string)$accountId, 5, '0', STR_PAD_LEFT);
    // A month can be split in two by "Bill now": the later part gets -2 (then -3, ...).
    $used = (int)db_one('SELECT COUNT(*) AS n FROM bills WHERE bill_number = ? OR bill_number LIKE ?', [$number, $number . '-%'])['n'];
    if ($used > 0) {
        $number .= '-' . ($used + 1);
    }

    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) { $pdo->beginTransaction(); }
    try {
        db_exec(
            'INSERT INTO bills (service_account_id, bill_number, period_start, period_end, due_date, kwh_consumed, total_amount, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'Open\')',
            [$accountId, $number, $periodStart, $periodEnd, $due, $kwh, $calc['total']]
        );
        $billId = (int)$pdo->lastInsertId();
        $st = $pdo->prepare('INSERT INTO bill_charges (bill_id, charge_type, label, rate, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($calc['lines'] as $l) {
            $st->execute([$billId, $l['type'], $l['label'], $l['rate'], $l['amount'], $l['sort']]);
        }
        if ($own) { $pdo->commit(); }
    } catch (Throwable $t) {
        if ($own) { $pdo->rollBack(); }
        throw $t;
    }
    return $billId;
}

// ---------- read helpers used by the pages ----------

function account_bills(int $accountId, int $limit = 24): array
{
    $limit = max(1, min(120, $limit));
    return db_all("SELECT * FROM bills WHERE service_account_id = ? ORDER BY period_start DESC LIMIT $limit", [$accountId]);
}

function bill_for_account(int $billId, int $accountId): ?array
{
    return db_one('SELECT * FROM bills WHERE id = ? AND service_account_id = ?', [$billId, $accountId]);
}

function bill_charges(int $billId): array
{
    return db_all('SELECT * FROM bill_charges WHERE bill_id = ? ORDER BY sort_order, id', [$billId]);
}

function latest_bill(int $accountId): ?array
{
    return db_one('SELECT * FROM bills WHERE service_account_id = ? ORDER BY period_start DESC LIMIT 1', [$accountId]);
}

function open_bills(int $accountId): array
{
    return db_all('SELECT * FROM bills WHERE service_account_id = ? AND status = \'Open\' ORDER BY due_date ASC', [$accountId]);
}

/**
 * The billing period in progress (after the last bill) with usage so far.
 */
function current_period(int $accountId): array
{
    $last = latest_bill($accountId);
    $start = $last ? date('Y-m-d', strtotime($last['period_end'] . ' +1 day')) : date('Y-m-01');
    $end = date('Y-m-t', strtotime($start));
    $today = date('Y-m-d');
    $row = db_one(
        'SELECT COALESCE(SUM(kwh),0) AS kwh, COUNT(*) AS days, MAX(usage_date) AS last_day
           FROM daily_usage WHERE service_account_id = ? AND usage_date BETWEEN ? AND ?',
        [$accountId, $start, $end]
    );
    $daysInPeriod = (int)((strtotime($end) - strtotime($start)) / 86400) + 1;
    $daysWithData = (int)$row['days'];
    $avg = $daysWithData > 0 ? (float)$row['kwh'] / $daysWithData : 0.0;
    return [
        'start'          => $start,
        'end'            => $end,
        'kwh'            => (float)$row['kwh'],
        'days_with_data' => $daysWithData,
        'days_in_period' => $daysInPeriod,
        'last_reading'   => $row['last_day'],
        'daily_average'  => $avg,
        'projected_kwh'  => round($avg * $daysInPeriod, 1),
        'days_left'      => max(0, (int)((strtotime($end) - strtotime($today)) / 86400)),
    ];
}

function daily_usage_between(int $accountId, string $from, string $to): array
{
    return db_all(
        'SELECT usage_date, kwh FROM daily_usage WHERE service_account_id = ? AND usage_date BETWEEN ? AND ? ORDER BY usage_date',
        [$accountId, $from, $to]
    );
}

function bill_days(array $bill): int
{
    return (int)((strtotime($bill['period_end']) - strtotime($bill['period_start'])) / 86400) + 1;
}

function is_overdue(array $bill): bool
{
    return $bill['status'] === 'Open' && strtotime($bill['due_date']) < strtotime(date('Y-m-d'));
}

/** "What do the statuses mean?" link that opens a pop-up explaining every bill status. */
function status_guide(): string
{
    $rows = [
        ['<span class="badge badge-open">Open</span>', 'Your bill has been issued and is waiting for payment. Pay on or before the due date.'],
        ['<span class="badge badge-overdue">Open · Overdue</span>', 'The due date has passed and the bill is still unpaid. Please pay as soon as you can.'],
        ['<span class="badge badge-paid">Paid</span>', 'Your payment was approved and the bill is settled. Nothing more to pay for that period.'],
    ];
    $html = '<button type="button" class="status-guide-btn" onclick="this.nextElementSibling.showModal()">What do the statuses mean?</button>'
          . '<dialog class="modal" aria-labelledby="status-guide-title" onclick="if (event.target === this) this.close()">'
          . '<h2 id="status-guide-title">Bill status guide</h2><dl>';
    foreach ($rows as [$badge, $text]) {
        $html .= '<dt>' . $badge . '</dt><dd>' . e($text) . '</dd>';
    }
    return $html . '</dl><p class="hint">A declined card payment does not change the status: the bill stays Open until a payment is approved.</p>'
         . '<form method="dialog"><button class="btn btn-primary btn-block" autofocus>Got it</button></form></dialog>';
}
function status_badge(array $bill): string
{
    if ($bill['status'] === 'Paid') {
        return '<span class="badge badge-paid">Paid</span>';
    }
    return is_overdue($bill)
        ? '<span class="badge badge-overdue">Open · Overdue</span>'
        : '<span class="badge badge-open">Open</span>';
}
