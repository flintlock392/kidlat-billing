<?php
// Manage profile and change password while logged in (KIDLAT-38)
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);

$errors = [];
if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'profile') {
        $name = post('full_name');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['profile'] = 'Enter your full name.';
        } else {
            db_exec('UPDATE users SET full_name = ? WHERE id = ?', [$name, $user['id']]);
            flash('success', 'Profile updated.');
            redirect('profile.php');
        }
    }

    if ($action === 'password') {
        $row = db_one('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        $new = (string)($_POST['new_password'] ?? '');
        if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$row['password_hash'])) {
            $errors['password'] = 'Your current password is incorrect.';
        } elseif ($problem = password_problem($new, (string)($_POST['confirm'] ?? ''))) {
            $errors['password'] = $problem;
        } elseif (password_verify($new, (string)$row['password_hash'])) {
            $errors['password'] = 'Choose a password different from your current one.';
        } else {
            db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('success', 'Your password was changed.');
            redirect('profile.php');
        }
    }
}

page_header('Settings', $user, $account);
?>
<div class="grid grid-2">
    <section class="card">
        <h2>Profile</h2>
        <?php if (isset($errors['profile'])): ?><div class="alert alert-error"><?= e($errors['profile']) ?></div><?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="profile">
            <label>Full name <input name="full_name" value="<?= e($user['full_name']) ?>" required maxlength="120"></label>
            <label>Email <input value="<?= e($user['email']) ?>" disabled></label>
            <button class="btn btn-primary" type="submit">Save profile</button>
        </form>
    </section>
    <section class="card">
        <h2>Change password</h2>
        <?php if (isset($errors['password'])): ?><div class="alert alert-error"><?= e($errors['password']) ?></div><?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <label>Current password <input type="password" name="current_password" required autocomplete="current-password"></label>
            <label>New password <input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
            <?= password_meter('new_password') ?>
            <label>Confirm new password <input type="password" name="confirm" required minlength="8" autocomplete="new-password"></label>
            <p class="hint">A password must have at least 8 characters, a capital letter, a number and a special character.</p>
            <button class="btn btn-primary" type="submit">Change password</button>
        </form>
    </section>
</div>
<?php page_footer();