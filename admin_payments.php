<?php
// Super admin: every card payment attempt and every bill settled at the office.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

$method = in_array(get_param('method'), ['card', 'office'], true) ? get_param('method') : '';
$status = in_array(get_param('status'), ['Approved', 'Declined'], true) ? get_param('status') : '';
$search = get_param('q');

$rows = [];
foreach (db_all(
    'SELECT p.*, b.bill_number, a.account_number, u.full_name FROM payments p
       JOIN bills b ON b.id = p.bill_id JOIN service_accounts a ON a.id = b.service_account_id JOIN users u ON u.id = p.user_id'
) as $p) {
    $rows[] = ['when' => $p['created_at'], 'bill' => $p['bill_number'], 'account' => $p['account_number'], 'payer' => $p['full_name'],
        'method' => 'card', 'detail' => $p['card_brand'] . ' ' . $p['card_type'] . ' •••• ' . $p['card_last4'], 'amount' => (float)$p['amount'],
        'status' => $p['status'], 'note' => $p['status'] === 'Declined' ? (string)$p['decline_reason'] : (string)$p['gateway_reference']];
}
// Paid with no approved card payment = paid at the office.
foreach (db_all(
    'SELECT b.bill_number, b.total_amount, b.paid_at, a.account_number, a.account_name FROM bills b
       JOIN service_accounts a ON a.id = b.service_account_id
      WHERE b.status = \'Paid\' AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.bill_id = b.id AND p.status = \'Approved\')'
) as $b) {
    $rows[] = ['when' => $b['paid_at'], 'bill' => $b['bill_number'], 'account' => $b['account_number'], 'payer' => $b['account_name'],
        'method' => 'office', 'detail' => 'At the office', 'amount' => (float)$b['total_amount'], 'status' => 'Approved', 'note' => ''];
}
$rows = array_values(array_filter($rows, fn($r) => ($method === '' || $r['method'] === $method)
    && ($status === '' || $r['status'] === $status)
    && matches($search, [$r['bill'], $r['account'], $r['payer'], $r['note']])));
usort($rows, fn($x, $y) => strcmp((string)$y['when'], (string)$x['when']));

if (get_param('export') === 'csv') {
    send_csv('payments', ['Date', 'Bill', 'Account', 'Paid by', 'Method', 'Amount', 'Status', 'Reference or reason'],
        array_map(fn($r) => [(string)$r['when'], $r['bill'], $r['account'], $r['payer'], $r['detail'], $r['amount'], $r['status'], $r['note']], $rows));
}

$sum = fn(string $m) => array_sum(array_map(fn($r) => $r['method'] === $m && $r['status'] === 'Approved' ? $r['amount'] : 0, $rows));
$declined = count(array_filter($rows, fn($r) => $r['status'] === 'Declined'));
[$page, $pager] = paginate($rows, 'payments');

page_header('Payments', $user, null);
?>
<div class="grid grid-3">
    <section class="card stat"><span class="stat-label">By card</span><span class="stat-value"><?= money($sum('card')) ?></span></section>
    <section class="card stat"><span class="stat-label">At the office</span><span class="stat-value"><?= money($sum('office')) ?></span></section>
    <section class="card stat"><span class="stat-label">Declined attempts</span><span class="stat-value"><?= $declined ?></span></section>
</div>
<section class="card" style="margin-top:20px">
    <div class="card-head">
        <h2>All payments</h2>
        <a class="btn btn-sm" href="<?= e(here(['export' => 'csv', 'page' => ''])) ?>">Download CSV</a>
    </div>
    <form method="get" class="inline-form filter-bar">
        <label>Search <input name="q" value="<?= e($search) ?>" placeholder="Bill, account or name"></label>
        <label>Method <select name="method"><?php foreach (['' => 'All', 'card' => 'Card', 'office' => 'Office'] as $k => $label): ?><option value="<?= $k ?>" <?= $k === $method ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label>Status <select name="status"><?php foreach (['' => 'All', 'Approved' => 'Approved', 'Declined' => 'Declined'] as $k => $label): ?><option value="<?= $k ?>" <?= $k === $status ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-primary" type="submit">Apply</button>
    </form>
    <div class="table-wrap">
    <table data-test="payments">
        <thead><tr><th>Date</th><th>Bill</th><th>Account</th><th>Paid by</th><th>Method</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($page as $r): ?>
            <tr>
                <td><?= fmt_date($r['when'], 'M j, Y g:i A') ?></td>
                <td><?= e($r['bill']) ?></td>
                <td><?= e($r['account']) ?></td>
                <td><?= e($r['payer']) ?></td>
                <td><?= e($r['detail']) ?><?php if ($r['note'] !== ''): ?><br><span class="hint"><?= e($r['note']) ?></span><?php endif; ?></td>
                <td class="num"><?= money($r['amount']) ?></td>
                <td><span class="badge badge-<?= $r['status'] === 'Approved' ? 'approved' : 'declined' ?>"><?= e($r['status']) ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$page): ?><tr><td colspan="7" class="muted">No payments match.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?= $pager ?>
</section>
<?php page_footer();
