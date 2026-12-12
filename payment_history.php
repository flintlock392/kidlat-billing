<?php
// Payment History (KIDLAT-15): past payments with date, card used and amount; payment status;
// records are stored in the database so they persist across sessions.
// Card payments (online attempts) and bills paid at the office are listed separately.
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);
page_header('Payment History', $user, $account);

$scope = ($_GET['scope'] ?? 'account') === 'all' ? 'all' : 'account';
$status = in_array($_GET['status'] ?? '', ['Approved', 'Declined'], true) ? $_GET['status'] : '';

$sql = 'SELECT p.*, b.bill_number, b.period_start, a.account_number
          FROM payments p JOIN bills b ON b.id = p.bill_id JOIN service_accounts a ON a.id = b.service_account_id
         WHERE p.user_id = ?';
$params = [$user['id']];
if ($scope === 'account' && $account) { $sql .= ' AND a.id = ?'; $params[] = $account['id']; }
if ($status) { $sql .= ' AND p.status = ?'; $params[] = $status; }
$sql .= ' ORDER BY p.created_at DESC, p.id DESC';
$rows = db_all($sql, $params);

// Paid at the office: a Paid bill that no card payment was approved for.
$officeRows = [];
if ($status !== 'Declined') { // an office payment is never "declined"
    $sql = 'SELECT b.bill_number, b.period_start, b.total_amount, b.paid_at, a.account_number
              FROM bills b JOIN service_accounts a ON a.id = b.service_account_id
             WHERE a.user_id = ? AND b.status = \'Paid\'
               AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.bill_id = b.id AND p.status = \'Approved\')';
    $params = [$user['id']];
    if ($scope === 'account' && $account) { $sql .= ' AND a.id = ?'; $params[] = $account['id']; }
    $officeRows = db_all($sql . ' ORDER BY b.paid_at DESC, b.id DESC', $params);
}

$cardTotal = array_sum(array_map(fn($r) => $r['status'] === 'Approved' ? (float)$r['amount'] : 0, $rows));
$approvedCount = count(array_filter($rows, fn($r) => $r['status'] === 'Approved'));
$declinedCount = count($rows) - $approvedCount;
$officeTotal = array_sum(array_map(fn($r) => (float)$r['total_amount'], $officeRows));
$lastPaid = max(array_merge(
    [''],
    array_column(array_filter($rows, fn($r) => $r['status'] === 'Approved'), 'created_at'),
    array_column($officeRows, 'paid_at')
));
?>
<div class="grid grid-3">
    <section class="card stat"><span class="stat-label">Total paid</span><span class="stat-value"><?= money($cardTotal + $officeTotal) ?></span><span class="stat-sub"><?= money($cardTotal) ?> by card · <?= money($officeTotal) ?> at the office</span></section>
    <section class="card stat"><span class="stat-label">Bills paid</span><span class="stat-value"><?= $approvedCount + count($officeRows) ?></span><span class="stat-sub"><?= $approvedCount ?> by card · <?= count($officeRows) ?> at the office<?= $declinedCount ? " · $declinedCount declined attempt(s)" : '' ?></span></section>
    <section class="card stat"><span class="stat-label">Last payment</span><span class="stat-value" style="font-size:1.2rem"><?= $lastPaid ? fmt_date($lastPaid, 'M j, Y g:i A') : '—' ?></span></section>
</div>

<section class="card" style="margin-top:20px">
    <div class="card-head">
        <h2>Card payments</h2>
        <form method="get" class="inline-form">
            <select name="scope" aria-label="Accounts" onchange="this.form.submit()">
                <option value="account" <?= $scope === 'account' ? 'selected' : '' ?>>This account<?= $account ? ' (' . e($account['account_number']) . ')' : '' ?></option>
                <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All my accounts</option>
            </select>
            <select name="status" aria-label="Status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                <option value="Approved" <?= $status === 'Approved' ? 'selected' : '' ?>>Approved</option>
                <option value="Declined" <?= $status === 'Declined' ? 'selected' : '' ?>>Declined</option>
            </select>
            <noscript><button class="btn btn-sm">Filter</button></noscript>
        </form>
    </div>
    <?php if (!$rows): ?>
        <p class="muted">No card payments yet.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table data-test="payments">
        <thead><tr><th>Date</th><th>Bill</th><?= $scope === 'all' ? '<th>Account</th>' : '' ?><th>Card used</th><th class="num">Amount</th><th>Status</th><th>Auth code / reason</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= fmt_date($r['created_at'], 'M j, Y g:i A') ?></td>
                <td><?= e($r['bill_number']) ?><div class="hint"><?= fmt_date($r['period_start'], 'F Y') ?></div></td>
                <?= $scope === 'all' ? '<td>' . e($r['account_number']) . '</td>' : '' ?>
                <td><?= e($r['card_brand']) ?> <?= e(ucfirst($r['card_type'])) ?> •••• <?= e($r['card_last4']) ?></td>
                <td class="num"><?= money($r['amount']) ?></td>
                <td><span class="badge badge-<?= strtolower(e($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                <td><?= $r['status'] === 'Approved' ? '<code>' . e($r['authorization_code']) . '</code>' : '<span class="muted">' . e($r['decline_reason']) . '</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>

<?php if ($status !== 'Declined'): ?>
<section class="card" style="margin-top:20px">
    <h2>Paid at the office</h2>
    <?php if (!$officeRows): ?>
        <p class="muted">No bills paid at the office.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table data-test="office-payments">
        <thead><tr><th>Date</th><th>Bill</th><?= $scope === 'all' ? '<th>Account</th>' : '' ?><th>Paid through</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($officeRows as $r): ?>
            <tr>
                <td><?= $r['paid_at'] ? fmt_date($r['paid_at'], 'M j, Y g:i A') : '—' ?></td>
                <td><?= e($r['bill_number']) ?><div class="hint"><?= fmt_date($r['period_start'], 'F Y') ?></div></td>
                <?= $scope === 'all' ? '<td>' . e($r['account_number']) . '</td>' : '' ?>
                <td>Office counter</td>
                <td class="num"><?= money($r['total_amount']) ?></td>
                <td><span class="badge badge-approved">Paid</span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php page_footer();
