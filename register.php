<?php
// User registration (KIDLAT-11 / KIDLAT-37)
// The customer proves they own an electricity account with its account number + meter number,
// then receives a one-time link to set their password.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/seed.php';

if (current_user()) {
    redirect('dashboard.php');
}

$v = ['full_name' => '', 'email' => '', 'account_number' => '', 'meter_number' => ''];
$errors = [];
$sqKeys = $sqAnswers = [];
$isNewAccount = false;

if (is_post()) {
    verify_csrf();
    foreach ($v as $k => $_) {
        $v[$k] = post($k);
    }
    $v['email'] = strtolower($v['email']);
    $accountNumber = with_prefix($v['account_number'], 'ACC-');
    $meterNumber = with_prefix($v['meter_number'], 'MTR-');

    if (mb_strlen($v['full_name']) < 2 || mb_strlen($v['full_name']) > 120) {
        $errors['full_name'] = 'Enter your full name.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (db_one('SELECT id FROM users WHERE email = ?', [$v['email']])) {
        $errors['email'] = 'This email is already registered. Log in or reset your password.';
    }
    if ($accountNumber === '') {
        $errors['account_number'] = 'Enter the account number printed on your bill, using numbers and dashes only.';
    }
    if ($meterNumber === '') {
        $errors['meter_number'] = 'Enter your meter number, using numbers and dashes only.';
    }

    [$sqKeys, $sqAnswers] = posted_security();
    if ($problem = security_setup_problem($sqKeys, $sqAnswers)) {
        $errors['security'] = $problem;
    }

    $account = null;
    if (!$errors) {
        $byNumber = db_one('SELECT * FROM service_accounts WHERE account_number = ?', [$accountNumber]);
        $byMeter = db_one('SELECT * FROM service_accounts WHERE meter_number = ?', [$meterNumber]);
        if (!$byNumber && !$byMeter) {
            $account = null; // a brand-new account and meter: created below
            $isNewAccount = true;
        } elseif (!$byNumber || !$byMeter || $byNumber['id'] !== $byMeter['id']) {
            $errors['account_number'] = 'That account number or meter number already belongs to a different service account. Check both numbers.';
        } elseif ($byNumber['user_id'] !== null) {
            $errors['account_number'] = 'This service account is already registered to another user.';
        } else {
            $account = $byNumber;
        }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('INSERT INTO users (full_name, email, status) VALUES (?, ?, \'pending\')', [$v['full_name'], $v['email']]);
            $userId = (int)$pdo->lastInsertId();
            if ($isNewAccount) {
                // unique keys on account_number and meter_number stop two people creating the same one
                db_exec(
                    'INSERT INTO service_accounts (user_id, account_name, account_number, meter_number, service_address) VALUES (?, ?, ?, ?, ?)',
                    [$userId, $v['full_name'], $accountNumber, $meterNumber, 'Address not provided yet']
                );
                seed_new_account((int)$pdo->lastInsertId(), $accountNumber, $userId, $v['full_name']);
                $account = ['account_number' => $accountNumber];
            } else {
                // guard against two people linking the same account at once
                $linked = db_exec('UPDATE service_accounts SET user_id = ? WHERE id = ? AND user_id IS NULL', [$userId, $account['id']]);
                if ($linked !== 1) {
                    throw new RuntimeException('already linked');
                }
            }
            save_security_answers($userId, $sqKeys, $sqAnswers);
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
<p class="muted">Enter your account number and meter number from your bill. If they are new, a new service account is created for you.</p>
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
            <?= prefixed_input('account_number', 'ACC-', $v['account_number'], '1000-0003') ?>
        </label>
        <label style="min-width: 0;">Meter number
            <?= prefixed_input('meter_number', 'MTR-', $v['meter_number'], '50003') ?>
        </label>
    </div>
    <?= field_error($errors, 'account_number') ?><?= field_error($errors, 'meter_number') ?>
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
