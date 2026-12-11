<?php
// Page layout for logged-in pages and for the login/registration pages.

const NAV = [
    'dashboard.php'        => ['Dashboard', '▦'],
    'usage_history.php'    => ['Usage History', '▮'],
    'usage_management.php' => ['Usage Management', '◔'],
    'bill_breakdown.php'   => ['Bill Breakdown', '≡'],
    'pay.php'              => ['Pay Bill', '₱'],
    'payment_history.php'  => ['Payment History', '↺'],
    'service_accounts.php' => ['Service Accounts', '⌂'],
    'profile.php'          => ['Settings', '⚙'],
];

function render_flashes(): void
{
    foreach (take_flashes() as $f) {
        echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['message']) . '</div>';
    }
    if (!empty($_SESSION['demo_mail'])) {
        $m = $_SESSION['demo_mail'];
        unset($_SESSION['demo_mail']);
        echo '<div class="demo-mail"><div class="demo-mail-head">📧 Demo inbox — this email would be sent to <strong>' . e($m['to']) . '</strong></div>'
           . '<div class="demo-mail-subject">' . e($m['subject']) . '</div><p>' . e($m['body']) . '</p>'
           . '<a class="btn btn-primary" href="' . e($m['link']) . '">Open link</a></div>';
    }
}

function page_header(string $title, array $user, ?array $account): void
{
    $self = basename($_SERVER['SCRIPT_NAME']);
    $accounts = user_accounts((int)$user['id']);
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<div class="shell">
<aside class="sidebar" id="sidebar">
    <a class="brand" href="dashboard.php"><span class="logo">⚡</span> Kidlat Billing</a>
    <nav>
        <?php foreach (NAV as $file => [$label, $icon]): ?>
            <a href="<?= e($file) ?>" class="<?= $self === $file ? 'active' : '' ?>"><span class="ico"><?= e($icon) ?></span><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="post" action="logout.php" class="logout"><?= csrf_field() ?><button type="submit" class="link-btn">Log out</button></form>
</aside>
<div class="main">
    <header class="topbar">
        <button class="menu-btn" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')" aria-label="Menu">☰</button>
        <h1><?= e($title) ?></h1>
        <div class="topbar-right">
            <?php if (count($accounts) > 1): ?>
            <form method="post" action="service_accounts.php" class="acct-switch">
                <?= csrf_field() ?><input type="hidden" name="action" value="switch">
                <input type="hidden" name="return" value="<?= e($self) ?>">
                <label class="sr-only" for="acct">Service account</label>
                <select id="acct" name="account_id" onchange="this.form.submit()">
                    <?php foreach ($accounts as $a): ?>
                        <option value="<?= (int)$a['id'] ?>" <?= $account && (int)$a['id'] === (int)$account['id'] ? 'selected' : '' ?>><?= e($a['account_number'] . ' · ' . $a['account_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-sm">Switch</button></noscript>
            </form>
            <?php elseif ($account): ?>
                <span class="acct-pill"><?= e($account['account_number']) ?></span>
            <?php endif; ?>
            <span class="user-name"><?= e($user['full_name']) ?></span>
        </div>
    </header>
    <main class="content">
    <?php render_flashes(); ?>
    <?php
}

function page_footer(): void
{
    ?>
    </main>
</div>
</div>
</body>
</html>
    <?php
}

function auth_header(string $title): void
{
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="auth-page">
<main class="auth-card">
    <div class="brand brand-lg"><span class="logo">⚡</span> <?= e(APP_NAME) ?></div>
    <h1><?= e($title) ?></h1>
    <?php render_flashes(); ?>
    <?php
}

function auth_footer(): void
{
    echo "</main>\n</body>\n</html>\n";
}

/** Shown when a logged-in user has no service account linked yet. */
function no_account_notice(): void
{
    echo '<div class="card empty"><h2>No service account linked</h2><p>Link your electricity account to see bills and usage.</p>'
       . '<a class="btn btn-primary" href="service_accounts.php">Link a service account</a></div>';
}