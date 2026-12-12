<?php
// Service Account Management (KIDLAT-14 / KIDLAT-67): account name, account number, meter number, service address
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/seed.php';
$user = require_login();

$linkError = null;
$v = ['account_number' => '', 'meter_number' => ''];

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'switch') {
        $id = (int)post('account_id');
        if (db_one('SELECT id FROM service_accounts WHERE id = ? AND user_id = ?', [$id, $user['id']])) {
            $_SESSION['account_id'] = $id;
        }
        $return = post('return');
        redirect(array_key_exists($return, NAV) ? $return : 'dashboard.php');
    }

    if ($action === 'link') {
        $v['account_number'] = post('account_number');
        $v['meter_number'] = post('meter_number');
        $accountNumber = with_prefix($v['account_number'], 'ACC-');
        $meterNumber = with_prefix($v['meter_number'], 'MTR-');
        $acc = db_one('SELECT * FROM service_accounts WHERE account_number = ? AND meter_number = ?', [$accountNumber, $meterNumber]);
        $numberTaken = db_one('SELECT id FROM service_accounts WHERE account_number = ?', [$accountNumber]);
        $meterTaken = db_one('SELECT id FROM service_accounts WHERE meter_number = ?', [$meterNumber]);
        if ($accountNumber === '' || $meterNumber === '') {
            $linkError = 'Enter the account number and meter number using numbers and dashes only.';
        } elseif (!$acc && ($numberTaken || $meterTaken)) {
            $linkError = 'That account number or meter number already belongs to a different service account. Check both numbers.';
        } elseif (!$acc) {
            // brand-new account and meter: create it for this user (unique keys stop duplicates)
            $pdo = db();
            $pdo->beginTransaction();
            try {
                db_exec(
                    'INSERT INTO service_accounts (user_id, account_name, account_number, meter_number, service_address) VALUES (?, ?, ?, ?, ?)',
                    [$user['id'], $user['full_name'], $accountNumber, $meterNumber, 'Address not provided yet']
                );
                $newId = (int)$pdo->lastInsertId();
                seed_new_account($newId, $accountNumber, (int)$user['id'], $user['full_name']);
                $pdo->commit();
                $_SESSION['account_id'] = $newId;
                flash('success', 'Added ' . $accountNumber . ' to your profile.');
                redirect('service_accounts.php');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $linkError = 'That account or meter number was just taken. Try again.';
            }
        } elseif ((int)$acc['user_id'] === (int)$user['id']) {
            $linkError = 'This account is already linked to your profile.';
        } elseif ($acc['user_id'] !== null) {
            $linkError = 'This service account is registered to another user.';
        } elseif (db_exec('UPDATE service_accounts SET user_id = ? WHERE id = ? AND user_id IS NULL', [$user['id'], $acc['id']]) === 1) {
            $_SESSION['account_id'] = (int)$acc['id'];
            flash('success', 'Linked ' . $acc['account_number'] . ' (' . $acc['account_name'] . ') to your profile.');
            redirect('service_accounts.php');
        } else {
            $linkError = 'This service account was just registered by someone else.';
        }
    }
}

$account = current_account($user);
$accounts = user_accounts((int)$user['id']);
page_header('Service Accounts', $user, $account);
?>
<div class="grid grid-2">
<?php foreach ($accounts as $a):
    $last = latest_bill((int)$a['id']);
    $isCurrent = $account && (int)$a['id'] === (int)$account['id']; ?>
    <section class="card">
        <div class="card-head">
            <h2><?= e($a['account_name']) ?></h2>
            <?php if ($isCurrent): ?><span class="badge badge-current">Viewing</span><?php endif; ?>
        </div>
        <dl class="kv">
            <dt>Account name</dt><dd><?= e($a['account_name']) ?></dd>
            <dt>Account number</dt><dd><?= e($a['account_number']) ?></dd>
            <dt>Meter number</dt><dd><?= e($a['meter_number']) ?></dd>
            <dt>Service address</dt><dd><?= e($a['service_address']) ?></dd>
            <dt>Latest bill</dt><dd><?= $last ? money($last['total_amount']) . ' ' . status_badge($last) : '—' ?></dd>
        </dl>
        <?php if (!$isCurrent): ?>
        <form method="post" style="margin-top:14px">
            <?= csrf_field() ?><input type="hidden" name="action" value="switch">
            <input type="hidden" name="account_id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="return" value="dashboard.php">
            <button class="btn btn-sm" type="submit">View this account</button>
        </form>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

    <section class="card">
        <h2>Link another service account</h2>
        <p class="muted">Add another property (for example a rest house or a business) using the numbers printed on its bill.</p>
        <?php if ($linkError): ?><div class="alert alert-error"><?= e($linkError) ?></div><?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="link">
            <div class="row-2">
                <label>Account number <?= prefixed_input('account_number', 'ACC-', $v['account_number'], '1000-0004') ?></label>
                <label>Meter number <?= prefixed_input('meter_number', 'MTR-', $v['meter_number'], '50004') ?></label>
            </div>
            <button class="btn btn-primary" type="submit">Link account</button>
        </form>
    </section>
</div>
<?php page_footer();
