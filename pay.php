<?php
// Payment (KIDLAT-13): enter card details, choose credit/debit, submit to the payment gateway,
// real-time authorization, approval code or decline reason with retry, bill marked "Paid".
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/payment_gateway.php';
$user = require_login();
$account = current_account($user);

$errors = [];
$bill = null;
$form = ['card_type' => 'credit', 'cardholder_name' => $user['full_name'], 'exp_month' => '', 'exp_year' => ''];

if ($account) {
    $billId = (int)($_POST['bill_id'] ?? $_GET['bill'] ?? 0);
    if ($billId) {
        $bill = db_one('SELECT b.* FROM bills b JOIN service_accounts a ON a.id = b.service_account_id WHERE b.id = ? AND a.user_id = ?', [$billId, $user['id']]);
        if ($bill && (int)$bill['service_account_id'] !== (int)$account['id']) {
            $_SESSION['account_id'] = (int)$bill['service_account_id']; // bill belongs to another of the user's accounts
            $account = current_account($user);
        }
    }
}

// Retry after a decline: keep the name and card type, never the card number or CVV.
if ($bill && isset($_GET['retry'])) {
    $prev = db_one('SELECT card_type, cardholder_name FROM payments WHERE id = ? AND user_id = ? AND bill_id = ?', [(int)$_GET['retry'], $user['id'], $bill['id']]);
    if ($prev) { $form['card_type'] = $prev['card_type']; $form['cardholder_name'] = $prev['cardholder_name']; }
}

if (is_post() && $bill) {
    verify_csrf();
    $card = [
        'card_type'       => post('card_type'),
        'cardholder_name' => post('cardholder_name'),
        'card_number'     => post('card_number'),
        'exp_month'       => post('exp_month'),
        'exp_year'        => post('exp_year'),
        'cvv'             => post('cvv'),
    ];
    $form = array_intersect_key($card, $form);
    $errors = CardValidator::validate($card);
    if (!$errors) {
        $result = process_bill_payment((int)$bill['id'], (int)$user['id'], $card);
        if (isset($result['payment_id'])) {
            redirect('payment_result.php?id=' . $result['payment_id']);
        }
        $errors['general'] = $result['error'];
        $bill = db_one('SELECT * FROM bills WHERE id = ?', [$bill['id']]);
    }
}

page_header('Pay Bill', $user, $account);
if (!$account) { no_account_notice(); page_footer(); exit; }

function err(array $errors, string $k): string
{
    return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
}

// No bill chosen: list open bills
if (!$bill):
    $open = open_bills((int)$account['id']); ?>
    <section class="card">
        <h2>Open bills · <?= e($account['account_number']) ?></h2>
        <?php if (!$open): ?>
            <p class="muted">No open bills on this account. You're all paid up.</p>
            <a class="btn" href="payment_history.php">View payment history</a>
        <?php else: ?>
        <table>
            <thead><tr><th>Bill</th><th>Period</th><th>Due</th><th class="num">Amount</th><th></th></tr></thead>
            <?php foreach ($open as $b): ?>
                <tr><td><?= e($b['bill_number']) ?></td><td><?= e(period_label($b)) ?></td><td><?= fmt_date($b['due_date']) ?> <?= is_overdue($b) ? status_badge($b) : '' ?></td>
                    <td class="num"><?= money($b['total_amount']) ?></td><td class="num"><a class="btn btn-primary btn-sm" href="pay.php?bill=<?= (int)$b['id'] ?>">Pay</a></td></tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </section>
<?php page_footer(); exit; endif;

if ($bill['status'] === 'Paid'): ?>
    <section class="card result result-ok">
        <div class="result-icon">✓</div>
        <h2>Bill <?= e($bill['bill_number']) ?> is already paid</h2>
        <p class="muted">Paid on <?= fmt_date($bill['paid_at'], 'F j, Y g:i A') ?>.</p>
        <a class="btn" href="payment_history.php">View payment history</a>
    </section>
<?php page_footer(); exit; endif; ?>

<div class="grid grid-2">
    <section class="card">
        <h2>Card details</h2>
        <?php if (isset($_GET['retry'])): ?><div class="alert alert-info">Your last attempt was declined. Check the details or try a different card.</div><?php endif; ?>
        <?php if (isset($errors['general'])): ?><div class="alert alert-error"><?= e($errors['general']) ?></div><?php endif; ?>
        <form method="post" class="form" novalidate autocomplete="off" onsubmit="this.querySelector('button[type=submit]').disabled=true;this.querySelector('button[type=submit]').textContent='Authorizing…'">
            <?= csrf_field() ?>
            <input type="hidden" name="bill_id" value="<?= (int)$bill['id'] ?>">
            <fieldset style="border:0;padding:0;margin:0">
                <legend style="font-weight:600;font-size:.9rem;margin-bottom:6px">Card type</legend>
                <div class="radio-group">
                    <label class="radio-card"><input type="radio" name="card_type" value="credit" <?= $form['card_type'] === 'credit' ? 'checked' : '' ?>> Credit card</label>
                    <label class="radio-card"><input type="radio" name="card_type" value="debit" <?= $form['card_type'] === 'debit' ? 'checked' : '' ?>> Debit card</label>
                </div>
                <?= err($errors, 'card_type') ?>
            </fieldset>
            <label>Name on card
                <input name="cardholder_name" value="<?= e($form['cardholder_name']) ?>" required maxlength="120" autocomplete="cc-name">
                <?= err($errors, 'cardholder_name') ?>
            </label>
            <label>Card number
                <input name="card_number" inputmode="numeric" maxlength="23" placeholder="1234 5678 9012 3456" required autocomplete="cc-number"
                       oninput="this.value=this.value.replace(/[^\d]/g,'').replace(/(.{4})/g,'$1 ').trim()">
                <?= err($errors, 'card_number') ?>
            </label>
            <div class="row-3">
                <label>Month
                    <select name="exp_month" required autocomplete="cc-exp-month">
                        <option value="">MM</option>
                        <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= (string)$m === (string)$form['exp_month'] ? 'selected' : '' ?>><?= sprintf('%02d', $m) ?></option><?php endfor; ?>
                    </select>
                </label>
                <label>Year
                    <select name="exp_year" required autocomplete="cc-exp-year">
                        <option value="">YYYY</option>
                        <?php for ($y = (int)date('Y'); $y <= (int)date('Y') + 12; $y++): ?><option value="<?= $y ?>" <?= (string)$y === (string)$form['exp_year'] ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?>
                    </select>
                </label>
                <label>CVV
                    <input name="cvv" inputmode="numeric" maxlength="4" placeholder="123" required autocomplete="cc-csc">
                </label>
            </div>
            <?= err($errors, 'expiry') ?><?= err($errors, 'cvv') ?>
            <button class="btn btn-primary btn-block" type="submit">Pay <?= money($bill['total_amount']) ?></button>
            <p class="hint">🔒 Your card number and CVV are sent to the payment gateway and are never stored. We keep only the last 4 digits for your history.</p>
        </form>
    </section>

    <div class="stack">
        <section class="card">
            <h2>Bill summary</h2>
            <dl class="kv">
                <dt>Bill</dt><dd><?= e($bill['bill_number']) ?></dd>
                <dt>Account</dt><dd><?= e($account['account_number']) ?></dd>
                <dt>Period</dt><dd><?= e(period_label($bill)) ?></dd>
                <dt>Consumption</dt><dd><?= kwh($bill['kwh_consumed'], 2) ?></dd>
                <dt>Due date</dt><dd><?= fmt_date($bill['due_date'], 'F j, Y') ?> <?= status_badge($bill) ?></dd>
                <dt>Amount</dt><dd style="font-size:1.3rem"><?= money($bill['total_amount']) ?></dd>
            </dl>
            <p style="margin-top:12px"><a href="bill_breakdown.php?bill=<?= (int)$bill['id'] ?>">See charges breakdown →</a></p>
        </section>
        <?php if (DEMO_MODE): ?>
        <section class="card">
            <h2>Test cards (simulated gateway)</h2>
            <table class="test-cards">
                <tr><th>Card number</th><th>Result</th></tr>
                <tr><td><code>4111 1111 1111 1111</code></td><td>Approved (Visa)</td></tr>
                <tr><td><code>5555 5555 5555 4444</code></td><td>Approved (Mastercard)</td></tr>
                <tr><td><code>4000 0566 5566 5556</code></td><td>Approved (Visa debit)</td></tr>
                <tr><td><code>4000 0000 0000 9995</code></td><td>Declined: insufficient funds</td></tr>
                <tr><td><code>4000 0000 0000 0002</code></td><td>Declined by bank</td></tr>
                <tr><td><code>4000 0000 0000 0119</code></td><td>Bank unavailable</td></tr>
                <tr><td>CVV <code>000</code></td><td>Declined: incorrect CVV</td></tr>
            </table>
            <p class="hint">Use any future expiry date. Set DEMO_MODE to false in config to hide this box.</p>
        </section>
        <?php endif; ?>
    </div>
</div>
<?php page_footer();
