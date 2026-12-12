<?php
// Super admin: every service account, and adding a new one.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

$error = null;
$new = ['account_number' => '', 'meter_number' => '', 'account_name' => '', 'service_address' => ''];

if (is_post()) {
    verify_csrf();
    foreach ($new as $k => $_) { $new[$k] = post($k); }
    $accountNumber = with_prefix($new['account_number'], 'ACC-');
    $meterNumber = with_prefix($new['meter_number'], 'MTR-');
    $ownerId = (int)post('user_id');
    $owner = $ownerId ? db_one('SELECT id FROM users WHERE id = ? AND role = \'user\'', [$ownerId]) : null;
    if ($accountNumber === '' || $meterNumber === '') {
        $error = 'Enter the account and meter number using numbers and dashes only.';
    } elseif (mb_strlen($new['account_name']) < 2 || mb_strlen($new['account_name']) > 120 || mb_strlen($new['service_address']) < 5 || mb_strlen($new['service_address']) > 255) {
        $error = 'Enter an account name and a service address.';
    } elseif ($ownerId && !$owner) {
        $error = 'That user does not exist.';
    } elseif (db_one('SELECT id FROM service_accounts WHERE account_number = ? OR meter_number = ?', [$accountNumber, $meterNumber])) {
        $error = 'That account number or meter number is already in use.';
    } else {
        // A new meter starts with no history: today gets a zero reading, so the daily run continues from here.
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('INSERT INTO service_accounts (user_id, account_name, account_number, meter_number, service_address) VALUES (?, ?, ?, ?, ?)',
                [$owner['id'] ?? null, $new['account_name'], $accountNumber, $meterNumber, $new['service_address']]);
            $id = (int)$pdo->lastInsertId();
            db_exec('INSERT INTO daily_usage (service_account_id, usage_date, kwh) VALUES (?, ?, 0)', [$id, date('Y-m-d')]);
            admin_log($user, 'Account added', $accountNumber . ' / ' . $meterNumber);
            $pdo->commit();
            flash('success', 'Added ' . $accountNumber . '. Enter its meter readings on the account page.');
            redirect('admin_account.php?id=' . $id);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $error = 'That account or meter number was just taken. Try again.';
        }
    }
}

$search = get_param('q');
$rows = array_values(array_filter(all_accounts(), fn($a) => matches($search, [$a['account_name'], $a['account_number'], $a['meter_number'], $a['service_address'], (string)$a['owner_email']])));
[$page, $pager] = paginate($rows, 'service accounts');
$owners = db_all('SELECT id, full_name, email FROM users WHERE role = \'user\' ORDER BY full_name');

page_header('Service Accounts', $user, null);
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<section class="card">
    <h2>All service accounts</h2>
    <form method="get" class="inline-form filter-bar">
        <label>Search <input name="q" value="<?= e($search) ?>" placeholder="Name, number, meter or address"></label>
        <button class="btn btn-primary" type="submit">Apply</button>
    </form>
    <div class="table-wrap">
    <table data-test="accounts">
        <thead><tr><th>Account</th><th>Name and address</th><th>Owner</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($page as $a): ?>
            <tr>
                <td><?= e($a['account_number']) ?><br><span class="hint"><?= e($a['meter_number']) ?></span></td>
                <td><?= e($a['account_name']) ?><br><span class="hint"><?= e($a['service_address']) ?></span></td>
                <td><?= $a['user_id'] !== null ? e($a['owner_email']) : '<span class="muted">Not linked</span>' ?></td>
                <td><a class="btn btn-sm" href="admin_account.php?id=<?= (int)$a['id'] ?>">Manage</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$page): ?><tr><td colspan="4" class="muted">No accounts match.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?= $pager ?>
</section>
<section class="card">
    <h2>Add a service account</h2>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <div class="row-2">
            <label>Account number <?= prefixed_input('account_number', 'ACC-', $new['account_number'], '1000-0007') ?></label>
            <label>Meter number <?= prefixed_input('meter_number', 'MTR-', $new['meter_number'], '50007') ?></label>
        </div>
        <div class="row-2">
            <label>Account name <input name="account_name" value="<?= e($new['account_name']) ?>" required maxlength="120"></label>
            <label>Service address <input name="service_address" value="<?= e($new['service_address']) ?>" required maxlength="255"></label>
        </div>
        <label>Owner
            <select name="user_id"><option value="0">— Not linked yet —</option><?php foreach ($owners as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['full_name'] . ' (' . $o['email'] . ')') ?></option><?php endforeach; ?></select>
        </label>
        <button class="btn btn-primary" type="submit">Add account</button>
    </form>
</section>
<?php page_footer();
