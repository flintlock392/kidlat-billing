<?php
// User registration (KIDLAT-11 / KIDLAT-37)
// The customer proves they own an electricity account with its account number + meter number,
// then receives a one-time link to set their password.
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$v = ['full_name' => '', 'email' => '', 'account_number' => '', 'meter_number' => ''];
$errors = [];

if (is_post()) {
    verify_csrf();
    foreach ($v as $k => $_) {
        $v[$k] = post($k);
    }
    $v['email'] = strtolower($v['email']);
    $v['account_number'] = strtoupper($v['account_number']);
    $v['meter_number'] = strtoupper($v['meter_number']);

    if (mb_strlen($v['full_name']) < 2 || mb_strlen($v['full_name']) > 120) {
        $errors['full_name'] = 'Enter your full name.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (db_one('SELECT id FROM users WHERE email = ?', [$v['email']])) {
        $errors['email'] = 'This email is already registered. Log in or reset your password.';
    }
    if ($v['account_number'] === '') {
        $errors['account_number'] = 'Enter the account number printed on your bill.';
    }
    if ($v['meter_number'] === '') {
        $errors['meter_number'] = 'Enter your meter number.';
    }

    $account = null;
    if (!$errors) {
        $account = db_one('SELECT * FROM service_accounts WHERE account_number = ? AND meter_number = ?', [$v['account_number'], $v['meter_number']]);
        if (!$account) {
            $errors['account_number'] = 'We could not find an account with that account number and meter number.';
        } elseif ($account['user_id'] !== null) {
            $errors['account_number'] = 'This service account is already registered to another user.';
        }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('INSERT INTO users (full_name, email, status) VALUES (?, ?, "pending")', [$v['full_name'], $v['email']]);
            $userId = (int)$pdo->lastInsertId();
            // guard against two people linking the same account at once
            $linked = db_exec('UPDATE service_accounts SET user_id = ? WHERE id = ? AND user_id IS NULL', [$userId, $account['id']]);
            if ($linked !== 1) {
                throw new RuntimeException('already linked');
            }
            $token = create_password_token($userId, 'set', 24 * 60);
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            $errors['account_number'] = 'This service account was just registered by someone else.';
        }
        if (!$errors) {
            send_demo_mail($v['email'], 'Set your Kidlat Billing password',
                'Hi ' . $v['full_name'] . ', your account ' . $account['account_number'] . ' is registered. Use this link within 24 hours to set your password.',
                app_url('set_password.php?token=' . $token));
            flash('success', 'Registration received! We sent a link to ' . $v['email'] . ' to set your password.');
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
<p class="muted">You'll need your account number and meter number from a printed bill.</p>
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
    <div class="row-2" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);">
        <label style="min-width: 0;">Account number
            <input name="account_number" value="<?= e($v['account_number']) ?>" placeholder="ACC-1000-0003" required style="width: 100%; min-width: 0;">
        </label>
        <label style="min-width: 0;">Meter number
            <input name="meter_number" value="<?= e($v['meter_number']) ?>" placeholder="MTR-50003" required style="width: 100%; min-width: 0;">
        </label>
    </div>
    <?= field_error($errors, 'account_number') ?><?= field_error($errors, 'meter_number') ?>
    <button class="btn btn-primary btn-block" type="submit">Register</button>
</form>
<div class="auth-links" style="align-items: center;">
    <a class="btn btn-sm" href="index.html">← Back</a>
    <span>Already registered? <a href="login.php">Log in</a></span>
</div>
<?php auth_footer();
