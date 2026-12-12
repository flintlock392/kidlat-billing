<?php
// Super admin: electricity rates and promotions. Bills already issued keep their own charges.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

const RATE_FIELDS = [
    'generation_rate'       => 'Generation',
    'transmission_rate'     => 'Transmission',
    'distribution_rate'     => 'Distribution',
    'system_loss_rate'      => 'System loss',
    'universal_charge_rate' => 'Universal charge',
];
$targets = ['total' => 'All energy charges', 'generation' => 'Generation', 'transmission' => 'Transmission', 'distribution' => 'Distribution', 'system_loss' => 'System loss'];
$error = null;

/** A number from the form between 0 and $max, or null. */
function posted_number(string $key, float $max): ?float
{
    $v = filter_var(post($key), FILTER_VALIDATE_FLOAT);
    return $v === false || $v < 0 || $v > $max ? null : $v;
}

function valid_date(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

if (is_post()) {
    verify_csrf();
    $action = post('action');
    if ($action === 'rate') {
        $from = post('effective_from');
        $values = [];
        foreach (RATE_FIELDS as $field => $label) {
            $values[] = posted_number($field, 100);
        }
        $vat = posted_number('vat_percent', 50);
        if (!valid_date($from) || $from < date('Y-m-d')) {
            $error = 'Choose a start date from today onwards.';
        } elseif (in_array(null, $values, true) || $vat === null) {
            $error = 'Enter every rate (0 to 100) and the VAT percent (0 to 50).';
        } elseif (db_one('SELECT id FROM rates WHERE effective_from = ?', [$from])) {
            $error = 'There is already a rate starting on that date.';
        } else {
            db_exec('INSERT INTO rates (effective_from, generation_rate, transmission_rate, distribution_rate, system_loss_rate, universal_charge_rate, vat_percent) VALUES (?, ?, ?, ?, ?, ?, ?)', [$from, ...$values, $vat]);
            admin_log($user, 'Rate added', "Effective $from");
            flash('success', 'New rate saved. It applies from ' . fmt_date($from) . '.');
        }
    } elseif ($action === 'promo') {
        $title = post('title');
        $type = post('discount_type');
        $value = posted_number('discount_value', $type === 'percent' ? 100 : 100000);
        $applies = post('applies_to');
        $maxKwh = post('max_kwh') === '' ? null : posted_number('max_kwh', 100000);
        $from = post('valid_from');
        $to = post('valid_to');
        if (mb_strlen($title) < 3 || mb_strlen($title) > 100) {
            $error = 'Give the promotion a title (3 to 100 characters).';
        } elseif (!in_array($type, ['percent', 'fixed'], true) || !$value || !isset($targets[$applies])) {
            $error = 'Enter the discount type, a value above zero and what it applies to.';
        } elseif (post('max_kwh') !== '' && $maxKwh === null) {
            $error = 'The kWh limit must be a number.';
        } elseif (!valid_date($from) || ($to !== '' && (!valid_date($to) || $to < $from))) {
            $error = 'Check the start and end dates.';
        } else {
            db_exec('INSERT INTO promotions (title, description, discount_type, discount_value, applies_to, max_kwh, valid_from, valid_to, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)',
                [$title, mb_substr(post('description'), 0, 255), $type, $value, $applies, $maxKwh, $from, $to === '' ? null : $to]);
            admin_log($user, 'Promotion added', $title);
            flash('success', 'Promotion added.');
        }
    } elseif ($action === 'toggle') {
        $p = db_one('SELECT id, title, is_active FROM promotions WHERE id = ?', [(int)post('promo_id')]);
        if ($p) {
            db_exec('UPDATE promotions SET is_active = ? WHERE id = ?', [$p['is_active'] ? 0 : 1, $p['id']]);
            admin_log($user, $p['is_active'] ? 'Promotion turned off' : 'Promotion turned on', $p['title']);
            flash('success', $p['title'] . ($p['is_active'] ? ' is now off.' : ' is now on.'));
        }
    }
    if (!$error) {
        redirect('admin_rates.php');
    }
}

$rates = db_all('SELECT * FROM rates ORDER BY effective_from DESC');
$currentRate = rates_on(date('Y-m-d'));
$promos = db_all('SELECT * FROM promotions ORDER BY is_active DESC, id DESC');

page_header('Rates & Promos', $user, null);
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<section class="card">
    <h2>Rates per kWh</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Starts</th><?php foreach (RATE_FIELDS as $label): ?><th class="num"><?= $label ?></th><?php endforeach; ?><th class="num">VAT %</th><th class="num">All-in</th></tr></thead>
        <?php foreach ($rates as $r): ?>
            <tr class="<?= $r['id'] === $currentRate['id'] ? 'highlight' : '' ?>">
                <td><?= fmt_date($r['effective_from']) ?> <?= $r['id'] === $currentRate['id'] ? '<span class="badge badge-current">In use</span>' : '' ?></td>
                <?php foreach (RATE_FIELDS as $field => $label): ?><td class="num"><?= number_format((float)$r[$field], 4) ?></td><?php endforeach; ?>
                <td class="num"><?= number_format((float)$r['vat_percent'], 2) ?></td>
                <td class="num"><?= CURRENCY . number_format(cost_per_kwh($r), 4) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <h3 style="margin-top:20px">Add a new rate</h3>
    <form method="post" class="inline-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="rate">
        <label>Starts <input type="date" name="effective_from" min="<?= date('Y-m-d') ?>" required></label>
        <?php foreach (RATE_FIELDS as $field => $label): ?>
            <label><?= $label ?> <input class="short" type="number" name="<?= $field ?>" min="0" max="100" step="0.0001" value="<?= e($currentRate[$field]) ?>" required></label>
        <?php endforeach; ?>
        <label>VAT % <input class="short" type="number" name="vat_percent" min="0" max="50" step="0.01" value="<?= e($currentRate['vat_percent']) ?>" required></label>
        <button class="btn btn-primary" type="submit">Add rate</button>
    </form>
</section>

<section class="card">
    <h2>Promotions</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Title</th><th>Discount</th><th>Limit</th><th>Valid</th><th>Status</th><th></th></tr></thead>
        <?php foreach ($promos as $p): ?>
            <tr>
                <td><strong><?= e($p['title']) ?></strong><br><span class="hint"><?= e($p['description']) ?></span></td>
                <td><?= $p['discount_type'] === 'percent' ? e((float)$p['discount_value']) . '%' : money($p['discount_value']) ?> off <?= e(strtolower($targets[$p['applies_to']])) ?></td>
                <td><?= $p['max_kwh'] === null ? 'None' : 'Up to ' . kwh($p['max_kwh']) ?></td>
                <td><?= fmt_date($p['valid_from']) ?> – <?= $p['valid_to'] ? fmt_date($p['valid_to']) : 'no end' ?></td>
                <td><span class="badge badge-<?= $p['is_active'] ? 'paid' : 'open' ?>"><?= $p['is_active'] ? 'On' : 'Off' ?></span></td>
                <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="promo_id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm">Turn <?= $p['is_active'] ? 'off' : 'on' ?></button></form></td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <h3 style="margin-top:20px">Add a promotion</h3>
    <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="action" value="promo">
        <div class="row-2">
            <label>Title <input name="title" required maxlength="100"></label>
            <label>Description <input name="description" maxlength="255"></label>
        </div>
        <div class="row-3">
            <label>Type <select name="discount_type"><option value="percent">Percent</option><option value="fixed">Fixed amount</option></select></label>
            <label>Value <input type="number" name="discount_value" min="0.01" step="0.01" required></label>
            <label>Applies to <select name="applies_to"><?php foreach ($targets as $k => $label): ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="row-3">
            <label>kWh limit (optional) <input type="number" name="max_kwh" min="0" step="0.01"></label>
            <label>Valid from <input type="date" name="valid_from" value="<?= date('Y-m-d') ?>" required></label>
            <label>Valid to (optional) <input type="date" name="valid_to"></label>
        </div>
        <button class="btn btn-primary" type="submit">Add promotion</button>
    </form>
</section>
<?php page_footer();
