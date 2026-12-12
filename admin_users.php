<?php
// Super admin: manage the people who can log in.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

$error = null;
$new = ['full_name' => '', 'email' => ''];

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'add') {
        $new = ['full_name' => post('full_name'), 'email' => strtolower(post('email'))];
        if (mb_strlen($new['full_name']) < 2 || mb_strlen($new['full_name']) > 120) {
            $error = 'Enter the full name.';
        } elseif (!filter_var($new['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (db_one('SELECT id FROM users WHERE email = ?', [$new['email']])) {
            $error = 'That email is already registered.';
        } else {
            db_exec('INSERT INTO users (full_name, email, status) VALUES (?, ?, \'pending\')', [$new['full_name'], $new['email']]);
            $target = db_one('SELECT * FROM users WHERE email = ?', [$new['email']]);
            send_password_link($target);
            admin_log($user, 'User added', $new['email']);
            flash('success', 'User added. Link a service account to them from Service Accounts.');
        }
    } else {
        // Only customers can be changed here, never a super admin.
        $target = db_one('SELECT * FROM users WHERE id = ? AND role = \'user\'', [(int)post('user_id')]);
        if (!$target) {
            $error = 'That user does not exist.';
        } elseif ($action === 'deactivate') {
            db_exec('UPDATE users SET status = \'disabled\' WHERE id = ?', [$target['id']]);
            db_exec('UPDATE password_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$target['id']]);
            admin_log($user, 'User deactivated', $target['email']);
            flash('success', $target['full_name'] . ' can no longer log in.');
        } elseif ($action === 'activate' && $target['status'] === 'disabled') {
            $status = $target['password_hash'] ? 'active' : 'pending';
            db_exec('UPDATE users SET status = ? WHERE id = ?', [$status, $target['id']]);
            admin_log($user, 'User reactivated', $target['email']);
            flash('success', $target['full_name'] . ' can use the system again.');
        } elseif ($action === 'unlock') {
            db_exec('UPDATE users SET failed_logins = 0, locked_until = NULL, recovery_failed = 0, recovery_locked_until = NULL WHERE id = ?', [$target['id']]);
            admin_log($user, 'User unlocked', $target['email']);
            flash('success', 'Cleared the login and recovery locks for ' . $target['full_name'] . '.');
        } elseif ($action === 'link' && $target['status'] !== 'disabled') {
            send_password_link($target);
            admin_log($user, 'Password link sent', $target['email']);
            flash('success', 'A password link was sent to ' . $target['email'] . '.');
        } elseif ($action === 'rename') {
            $name = post('full_name');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
                $error = 'Enter the full name.';
            } else {
                db_exec('UPDATE users SET full_name = ? WHERE id = ?', [$name, $target['id']]);
                admin_log($user, 'User renamed', $target['email'] . ' is now "' . $name . '"');
                flash('success', 'Name saved.');
            }
        }
    }
    if (!$error) {
        redirect(here());
    }
}

$search = get_param('q');
$rows = db_all(
    'SELECT u.*, ' . (db_is_pgsql()
        ? 'STRING_AGG(a.account_number, \', \' ORDER BY a.account_number)'
        : 'GROUP_CONCAT(a.account_number ORDER BY a.account_number SEPARATOR \', \')') . ' AS accounts
       FROM users u LEFT JOIN service_accounts a ON a.user_id = u.id
      WHERE u.role = \'user\' GROUP BY u.id ORDER BY u.full_name'
);
$rows = array_values(array_filter($rows, fn($r) => matches($search, [$r['full_name'], $r['email'], (string)$r['accounts']])));
[$page, $pager] = paginate($rows, 'users');

$button = function (int $userId, string $action, string $label, string $confirm = '') {
    return '<form method="post"' . ($confirm ? ' onsubmit="return confirm(' . e(json_encode($confirm)) . ')"' : '') . '>' . csrf_field()
         . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="user_id" value="' . $userId . '">'
         . '<button class="btn btn-sm">' . e($label) . '</button></form>';
};

page_header('Users', $user, null);
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<section class="card">
    <h2>Registered users</h2>
    <form method="get" class="inline-form filter-bar">
        <label>Search <input name="q" value="<?= e($search) ?>" placeholder="Name, email or account"></label>
        <button class="btn btn-primary" type="submit">Apply</button>
    </form>
    <div class="table-wrap">
    <table data-test="users">
        <thead><tr><th>Name</th><th>Accounts</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($page as $r):
            $locked = ($r['locked_until'] && strtotime($r['locked_until']) > time()) || recovery_lock_minutes($r) > 0; ?>
            <tr>
                <td>
                    <form method="post" class="row-form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>">
                        <input name="full_name" value="<?= e($r['full_name']) ?>" maxlength="120" required aria-label="Full name">
                        <button class="btn btn-sm">Save</button>
                    </form>
                    <span class="hint"><?= e($r['email']) ?> · joined <?= fmt_date($r['created_at']) ?></span>
                </td>
                <td><?= $r['accounts'] ? e($r['accounts']) : '<span class="muted">None</span>' ?></td>
                <td>
                    <span class="badge badge-<?= $r['status'] === 'active' ? 'paid' : ($r['status'] === 'pending' ? 'open' : 'overdue') ?>"><?= e(['active' => 'Active', 'pending' => 'Pending', 'disabled' => 'Deactivated'][$r['status']]) ?></span>
                    <?= $locked ? '<span class="badge badge-overdue">Locked</span>' : '' ?>
                </td>
                <td><div class="row-actions">
                    <?php if ($r['status'] === 'disabled'): ?>
                        <?= $button((int)$r['id'], 'activate', 'Reactivate') ?>
                    <?php else: ?>
                        <?= $button((int)$r['id'], 'link', 'Password link') ?>
                        <?php if ($locked): ?><?= $button((int)$r['id'], 'unlock', 'Unlock') ?><?php endif; ?>
                        <?= $button((int)$r['id'], 'deactivate', 'Deactivate', 'Stop ' . $r['full_name'] . ' from logging in?') ?>
                    <?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$page): ?><tr><td colspan="4" class="muted">No users match.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?= $pager ?>
</section>
<section class="card">
    <h2>Add a user</h2>
    <form method="post" class="inline-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="add">
        <label>Full name <input name="full_name" value="<?= e($new['full_name']) ?>" required maxlength="120"></label>
        <label>Email <input type="email" name="email" value="<?= e($new['email']) ?>" required maxlength="190"></label>
        <button class="btn btn-primary" type="submit">Add user</button>
    </form>
    <p class="hint">The user receives a link to set their own password. Users are deactivated, not deleted, so their payment records stay.</p>
</section>
<?php page_footer();
