<?php
// Forgot password (KIDLAT-39): confirm the email, answer the account's three security
// questions, and only then receive a one-time reset link.
require_once __DIR__ . '/includes/bootstrap.php';

$email = '';
$error = null;
$questions = null; // set once the questions are shown (step 2)

if (is_post()) {
    verify_csrf();
    $email = strtolower(post('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } else {
        $user = db_one('SELECT id, full_name, email, status, recovery_locked_until FROM users WHERE email = ?', [$email]);
        $keys = $user && $user['status'] !== 'disabled' ? user_security_keys((int)$user['id']) : [];
        if (count($keys) !== 3) {
            // Unknown email, or an account with no questions yet: show believable decoys so the
            // form looks the same either way. Their answers can never match.
            $keys = decoy_question_keys($email);
            $userId = null;
        } else {
            $userId = (int)$user['id'];
        }
        $questions = array_map(fn($k) => SECURITY_QUESTIONS[$k], $keys);

        if (post('step') === 'answers') {
            $given = $_POST['answer'] ?? [];
            $given = is_array($given) ? array_values($given) : [];
            $given = array_map(fn($a) => is_string($a) ? trim($a) : '', array_pad(array_slice($given, 0, 3), 3, ''));

            if (in_array('', $given, true)) {
                $error = 'Answer all three questions.';
            } elseif ($userId !== null && ($mins = recovery_lock_minutes($user)) > 0) {
                $error = "Too many wrong answers. Try again in $mins minute(s).";
            } elseif (check_security_answers($userId, $given)) {
                clear_recovery_failures($userId);
                $purpose = $user['status'] === 'pending' ? 'set' : 'reset';
                $token = create_password_token($userId, $purpose, 60);
                send_demo_mail($user['email'], 'Reset your Kidlat Billing password',
                    'Hi ' . $user['full_name'] . ', your security answers were correct. Use this link to choose a new password. It works once and expires in 1 hour. If you did not ask for this, ignore this email.',
                    app_url('set_password.php?token=' . $token));
                flash('success', 'Your answers are correct. A password reset link has been sent to ' . $email . '.');
                redirect('forgot_password.php');
            } else {
                if ($userId !== null) {
                    record_recovery_failure($userId);
                }
                $error = 'Those answers do not match our records. Check them and try again.';
            }
        }
    }
}

auth_header('Forgot password');
?>
<?php if ($questions === null): ?>
<p class="muted">Enter your email. We will then ask the three security questions you chose when you registered.</p>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="step" value="email">
    <label>Email
        <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
    </label>
    <button class="btn btn-primary btn-block" type="submit">Continue</button>
</form>
<?php else: ?>
<p class="muted">Answer the three security questions for <strong><?= e($email) ?></strong>. Answers are not case sensitive.</p>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form" novalidate autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="step" value="answers">
    <input type="hidden" name="email" value="<?= e($email) ?>">
    <?php foreach ($questions as $i => $q): ?>
    <label><?= e($q) ?>
        <input name="answer[]" required maxlength="100" autocomplete="off"<?= $i === 0 ? ' autofocus' : '' ?>>
    </label>
    <?php endforeach; ?>
    <button class="btn btn-primary btn-block" type="submit">Verify and send reset link</button>
</form>
<?php endif; ?>
<div class="auth-links"><a href="login.php">Back to login</a><?php if ($questions !== null): ?><a href="forgot_password.php">Use a different email</a><?php endif; ?></div>
<?php auth_footer();
