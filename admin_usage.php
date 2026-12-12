<?php
// Super admin: electricity usage of every registered user, one row per service account.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

$years = bill_years();
$year = (int)get_param('year');
if (!in_array($year, $years, true)) { $year = $years[0]; }
$search = get_param('q');
$show = get_param('show') === 'all' ? 'all' : 'registered';

$yearly = [];
foreach (db_all('SELECT service_account_id AS id, SUM(kwh_consumed) AS kwh, COUNT(*) AS months FROM bills WHERE EXTRACT(YEAR FROM period_start) = ? GROUP BY service_account_id', [$year]) as $r) {
    $yearly[(int)$r['id']] = $r;
}

$rows = [];
foreach (all_accounts() as $a) {
    if ($show === 'registered' && $a['user_id'] === null) { continue; }
    if (!matches($search, [$a['owner_name'], $a['owner_email'], $a['account_name'], $a['account_number'], $a['meter_number']])) { continue; }
    $id = (int)$a['id'];
    $period = current_period($id);
    $bills = account_bills($id, 2);
    $last = isset($bills[0]) ? (float)$bills[0]['kwh_consumed'] : null;
    $rows[] = $a + [
        'kwh_now'   => $period['kwh'],
        'daily'     => $period['daily_average'],
        'projected' => $period['projected_kwh'],
        'last_kwh'  => $last,
        'change'    => isset($bills[1]) ? pct_change((float)$bills[1]['kwh_consumed'], $last) : null,
        'year_kwh'  => (float)($yearly[$id]['kwh'] ?? 0),
        'months'    => (int)($yearly[$id]['months'] ?? 0),
        'overdue'   => count(array_filter(open_bills($id), 'is_overdue')),
    ];
}

if (get_param('export') === 'csv') {
    send_csv('usage-' . $year,
        ['User', 'Email', 'Account name', 'Account number', 'Meter number', 'kWh this period', 'Daily average', 'Projected kWh', 'Last billed kWh', "kWh in $year", "Months billed in $year", 'Overdue bills'],
        array_map(fn($r) => [(string)$r['owner_name'], (string)$r['owner_email'], $r['account_name'], $r['account_number'], $r['meter_number'],
            $r['kwh_now'], round($r['daily'], 2), $r['projected'], $r['last_kwh'], $r['year_kwh'], $r['months'], $r['overdue']], $rows));
}

[$page, $pager] = paginate($rows, 'service accounts');

page_header('All Usage', $user, null);
?>
<section class="card">
    <div class="card-head">
        <h2>Usage by user</h2>
        <a class="btn btn-sm" href="<?= e(here(['export' => 'csv', 'page' => ''])) ?>">Download CSV</a>
    </div>
    <form method="get" class="inline-form filter-bar">
        <label>Search <input name="q" value="<?= e($search) ?>" placeholder="Name, email, account or meter"></label>
        <label>Year
            <select name="year"><?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select>
        </label>
        <label>Show
            <select name="show">
                <option value="registered" <?= $show === 'registered' ? 'selected' : '' ?>>Registered users</option>
                <option value="all" <?= $show === 'all' ? 'selected' : '' ?>>All accounts</option>
            </select>
        </label>
        <button class="btn btn-primary" type="submit">Apply</button>
    </form>
    <div class="table-wrap">
    <table data-test="all-usage">
        <thead><tr><th>User</th><th>Account</th><th class="num">This period</th><th class="num">Daily avg</th><th class="num">Last bill</th><th class="num">Change</th><th class="num">Total <?= $year ?></th><th>Bills</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($page as $r): ?>
            <tr>
                <td><?php if ($r['user_id'] !== null): ?><strong><?= e($r['owner_name']) ?></strong><br><span class="hint"><?= e($r['owner_email']) ?></span><?php else: ?><span class="muted">Not registered</span><br><span class="hint"><?= e($r['account_name']) ?></span><?php endif; ?></td>
                <td><?= e($r['account_number']) ?><br><span class="hint"><?= e($r['meter_number']) ?></span></td>
                <td class="num"><?= number_format($r['kwh_now'], 1) ?></td>
                <td class="num"><?= number_format($r['daily'], 1) ?></td>
                <td class="num"><?= $r['last_kwh'] === null ? '—' : number_format($r['last_kwh'], 1) ?></td>
                <td class="num <?= $r['change'] === null ? 'muted' : ($r['change'] > 0 ? 'trend-up' : 'trend-down') ?>"><?= $r['change'] === null ? '—' : ($r['change'] > 0 ? '▲ ' : '▼ ') . number_format(abs($r['change']), 1) . '%' ?></td>
                <td class="num"><?= number_format($r['year_kwh'], 1) ?></td>
                <td><?= $r['overdue'] ? '<span class="badge badge-overdue">' . $r['overdue'] . ' overdue</span>' : '<span class="badge badge-paid">No overdue</span>' ?></td>
                <td><a class="btn btn-sm" href="admin_account.php?id=<?= (int)$r['id'] ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$page): ?><tr><td colspan="9" class="muted">No accounts match.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?= $pager ?>
    <p class="hint">Usage is in kWh. "Change" compares the last two billed months.</p>
</section>
<?php page_footer();
