<?php
// Login / Manage User (KIDLAT-11): registration, set password, forgot password, sessions.

const MAX_FAILED_LOGINS = 5;
const LOCK_MINUTES      = 15;

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $user = db_one('SELECT id, full_name, email, status, role FROM users WHERE id = ? AND status = "active"', [$_SESSION['user_id']]);
        }
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('info', 'Please log in to continue.');
        redirect('login.php');
    }
    // The super admin has no electricity account: only Profile is shared with customers.
    if (is_superadmin($user) && basename($_SERVER['SCRIPT_NAME']) !== 'profile.php') {
        redirect('admin.php');
    }
    billing_cycle_for_user((int)$user['id']); // keep readings and bills current (once a day)
    return $user;
}

function is_superadmin(array $user): bool
{
    return ($user['role'] ?? '') === 'superadmin';
}

/** Service accounts linked to the user. */
function user_accounts(int $userId): array
{
    return db_all('SELECT * FROM service_accounts WHERE user_id = ? ORDER BY id', [$userId]);
}

/** The service account currently selected in the top bar (always one the user owns). */
function current_account(array $user): ?array
{
    $accounts = user_accounts((int)$user['id']);
    if (!$accounts) {
        return null;
    }
    foreach ($accounts as $a) {
        if ((int)$a['id'] === (int)($_SESSION['account_id'] ?? 0)) {
            return $a;
        }
    }
    $_SESSION['account_id'] = (int)$accounts[0]['id'];
    return $accounts[0];
}

/**
 * Validates a password. Returns an error message or null when OK.
 */
function password_problem(string $password, string $confirm): ?string
{
    if (strlen($password) < 8) {
        return 'Password must have at least 8 characters.';
    }
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must have a capital letter, a number and a special character (for example ! @ # $ %).';
    }
    if ($password !== $confirm) {
        return 'The two passwords do not match.';
    }
    return null;
}

/** Attempt login. Returns [user|null, errorMessage|null]. */
function attempt_login(string $email, string $password): array
{
    $generic = 'Incorrect email or password.';
    $user = db_one('SELECT * FROM users WHERE email = ?', [strtolower($email)]);
    if (!$user) {
        password_verify($password, password_hash('timing-equaliser', PASSWORD_DEFAULT)); // same response time as a real check
        return [null, $generic];
    }
    if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $mins = (int)ceil((strtotime($user['locked_until']) - time()) / 60);
        return [null, "Too many failed attempts. Try again in $mins minute(s) or reset your password."];
    }
    // Only someone who knows the password is told that the account was turned off.
    if ($user['status'] === 'disabled' && $user['password_hash'] && password_verify($password, $user['password_hash'])) {
        return [null, 'This account has been deactivated. Please contact the administrator.'];
    }
    if ($user['status'] === 'disabled') {
        return [null, $generic];
    }
    if ($user['status'] !== 'active' || !$user['password_hash']) {
        return [null, 'This account has no password yet. Use the link from your registration email, or "Forgot password".'];
    }
    if (!password_verify($password, $user['password_hash'])) {
        $fails = (int)$user['failed_logins'] + 1;
        if ($fails >= MAX_FAILED_LOGINS) {
            db_exec('UPDATE users SET failed_logins = 0, locked_until = DATE_ADD(NOW(), INTERVAL ' . LOCK_MINUTES . ' MINUTE) WHERE id = ?', [$user['id']]);
            return [null, 'Too many failed attempts. Your account is locked for ' . LOCK_MINUTES . ' minutes.'];
        }
        db_exec('UPDATE users SET failed_logins = ? WHERE id = ?', [$fails, $user['id']]);
        return [null, $generic];
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    db_exec('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$user['id']]);
    return [$user, null];
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    unset($_SESSION['account_id']);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Create a one-time token and return the raw value (only its hash is stored). */
function create_password_token(int $userId, string $purpose, int $validMinutes): string
{
    db_exec('UPDATE password_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [$userId, $purpose]);
    $raw = bin2hex(random_bytes(32));
    db_exec(
        'INSERT INTO password_tokens (user_id, token_hash, purpose, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))',
        [$userId, hash('sha256', $raw), $purpose, $validMinutes]
    );
    return $raw;
}

/** Look up a valid (unused, unexpired) token. */
function find_password_token(string $raw): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $raw)) {
        return null;
    }
    return db_one(
        'SELECT t.*, u.email, u.full_name FROM password_tokens t JOIN users u ON u.id = t.user_id
          WHERE u.status <> "disabled" AND t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > NOW()',
        [hash('sha256', $raw)]
    );
}

function app_url(string $path): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir . '/' . ltrim($path, '/');
}


// ---------- security questions (forgot password) ----------

const MAX_RECOVERY_FAILS    = 5;
const RECOVERY_LOCK_MINUTES = 15;

/** The questions a customer can pick from. Keys are stored in the database, so never rename one. */
const SECURITY_QUESTIONS = [
    'first_pet'        => 'What was the name of your first pet?',
    'birth_city'       => 'In what city or town were you born?',
    'mother_maiden'    => "What is your mother's maiden name?",
    'elementary'       => 'What was the name of your elementary school?',
    'nickname'         => 'What was your childhood nickname?',
    'teacher'          => 'What was the last name of your favorite teacher?',
    'childhood_street' => 'What street did you grow up on?',
    'best_friend'      => 'What is the first name of your childhood best friend?',
    'first_ride'       => 'What was the make and model of your first car or motorcycle?',
    'first_job'        => 'What was the name of your first employer?',
];

/** Answers are compared without caring about capitals, extra spaces or surrounding spaces. */
function normalize_answer(string $answer): string
{
    return preg_replace('/\s+/u', ' ', mb_strtolower(trim($answer)));
}

/** The three question keys and answers sent by the registration / settings form. */
function posted_security(): array
{
    $keys = $_POST['sq_key'] ?? [];
    $answers = $_POST['sq_answer'] ?? [];
    $keys = is_array($keys) ? array_values($keys) : [];
    $answers = is_array($answers) ? array_values($answers) : [];
    $outKeys = $outAnswers = [];
    for ($i = 0; $i < 3; $i++) {
        $outKeys[] = is_string($keys[$i] ?? null) ? $keys[$i] : '';
        $outAnswers[] = is_string($answers[$i] ?? null) ? trim($answers[$i]) : '';
    }
    return [$outKeys, $outAnswers];
}

/** Returns an error message, or null when three different questions each have an answer. */
function security_setup_problem(array $keys, array $answers): ?string
{
    foreach ($keys as $k) {
        if (!isset(SECURITY_QUESTIONS[$k])) {
            return 'Choose three security questions.';
        }
    }
    if (count($keys) !== 3 || count(array_unique($keys)) !== 3) {
        return 'Choose three different security questions.';
    }
    foreach ($answers as $a) {
        if (mb_strlen($a) < 2 || mb_strlen($a) > 100) {
            return 'Answer all three questions (2 to 100 characters each).';
        }
    }
    return null;
}

/** Replace the user's security questions. Call inside a transaction when it matters. */
function save_security_answers(int $userId, array $keys, array $answers): void
{
    db_exec('DELETE FROM security_answers WHERE user_id = ?', [$userId]);
    foreach ($keys as $i => $key) {
        db_exec(
            'INSERT INTO security_answers (user_id, question_key, answer_hash) VALUES (?, ?, ?)',
            [$userId, $key, password_hash(normalize_answer($answers[$i]), PASSWORD_DEFAULT)]
        );
    }
}

/** The user's three question keys in the order they were saved (empty if not set up). */
function user_security_keys(int $userId): array
{
    return array_column(db_all('SELECT question_key FROM security_answers WHERE user_id = ? ORDER BY id', [$userId]), 'question_key');
}

/**
 * Three believable questions for an email that has none, always the same for the same email,
 * so the forgot-password form looks identical whether or not the account exists.
 */
function decoy_question_keys(string $email): array
{
    $keys = array_keys(SECURITY_QUESTIONS);
    usort($keys, fn($a, $b) => strcmp(hash('sha256', $email . $a), hash('sha256', $email . $b)));
    return array_slice($keys, 0, 3);
}

/** True only if all three answers match. Takes the same time whether or not the user exists. */
function check_security_answers(?int $userId, array $answers): bool
{
    static $dummy = null;
    $dummy ??= password_hash('not-a-real-answer', PASSWORD_DEFAULT);
    $hashes = $userId ? db_all('SELECT answer_hash FROM security_answers WHERE user_id = ? ORDER BY id', [$userId]) : [];
    $ok = count($hashes) === 3;
    for ($i = 0; $i < 3; $i++) {
        $match = password_verify(normalize_answer((string)($answers[$i] ?? '')), $hashes[$i]['answer_hash'] ?? $dummy);
        $ok = $ok && $match;
    }
    return $ok;
}

/** Minutes left on a recovery lock (0 = not locked). */
function recovery_lock_minutes(array $user): int
{
    $until = $user['recovery_locked_until'] ?? null;
    $left = $until ? strtotime($until) - time() : 0;
    return $left > 0 ? (int)ceil($left / 60) : 0;
}

function record_recovery_failure(int $userId): void
{
    db_exec('UPDATE users SET recovery_failed = recovery_failed + 1 WHERE id = ?', [$userId]);
    db_exec(
        'UPDATE users SET recovery_failed = 0, recovery_locked_until = DATE_ADD(NOW(), INTERVAL ' . RECOVERY_LOCK_MINUTES . ' MINUTE)
          WHERE id = ? AND recovery_failed >= ' . MAX_RECOVERY_FAILS,
        [$userId]
    );
}

function clear_recovery_failures(int $userId): void
{
    db_exec('UPDATE users SET recovery_failed = 0, recovery_locked_until = NULL WHERE id = ?', [$userId]);
}
