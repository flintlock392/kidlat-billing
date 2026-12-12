<?php
// Super admin: every bill, its breakdown, and recording payments made at the office.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

if (is_post()) {
    verify_csrf();
    if (post('action') === 'pay') {
        $error = record_office_payment($user, (int)post('bill_id'));
        flash($error ? 'error' : 'success', $error ?? 'Payment recorded.');
    }
    redirect(here());
}

$years = bill_years();
$year = (int)get_param('year');
if (!in_array($year, $years, true)) { $year = 0; }
$status = in_array(get_param('status'), ['open', 'overdue', 'paid'], true) ? get_param('status') : '';
$search = get_param('q');

$rows = db_all(
    'SELECT b.*, a.account_number, a.account_name FROM bills b JOIN service_accounts a ON a.id = b.service_account_id
      ORDER BY b.period_start DESC, a.account_number'
);
$rows = array_values(array_filter($rows, function ($b) use ($year, $status, $search) {
    if ($year && (int)substr($b['period_start'], 0, 4) !== $year) { return false; }
    if ($status === 'open' && $b['status'] !== 'Open') { return false; }
    if ($status === 'paid' && $b['status'] !== 'Paid') { return false; }
    if ($status === 'overdue' && !is_overdue($b)) { return false; }
    return matches($search, [$b['bill_number'], $b['account_number'], $b['account_name']]);
}));

if (get_param('export') === 'csv') {
    send_csv('bills', ['Bill', 'Account', 'Name', 'Period start', 'Period end', 'Due', 'kWh', 'Amount', 'Status', 'Paid at'],
        array_map(fn($b) => [$b['bill_number'], $b['account_number'], $b['account_name'], $b['period_start'], $b['period_end'], $b['due_date'],
            $b['kwh_consumed'], $b['total_amount'], is_overdue($b) ? 'Overdue' : $b['status'], (string)$b['paid_at']], $rows));
}

$total = array_sum(array_column($rows, 'total_amount'));
[$page, $pager] = paginate($rows, 'bills');

$viewId = (int)get_param('bill');
$view = $viewId ? db_one('SELECT b.*, a.account_number, a.account_name, a.service_address FROM bills b JOIN service_accounts a ON a.id = b.service_account_id WHERE b.id = ?', [$viewId]) : null;

page_header('Bills', $user, null);
?>
<?php if ($view): ?>
<section class="card">
    <div class="card-head">
        <h2><?= e($view['bill_number']) ?> · <?= e($view['account_name']) ?></h2>
        <a class="btn btn-sm" href="<?= e(here(['bill' => ''])) ?>">Close</a>
    </div>
    <p class="muted"><?= e($view['account_number']) ?> · <?= e($view['service_address']) ?> · <?= e(period_label($view)) ?> · <?= kwh($view['kwh_consumed'], 1) ?> · due <?= fmt_date($view['due_date']) ?> <?= status_badge($view) ?></p>
    <table>
        <?php foreach (bill_charges($viewId) as $c): ?>
            <tr class="<?= $c['charge_type'] === 'promotion' ? 'discount' : '' ?>"><td><?= e($c['label']) ?></td><td class="num"><?= money($c['amount']) ?></td></tr>
        <?php endforeach; ?>
        <tr class="total"><td>Total</td><td class="num"><?= money($view['total_amount']) ?></td></tr>
    </table>
</section>
<?php endif; ?>
<section class="card">
    <div class="card-head">
        <h2>All bills</h2>
        <a class="btn btn-sm" href="<?= e(here(['export' => 'csv', 'page' => '', 'bill' => ''])) ?>">Download CSV</a>
    </div>
    <form method="get" class="inline-form filter-bar">
        <label>Search <input name="q" value="<?= e($search) ?>" placeholder="Bill, account or name"></label>
        <label>Year <select name="year"><option value="">All years</option><?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></label>
        <label>Status <select name="status"><?php foreach (['' => 'All', 'open' => 'Open', 'overdue' => 'Overdue', 'paid' => 'Paid'] as $k => $label): ?><option value="<?= $k ?>" <?= $k === $status ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-primary" type="submit">Apply</button>
    </form>
    <p class="muted">Total of the bills listed: <strong><?= money($total) ?></strong></p>
    <div class="table-wrap">
    <table data-test="bills">
        <thead><tr><th>Bill</th><th>Account</th><th>Period</th><th class="num">kWh</th><th class="num">Amount</th><th>Due</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($page as $b): ?>
            <tr>
                <td><a href="<?= e(here(['bill' => (int)$b['id']])) ?>"><?= e($b['bill_number']) ?></a></td>
                <td><a href="admin_account.php?id=<?= (int)$b['service_account_id'] ?>"><?= e($b['account_number']) ?></a><br><span class="hint"><?= e($b['account_name']) ?></span></td>
                <td><?= e(period_label($b)) ?></td>
                <td class="num"><?= number_format((float)$b['kwh_consumed'], 1) ?></td>
                <td class="num"><?= money($b['total_amount']) ?></td>
                <td><?= fmt_date($b['due_date']) ?></td>
                <td><?= status_badge($b) ?></td>
                <td><?php if ($b['status'] === 'Open'): ?>
                    <form method="post" onsubmit="return confirm('Record <?= e($b['bill_number']) ?> as paid at the office?')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="bill_id" value="<?= (int)$b['id'] ?>">
                        <button class="btn btn-sm">Mark paid</button>
                    </form>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$page): ?><tr><td colspan="8" class="muted">No bills match.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?= $pager ?>
</section>
<?php page_footer();
