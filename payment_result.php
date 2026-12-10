<?php
// Payment result: approval with authorization code (KIDLAT-87) or decline reason with retry (KIDLAT-88)
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);

$p = db_one(
    'SELECT p.*, b.bill_number, b.status AS bill_status, b.period_start, b.period_end, b.id AS bill_id, a.account_number
       FROM payments p JOIN bills b ON b.id = p.bill_id JOIN service_accounts a ON a.id = b.service_account_id
      WHERE p.id = ? AND p.user_id = ?',
    [(int)($_GET['id'] ?? 0), $user['id']]
);

page_header('Payment Result', $user, $account);
if (!$p) {
    echo '<div class="card empty"><h2>Payment not found</h2><a class="btn" href="payment_history.php">Payment history</a></div>';
    page_footer(); exit;
}
$approved = $p['status'] === 'Approved';
?>
<section class="card result <?= $approved ? 'result-ok' : 'result-bad' ?>" data-test="payment-<?= strtolower($p['status']) ?>">
    <div class="result-icon"><?= $approved ? '✓' : '✕' ?></div>
    <?php if ($approved): ?>
        <h2>Payment approved</h2>
        <p><?= money($p['amount']) ?> paid for bill <?= e($p['bill_number']) ?>. Bill status: <span class="badge badge-paid"><?= e($p['bill_status']) ?></span></p>
        <p class="muted">Authorization code</p>
        <p><span class="auth-code" data-test="auth-code"><?= e($p['authorization_code']) ?></span></p>
    <?php else: ?>
        <h2>Payment declined</h2>
        <p>Reason: <strong data-test="decline-reason"><?= e($p['decline_reason']) ?></strong></p>
        <p class="muted">You were not charged. Bill <?= e($p['bill_number']) ?> is still <span class="badge badge-open"><?= e($p['bill_status']) ?></span>.</p>
    <?php endif; ?>
    <dl class="kv" style="max-width:420px;margin:20px auto;text-align:left">
        <dt>Date</dt><dd><?= fmt_date($p['created_at'], 'F j, Y g:i A') ?></dd>
        <dt>Card</dt><dd><?= e($p['card_brand']) ?> <?= e(ucfirst($p['card_type'])) ?> •••• <?= e($p['card_last4']) ?></dd>
        <dt>Account</dt><dd><?= e($p['account_number']) ?></dd>
        <dt>Reference</dt><dd><code><?= e($p['gateway_reference']) ?></code></dd>
    </dl>
    <?php if ($approved): ?>
        <a class="btn btn-primary" href="dashboard.php">Back to dashboard</a> <a class="btn" href="payment_history.php">Payment history</a>
    <?php elseif ($p['bill_status'] === 'Open'): ?>
        <a class="btn btn-primary" href="pay.php?bill=<?= (int)$p['bill_id'] ?>&amp;retry=<?= (int)$p['id'] ?>">Try again</a> <a class="btn" href="dashboard.php">Back to dashboard</a>
    <?php endif; ?>
</section>
<?php page_footer();
