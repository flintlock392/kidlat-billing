<?php
// One-click installer: creates the database, tables and sample data.
// Browser: open setup.php and press the button.   CLI: php setup.php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/billing.php';
require_once __DIR__ . '/includes/seed.php';

function install(): array
{
    run_schema();
    return seed_database();
}

if (PHP_SAPI === 'cli') {
    $info = install();
    echo "Database '" . DB_NAME . "' installed with sample data.\n";
    foreach ($info as $k => $v) { echo ucfirst($k) . ": $v\n"; }
    exit;
}

session_start();
$message = null; $error = null; $info = [];
if (!ALLOW_SETUP) {
    $error = 'Setup is disabled. Set ALLOW_SETUP to true in config/config.php to reinstall.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['setup_csrf'] ?? '', $_POST['csrf'] ?? '')) {
        $error = 'Session expired, please try again.';
    } else {
        try {
            $info = install();
            $message = 'Installed! The database "' . DB_NAME . '" was created with sample data.';
        } catch (Throwable $t) {
            $error = 'Setup failed: ' . $t->getMessage();
        }
    }
}
$_SESSION['setup_csrf'] = bin2hex(random_bytes(16));
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
<main class="auth-card">
    <div class="brand brand-lg"><span class="logo">⚡</span> <?= e(APP_NAME) ?></div>
    <h1>Install the database</h1>
    <?php if ($message): ?>
        <div class="alert alert-success"><?= e($message) ?></div>
        <p><strong>Super admin login:</strong> <?= e($info['login']) ?></p>
        <p><strong>Try registering:</strong> <?= e($info['register']) ?></p>
        <p class="muted">For safety, set <code>ALLOW_SETUP</code> to <code>false</code> in <code>config/config.php</code> now.</p>
        <a class="btn btn-primary btn-block" href="login.php">Go to login</a>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <p>This creates the database <code><?= e(DB_NAME) ?></code> on <code><?= e(DB_HOST) ?></code>, builds all tables and loads 12 months of sample usage, bills and payments.</p>
        <p class="alert alert-warn">If the database already exists, <strong>all its data will be erased</strong>.</p>
        <?php if (ALLOW_SETUP): ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['setup_csrf']) ?>">
            <button class="btn btn-primary btn-block" type="submit">Install / reset database</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
