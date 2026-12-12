<?php
// Super admin: overview of the whole system.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

if (is_post()) {
    verify_csrf();
    if (post('action') === 'cycle') {
        $done = billing_cycle();
        $text = $done['readings'] . ' reading(s) added, ' . $done['bills'] . ' bill(s) issued';
        admin_log($user, 'Billing run', $text);
        flash('success', 'Billing run finished: ' . $text . '.');
    }
    redirect('admin.php');
}

$users = db_one('SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN status = \'active\' THEN 1 ELSE 0 END), 0) AS active FROM users WHERE role = \'user\'');
$accounts = db_one('SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END), 0) AS free FROM service_accounts');
$monthKwh = (float)db_one('SELECT COALESCE(SUM(kwh), 0) AS k FROM daily_usage WHERE usage_date BETWEEN ? AND ?', [date('Y-m-01'), date('Y-m-t')])['k'];
$money = db_one(
    'SELECT COALESCE(SUM(total_amount), 0) AS billed,
            COALESCE(SUM(CASE WHEN status = \'Paid\' THEN total_amount ELSE 0 END), 0) AS collected,
            COALESCE(SUM(CASE WHEN status = \'Open\' THEN total_amount ELSE 0 END), 0) AS unpaid,
            COALESCE(SUM(CASE WHEN status = \'Open\' AND due_date < ? THEN total_amount ELSE 0 END), 0) AS overdue,
            COALESCE(SUM(CASE WHEN status = \'Open\' AND due_date < ? THEN 1 ELSE 0 END), 0) AS overdue_count
       FROM bills',
    [date('Y-m-d'), date('Y-m-d')]
);
$monthly = array_reverse(db_all('SELECT period_start, SUM(kwh_consumed) AS kwh FROM bills GROUP BY period_start ORDER BY period_start DESC LIMIT 12'));

$top = [];
foreach (all_accounts() as $a) {
    $top[] = $a + ['kwh' => current_period((int)$a['id'])['kwh']];
}
usort($top, fn($x, $y) => $y['kwh'] <=> $x['kwh']);
$top = array_slice($top, 0, 5);

page_header('Overview', $user, null);
?>
<div class="grid grid-4">
    <section class="card stat"><span class="stat-label">Registered users</span><span class="stat-value"><?= (int)$users['n'] ?></span><span class="stat-sub"><?= (int)$users['active'] ?> active</span></section>
    <section class="card stat"><span class="stat-label">Service accounts</span><span class="stat-value"><?= (int)$accounts['n'] ?></span><span class="stat-sub"><?= (int)$accounts['free'] ?> not registered</span></section>
    <section class="card stat"><span class="stat-label">Usage this month</span><span class="stat-value"><?= kwh($monthKwh) ?></span><span class="stat-sub">All accounts, <?= date('F Y') ?></span></section>
    <section class="card stat"><span class="stat-label">Overdue</span><span class="stat-value"><?= money($money['overdue']) ?></span><span class="stat-sub"><?= (int)$money['overdue_count'] ?> bill(s)</span></section>
</div>
<div class="grid grid-3" style="margin-top:20px">
    <section class="card stat"><span class="stat-label">Total billed</span><span class="stat-value"><?= money($money['billed']) ?></span></section>
    <section class="card stat"><span class="stat-label">Collected</span><span class="stat-value"><?= money($money['collected']) ?></span></section>
    <section class="card stat"><span class="stat-label">Not yet paid</span><span class="stat-value"><?= money($money['unpaid']) ?></span></section>
</div>

<section class="card" style="margin-top:20px">
    <h2>Billed usage, all accounts</h2>
    <?= svg_bar_chart(array_map(fn($m) => date('M y', strtotime($m['period_start'])), $monthly), array_map(fn($m) => (float)$m['kwh'], $monthly), $monthly ? count($monthly) - 1 : null) ?>
</section>

<div class="grid grid-2">
    <section class="card">
        <h2>Highest usage this period</h2>
        <table>
            <thead><tr><th>Account</th><th>Holder</th><th class="num">kWh so far</th></tr></thead>
            <?php foreach ($top as $a): ?>
                <tr><td><a href="admin_account.php?id=<?= (int)$a['id'] ?>"><?= e($a['account_number']) ?></a></td><td><?= e($a['account_name']) ?></td><td class="num"><?= number_format($a['kwh'], 1) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </section>
    <section class="card">
        <h2>Billing run</h2>
        <p class="muted">Adds any missing daily readings and issues a bill for every finished month. It also runs by itself once a day; running it twice creates nothing new.</p>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="cycle">
            <button class="btn btn-primary" type="submit">Run billing now</button>
        </form>
    </section>
</div>
<?php page_footer();
