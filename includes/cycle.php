<?php
// Automatic billing cycle: keep every service account's meter readings up to date and issue
// a bill for each month that has finished. Safe to run as often as you like: it only fills
// what is missing, so a second run straight after the first does nothing.
//
// Two ways it runs:
//   * tools/generate_bills.php, from the command line or a scheduled task (all accounts)
//   * automatically once a day per visitor, when a customer opens any page (their accounts)
//
// There are no real smart meters in this project, so the daily readings are simulated from
// each account's own recent usage and the season. Replace fill_readings() with a real
// meter import to use real data; the billing part does not change.

require_once __DIR__ . '/seed.php'; // SEED_SEASON: how usage rises and falls through the year

/**
 * Bring accounts up to date. $accountIds = null means every account.
 * $today can be set to test a future date. Returns ['readings' => days added, 'bills' => bills made].
 */
function billing_cycle(?array $accountIds = null, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today');
    if ($accountIds === null) {
        $accountIds = array_column(db_all('SELECT id FROM service_accounts ORDER BY id'), 'id');
    }
    $done = ['readings' => 0, 'bills' => 0];
    foreach ($accountIds as $id) {
        try {
            $done['readings'] += fill_readings((int)$id, $today);
            $done['bills'] += issue_due_bills((int)$id, $today);
        } catch (Throwable $t) {
            // Another request may have just done the same work (unique keys stop a duplicate).
            // Skip this account; the next run picks up anything that is still missing.
        }
    }
    return $done;
}

/** Add one simulated reading for every day after the last one, up to $today. Returns days added. */
function fill_readings(int $accountId, DateTimeImmutable $today): int
{
    $last = db_one('SELECT MAX(usage_date) AS d FROM daily_usage WHERE service_account_id = ?', [$accountId])['d'] ?? null;
    if ($last === null) {
        return 0; // a brand-new account gets its starting data from seed_new_account()
    }
    $from = (new DateTimeImmutable($last))->modify('+1 day');
    if ($from > $today) {
        return 0;
    }
    // This account's normal day: its average over the last 60 days, with the season taken out.
    $recent = db_all(
        'SELECT usage_date, kwh FROM daily_usage WHERE service_account_id = ? ORDER BY usage_date DESC LIMIT 60',
        [$accountId]
    );
    $sum = 0.0;
    foreach ($recent as $r) {
        $sum += (float)$r['kwh'] / SEED_SEASON[(int)date('n', strtotime($r['usage_date']))];
    }
    $normal = $sum / max(1, count($recent));

    $rows = [];
    for ($day = $from; $day <= $today; $day = $day->modify('+1 day')) {
        $kwh = $normal * SEED_SEASON[(int)$day->format('n')];
        $kwh *= (int)$day->format('N') >= 6 ? 1.15 : 0.95; // people are home on weekends
        $kwh *= random_int(88, 112) / 100;
        $rows[] = [$accountId, $day->format('Y-m-d'), round($kwh, 2)];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        $marks = implode(', ', array_fill(0, count($chunk), '(?, ?, ?)'));
        $sql = db_is_pgsql()
            ? "INSERT INTO daily_usage (service_account_id, usage_date, kwh) VALUES $marks ON CONFLICT DO NOTHING"
            : "INSERT IGNORE INTO daily_usage (service_account_id, usage_date, kwh) VALUES $marks";
        db_exec($sql, array_merge(...$chunk));
    }
    return count($rows);
}

/** Make a bill for every finished month that has none. Returns how many were made. */
function issue_due_bills(int $accountId, DateTimeImmutable $today): int
{
    $last = latest_bill($accountId);
    if ($last) {
        $start = (new DateTimeImmutable($last['period_end']))->modify('+1 day');
    } else {
        $first = db_one('SELECT MIN(usage_date) AS d FROM daily_usage WHERE service_account_id = ?', [$accountId])['d'] ?? null;
        if ($first === null) {
            return 0;
        }
        $start = (new DateTimeImmutable($first))->modify('first day of this month');
    }
    $made = 0;
    while (true) {
        $end = $start->modify('last day of this month');
        if ($end >= $today) {
            break; // this month is not over yet
        }
        generate_bill($accountId, $start->format('Y-m-d'), $end->format('Y-m-d'));
        $made++;
        $start = $end->modify('+1 day');
    }
    return $made;
}

/** Run the cycle for the logged-in user's accounts, at most once a day per session. */
function billing_cycle_for_user(int $userId): void
{
    $day = date('Y-m-d');
    if (($_SESSION['cycle_day'] ?? '') === $day) {
        return;
    }
    $_SESSION['cycle_day'] = $day;
    billing_cycle(array_column(db_all('SELECT id FROM service_accounts WHERE user_id = ?', [$userId]), 'id'));
}
