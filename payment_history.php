<?php
// Payment History (KIDLAT-15): past payments with date, card used and amount; payment status;
// records are stored in the database so they persist across sessions.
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

$paidTotal = array_sum(array_map(fn($r) => $r['status'] === 'Approved' ? (float)$r['amount'] : 0, $rows));
$approvedCount = count(array_filter($rows, fn($r) => $r['status'] === 'Approved'));
?>
<div class="grid grid-3">
    <section class="card stat"><span class="stat-label">Total paid</span><span class="stat-value"><?= money($paidTotal) ?></span><span class="stat-sub"><?= $approvedCount ?> approved payment(s)</span></section>
    <section class="card stat"><span class="stat-label">Attempts shown</span><span class="stat-value"><?= count($rows) ?></span><span class="stat-sub"><?= count($rows) - $approvedCount ?> declined</span></section>
    <section class="card stat"><span class="stat-label">Last payment</span><span class="stat-value" style="font-size:1.2rem"><?= $rows ? fmt_date($rows[0]['created_at'], 'M j, Y g:i A') : '—' ?></span></section>
</div>

<section class="card" style="margin-top:20px">
    <div class="card-head">
        <h2>Past payments</h2>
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
        <p class="muted">No payments yet.</p>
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
<?php page_footer();
