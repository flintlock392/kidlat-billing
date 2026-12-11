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
            $user = db_one('SELECT id, full_name, email, status FROM users WHERE id = ? AND status = "active"', [$_SESSION['user_id']]);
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
    return $user;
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
          WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > NOW()',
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
