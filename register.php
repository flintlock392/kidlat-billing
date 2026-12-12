<?php
// User registration (KIDLAT-11 / KIDLAT-37)
// Every registration gets its own new service account: the account and meter numbers are
// created here, never typed. The customer then receives a one-time link to set a password.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/seed.php';

if (current_user()) {
    redirect('dashboard.php');
}

$v = ['full_name' => '', 'email' => ''];
$errors = [];
$sqKeys = $sqAnswers = [];

/**
 * The next account and meter number in order: after ACC-1000-0011 / MTR-50011 come
 * ACC-1000-0012 / MTR-50012. It follows the highest number of either kind, so the pair stays matched.
 */
function next_account_numbers(): array
{
    $last = 0;
    foreach (db_all('SELECT account_number, meter_number FROM service_accounts') as $row) {
        if (preg_match('/^ACC-1000-(\d{4,})$/', $row['account_number'], $m)) {
            $last = max($last, (int)$m[1]);
        }
        if (preg_match('/^MTR-(5\d{4})$/', $row['meter_number'], $m)) {
            $last = max($last, (int)$m[1] - 50000);
        }
    }
    return [sprintf('ACC-1000-%04d', $last + 1), 'MTR-' . (50001 + $last)];
}

if (is_post()) {
    verify_csrf();
    foreach ($v as $k => $_) {
        $v[$k] = post($k);
    }
    $v['email'] = strtolower($v['email']);

    if (mb_strlen($v['full_name']) < 2 || mb_strlen($v['full_name']) > 120) {
        $errors['full_name'] = 'Enter your full name.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (db_one('SELECT id FROM users WHERE email = ?', [$v['email']])) {
        $errors['email'] = 'This email is already registered. Log in or reset your password.';
    }
    [$sqKeys, $sqAnswers] = posted_security();
    if ($problem = security_setup_problem($sqKeys, $sqAnswers)) {
        $errors['security'] = $problem;
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('INSERT INTO users (full_name, email, status) VALUES (?, ?, \'pending\')', [$v['full_name'], $v['email']]);
            $userId = (int)$pdo->lastInsertId();
            [$accountNumber, $meterNumber] = next_account_numbers();
            db_exec(
                'INSERT INTO service_accounts (user_id, account_name, account_number, meter_number, service_address) VALUES (?, ?, ?, ?, ?)',
                [$userId, $v['full_name'], $accountNumber, $meterNumber, 'Address not provided yet']
            );
            seed_new_account((int)$pdo->lastInsertId(), $accountNumber, $userId, $v['full_name']);
            save_security_answers($userId, $sqKeys, $sqAnswers);
            $token = create_password_token($userId, 'set', 24 * 60);
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            error_log('Registration failed: ' . $t->getMessage());
            $errors['general'] = 'Registration did not go through. Please try again.';
        }
        if (!$errors) {
            send_demo_mail($v['email'], 'Set your Kidlat Billing password',
                'Hi ' . $v['full_name'] . ', your account ' . $accountNumber . ' (meter ' . $meterNumber . ') is registered. Use this link within 24 hours to set your password.',
                app_url('set_password.php?token=' . $token));
            flash('success', 'Registration received! Your account number is ' . $accountNumber . ' and your meter number is ' . $meterNumber . '. We sent a link to ' . $v['email'] . ' to set your password.');
            redirect('login.php');
        }
    }
}

function field_error(array $errors, string $k): string
{
    return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
}

auth_header('Create your account');
?>
<p class="muted">A new electricity account is created for you, with its own account and meter numbers.</p>
<?php if (isset($errors['general'])): ?><div class="alert alert-error"><?= e($errors['general']) ?></div><?php endif; ?>
<form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <label>Full name
        <input name="full_name" value="<?= e($v['full_name']) ?>" required maxlength="120" autocomplete="name">
        <?= field_error($errors, 'full_name') ?>
    </label>
    <label>Email
        <input type="email" name="email" value="<?= e($v['email']) ?>" required autocomplete="email">
        <?= field_error($errors, 'email') ?>
    </label>
    <h2 class="form-section">Security questions</h2>
    <p class="hint">Choose three questions only you can answer. You will need them if you forget your password. Answers are not case sensitive.</p>
    <?= security_question_fields($sqKeys, $sqAnswers) ?>
    <?= field_error($errors, 'security') ?>
    <button class="btn btn-primary btn-block" type="submit">Register</button>
</form>
<div class="auth-links" style="align-items: center;">
    <a class="btn btn-sm" href="index.html">← Back</a>
    <span>Already registered? <a href="login.php">Log in</a></span>
</div>
<?php auth_footer();
