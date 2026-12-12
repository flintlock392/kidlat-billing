<?php
// Shared by the super admin pages (admin*.php). Every one of them starts with require_admin().
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/seed.php';

const ADMIN_PAGE_SIZE = 10;

function require_admin(): array
{
    $user = current_user();
    if (!$user) {
        flash('info', 'Please log in to continue.');
        redirect('login.php');
    }
    if (!is_superadmin($user)) {
        flash('error', 'That page is for the super admin only.');
        redirect('dashboard.php');
    }
    // Keep every account's readings and bills current, once a day.
    if (($_SESSION['cycle_day'] ?? '') !== date('Y-m-d')) {
        $_SESSION['cycle_day'] = date('Y-m-d');
        billing_cycle();
    }
    return $user;
}

/** Record a change made by the super admin, for the Activity Log. */
function admin_log(array $admin, string $action, string $details): void
{
    db_exec('INSERT INTO admin_log (admin_id, action, details) VALUES (?, ?, ?)', [$admin['id'], $action, mb_substr($details, 0, 255)]);
}

/** A value from the query string, always a string. */
function get_param(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** This page's address with some query values changed (empty ones are left out). */
function here(array $changes = []): string
{
    $query = array_filter(array_merge($_GET, $changes), fn($v) => is_string($v) || is_int($v) ? (string)$v !== '' : false);
    return basename($_SERVER['SCRIPT_NAME']) . ($query ? '?' . http_build_query($query) : '');
}

/** True if the search text appears in any of the values. */
function matches(string $search, array $values): bool
{
    return $search === '' || mb_stripos(implode(' ', $values), $search) !== false;
}

/** Returns [rows on the current page, pager HTML]. */
function paginate(array $rows, string $what): array
{
    $total = count($rows);
    $pages = max(1, (int)ceil($total / ADMIN_PAGE_SIZE));
    $page = max(1, min($pages, (int)get_param('page')));
    $slice = array_slice($rows, ($page - 1) * ADMIN_PAGE_SIZE, ADMIN_PAGE_SIZE);
    $from = $total ? ($page - 1) * ADMIN_PAGE_SIZE + 1 : 0;
    $html = '<div class="pager"><span class="muted">Showing ' . $from . '–' . min($total, $page * ADMIN_PAGE_SIZE) . ' of ' . $total . ' ' . e($what) . '</span>';
    if ($pages > 1) {
        $html .= '<span class="pager-links">';
        if ($page > 1) {
            $html .= '<a class="btn btn-sm" href="' . e(here(['page' => $page - 1])) . '">← Previous</a>';
        }
        for ($n = max(1, $page - 3); $n <= min($pages, $page + 3); $n++) {
            $html .= '<a class="btn btn-sm' . ($n === $page ? ' current' : '') . '" href="' . e(here(['page' => $n])) . '">' . $n . '</a>';
        }
        if ($page < $pages) {
            $html .= '<a class="btn btn-sm" href="' . e(here(['page' => $page + 1])) . '">Next →</a>';
        }
        $html .= '</span>';
    }
    return [$slice, $html . '</div>'];
}

/** Every service account with its owner (owner fields are NULL when nobody has registered it). */
function all_accounts(): array
{
    return db_all(
        'SELECT a.*, u.full_name AS owner_name, u.email AS owner_email, u.status AS owner_status
           FROM service_accounts a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.account_number'
    );
}

/** Calendar years that have at least one bill, newest first (always includes this year). */
function bill_years(): array
{
    $years = array_map('intval', array_column(db_all('SELECT DISTINCT EXTRACT(YEAR FROM period_start) AS y FROM bills'), 'y'));
    $years[] = (int)date('Y');
    $years = array_values(array_unique($years));
    rsort($years);
    return $years;
}

/** Send a file of rows as a CSV download. Text that a spreadsheet would run as a formula is defused. */
function send_csv(string $name, array $header, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach (array_merge([$header], $rows) as $row) {
        $row = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $row);
        fputcsv($out, $row, ',', '"', '');
    }
    fclose($out);
    exit;
}

/** "Mark as paid at the office". Returns an error message, or null when the bill was settled. */
function record_office_payment(array $admin, int $billId): ?string
{
    $bill = db_one('SELECT bill_number, total_amount FROM bills WHERE id = ?', [$billId]);
    if (!$bill) {
        return 'That bill does not exist.';
    }
    // The status condition stops the same bill being settled twice.
    if (db_exec('UPDATE bills SET status = \'Paid\', paid_at = NOW() WHERE id = ? AND status = \'Open\'', [$billId]) !== 1) {
        return 'That bill is already paid.';
    }
    admin_log($admin, 'Office payment', $bill['bill_number'] . ' marked paid, ' . money($bill['total_amount']));
    return null;
}

/** Make a one-time "set / reset password" link and show it in the demo inbox. */
function send_password_link(array $target): void
{
    $new = $target['status'] === 'pending';
    $token = create_password_token((int)$target['id'], $new ? 'set' : 'reset', $new ? 1440 : 60);
    send_demo_mail($target['email'], $new ? 'Set your Kidlat Billing password' : 'Reset your Kidlat Billing password',
        'Hi ' . $target['full_name'] . ', the administrator sent you this link to choose a password. It works once and expires soon.',
        app_url('set_password.php?token=' . $token));
}
