<?php
// Super admin: a record of every change made from the admin pages.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

$search = get_param('q');
$rows = db_all('SELECT l.*, u.full_name FROM admin_log l JOIN users u ON u.id = l.admin_id ORDER BY l.id DESC');
$rows = array_values(array_filter($rows, fn($r) => matches($search, [$r['action'], $r['details'], $r['full_name']])));
[$page, $pager] = paginate($rows, 'entries');

page_header('Activity Log', $user, null);
?>
<section class="card">
    <h2>Activity log</h2>
    <form method="get" class="inline-form filter-bar">
        <label>Search <input name="q" value="<?= e($search) ?>" placeholder="Action or details"></label>
        <button class="btn btn-primary" type="submit">Apply</button>
    </form>
    <div class="table-wrap">
    <table>
        <thead><tr><th>When</th><th>By</th><th>Action</th><th>Details</th></tr></thead>
        <?php foreach ($page as $r): ?>
            <tr><td><?= fmt_date($r['created_at'], 'M j, Y g:i A') ?></td><td><?= e($r['full_name']) ?></td><td><?= e($r['action']) ?></td><td><?= e($r['details']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$page): ?><tr><td colspan="4" class="muted">Nothing recorded yet.</td></tr><?php endif; ?>
    </table>
    </div>
    <?= $pager ?>
</section>
<?php page_footer();
