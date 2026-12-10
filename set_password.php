<?php
// Set password after registration, or choose a new one after "forgot password" (KIDLAT-38, KIDLAT-39)
require_once __DIR__ . '/includes/bootstrap.php';

$raw = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$token = find_password_token($raw);
$error = null;

if ($token && is_post()) {
    verify_csrf();
    $password = $_POST['password'] ?? '';
    $error = password_problem(is_string($password) ? $password : '', (string)($_POST['confirm'] ?? ''));
    if (!$error) {
        $pdo = db();
        $pdo->beginTransaction();
        $used = db_exec('UPDATE password_tokens SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$token['id']]);
        if ($used === 1) {
            db_exec('UPDATE users SET password_hash = ?, status = "active", failed_logins = 0, locked_until = NULL WHERE id = ?',
                [password_hash($password, PASSWORD_DEFAULT), $token['user_id']]);
            $pdo->commit();
            flash('success', $token['purpose'] === 'set'
                ? 'Your password is set. You can now log in.'
                : 'Your password was changed. Log in with your new password.');
            redirect('login.php');
        }
        $pdo->rollBack();
        $token = null;
    }
}

auth_header($token && $token['purpose'] === 'reset' ? 'Choose a new password' : 'Set your password');

if (!$token): ?>
    <div class="alert alert-error">This link is invalid, already used, or expired.</div>
    <p><a class="btn btn-block" href="forgot_password.php">Request a new link</a></p>
<?php else: ?>
    <p class="muted">For <strong><?= e($token['email']) ?></strong>. Use at least 8 characters with a letter and a number.</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($raw) ?>">
        <label>New password
            <input type="password" name="password" required minlength="8" autocomplete="new-password" autofocus>
        </label>
        <label>Confirm password
            <input type="password" name="confirm" required minlength="8" autocomplete="new-password">
        </label>
        <button class="btn btn-primary btn-block" type="submit">Save password</button>
    </form>
<?php endif;
auth_footer();
