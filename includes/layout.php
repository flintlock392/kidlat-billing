<?php
// Page layout for logged-in pages and for the login/registration pages.

// The other icons are text characters; there is no reliable one-colour person character.
const PERSON_ICON = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true" style="vertical-align:-2px"><circle cx="12" cy="7" r="5"/><path d="M2.5 22c0-5 4.3-8 9.5-8s9.5 3 9.5 8z"/></svg>';

const NAV = [
    'dashboard.php'        => ['Dashboard', '▦'],
    'usage_history.php'    => ['Usage History', '▮'],
    'usage_management.php' => ['Usage Management', '◔'],
    'bill_breakdown.php'   => ['Bill Breakdown', '≡'],
    'pay.php'              => ['Pay Bill', '₱'],
    'payment_history.php'  => ['Payment History', '↺'],
    'service_accounts.php' => ['Service Accounts', '⌂'],
    'profile.php'          => ['Profile', 'person'],
];

/** The super admin's menu. */
const ADMIN_NAV = [
    'admin.php'          => ['Overview', '▦'],
    'admin_usage.php'    => ['All Usage', '▮'],
    'admin_users.php'    => ['Users', '◉'],
    'admin_accounts.php' => ['Service Accounts', '⌂'],
    'admin_bills.php'    => ['Bills', '≡'],
    'admin_payments.php' => ['Payments', '₱'],
    'admin_rates.php'    => ['Rates & Promos', '%'],
    'admin_log.php'      => ['Activity Log', '↺'],
    'profile.php'        => ['Profile', 'person'],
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
    $admin = is_superadmin($user);
    $nav = $admin ? ADMIN_NAV : NAV;
    if ($self === 'admin_account.php') { $self = 'admin_usage.php'; } // detail page of All Usage
    $accounts = $admin ? [] : user_accounts((int)$user['id']);
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<script>try { if (localStorage.getItem('kidlat-sidebar') === 'collapsed') document.body.classList.add('sidebar-collapsed'); } catch (e) {}</script>
<div class="shell">
<aside class="sidebar" id="sidebar">
    <div class="sidebar-head">
        <a class="brand" href="<?= $admin ? 'admin.php' : 'dashboard.php' ?>" title="Kidlat Billing"><span class="logo">⚡</span><span class="label">Kidlat Billing</span></a>
        <button type="button" class="burger" id="sidebar-burger" aria-label="Collapse menu" aria-expanded="true" onclick="toggleSidebar()">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
    </div>
    <nav>
        <?php foreach ($nav as $file => [$label, $icon]): ?>
            <a href="<?= e($file) ?>" class="<?= $self === $file ? 'active' : '' ?>" title="<?= e($label) ?>"><span class="ico"><?= $icon === 'person' ? PERSON_ICON : e($icon) ?></span><span class="label"><?= e($label) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <div class="logout">
        <button type="button" class="link-btn" title="Log out" onclick="document.getElementById('logout-dialog').showModal()"><span class="ico">⏻</span><span class="label">Log out</span></button>
        <dialog id="logout-dialog" class="modal" aria-labelledby="logout-title">
            <h2 id="logout-title">Are you sure you want to log out?</h2>
            <form method="post" action="logout.php" class="modal-actions"><?= csrf_field() ?>
                <button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Yes, log out</button>
            </form>
        </dialog>
    </div>
</aside>
<script>
function syncBurger() {
    var collapsed = document.body.classList.contains('sidebar-collapsed');
    var b = document.getElementById('sidebar-burger');
    b.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    b.setAttribute('aria-label', collapsed ? 'Expand menu' : 'Collapse menu');
}
function toggleSidebar() {
    // On a phone the sidebar is a slide-in drawer, so the burger simply closes it.
    if (window.matchMedia('(max-width: 760px)').matches) {
        document.getElementById('sidebar').classList.remove('open');
        return;
    }
    var collapsed = document.body.classList.toggle('sidebar-collapsed');
    try { localStorage.setItem('kidlat-sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (e) {}
    syncBurger();
}
syncBurger();
</script>
<div class="main">
    <header class="topbar">
        <button class="menu-btn" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')" aria-label="Menu">☰</button>
        <h1><?= e($title) ?></h1>
        <div class="topbar-right">
            <?php if ($admin): ?><span class="acct-pill">Super admin</span><?php endif; ?>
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