<?php
// Login (KIDLAT-11)
require_once __DIR__ . '/includes/bootstrap.php';

// Already logged in and just opening the page: go to the dashboard.
// A submitted form is ALWAYS checked, so a wrong password never gets through.
if (current_user() && !is_post()) {
    redirect('dashboard.php');
}

$email = '';
$error = null;
if (is_post()) {
    verify_csrf();
    unset($_SESSION['user_id'], $_SESSION['account_id']); // forget any earlier login before checking
    $email = post('email');
    [$user, $error] = attempt_login($email, $_POST['password'] ?? '');
    if ($user) {
        login_user($user);
        if (count(user_security_keys((int)$user['id'])) < 3) {
            flash('info', 'Set up your security questions in Settings so you can recover your password if you forget it.');
        }
        redirect('dashboard.php');
    }
}

auth_header('Log in');
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if (DEMO_MODE):
    $demoEmail = 'jlcustodio0809@gmail.com';
    $demoPassword = 'lorence09'; ?>
<div class="alert alert-info" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
    <div>
        <strong>Demo account</strong><br>
        Email: <code><?= e($demoEmail) ?></code><br>
        Password: <code><?= e($demoPassword) ?></code>
    </div>
    <button type="button" class="btn btn-sm"
            onclick="document.querySelector('[name=email]').value='<?= e($demoEmail) ?>';document.querySelector('[name=password]').value='<?= e($demoPassword) ?>';">
        Use demo account
    </button>
</div>
<?php endif; ?>
<form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <label>Email
        <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
    </label>
    <label>Password
        <span class="pw-field"><input type="password" name="password" required autocomplete="current-password"><?= password_eye() ?></span>
    </label>
    <button class="btn btn-primary btn-block" type="submit">Log in</button>
</form>
<div class="auth-links" style="align-items: center;">
    <a class="btn btn-sm" href="index.html">← Back</a>
    <span style="display: flex; flex-direction: column; align-items: flex-end; gap: 2px;">
        <a href="forgot_password.php">Forgot password?</a>
        <span>New customer? <a href="register.php">Register</a></span>
    </span>
</div>
<?php auth_footer();