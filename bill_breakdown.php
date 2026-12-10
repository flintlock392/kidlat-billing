<?php
// Bill Breakdown and Charges (KIDLAT-10): generation, transmission, distribution, system loss,
// government taxes & universal charge, relative charge promotions, total amount due.
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);
page_header('Bill Breakdown', $user, $account);

if (!$account) { no_account_notice(); page_footer(); exit; }
$accId = (int)$account['id'];

$bills = account_bills($accId, 24);
$bill = isset($_GET['bill']) ? bill_for_account((int)$_GET['bill'], $accId) : ($bills[0] ?? null);
if (!$bill) {
    echo '<div class="card empty"><h2>No bill found</h2><p>There is no bill to show for this account.</p></div>';
    page_footer(); exit;
}
$charges = bill_charges((int)$bill['id']);
$byType = [];
foreach ($charges as $c) { $byType[$c['charge_type']][] = $c; }
$applied = array_map(fn($c) => $c['label'], $byType['promotion'] ?? []);
$allPromos = promotions_on($bill['period_end']);
$kwhBilled = (float)$bill['kwh_consumed'];
$subtotal = 0.0;
foreach (['generation', 'transmission', 'distribution', 'system_loss'] as $t) {
    foreach ($byType[$t] ?? [] as $c) { $subtotal += (float)$c['amount']; }
}
$discounts = array_sum(array_map(fn($c) => (float)$c['amount'], $byType['promotion'] ?? []));
?>
<section class="card">
    <div class="card-head">
        <h2>Bill <?= e($bill['bill_number']) ?> <?= status_badge($bill) ?></h2>
        <form method="get" class="inline-form">
            <label class="sr-only" for="bill">Billing period</label>
            <select id="bill" name="bill" onchange="this.form.submit()">
                <?php foreach ($bills as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === (int)$bill['id'] ? 'selected' : '' ?>><?= e(date('F Y', strtotime($b['period_start'])) . ' · ' . money($b['total_amount']) . ' · ' . $b['status']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-sm">Show</button></noscript>
        </form>
    </div>
    <dl class="kv">
        <dt>Service account</dt><dd><?= e($account['account_number'] . ' · ' . $account['account_name']) ?></dd>
        <dt>Billing period</dt><dd><?= e(period_label($bill)) ?> (<?= bill_days($bill) ?> days)</dd>
        <dt>Consumption</dt><dd><?= kwh($kwhBilled, 2) ?></dd>
        <dt>Due date</dt><dd><?= fmt_date($bill['due_date'], 'F j, Y') ?></dd>
        <?php if ($bill['status'] === 'Paid'): ?><dt>Paid on</dt><dd><?= fmt_date($bill['paid_at'], 'F j, Y g:i A') ?></dd><?php endif; ?>
    </dl>
</section>

<div class="grid grid-2">
    <section class="card">
        <h2>Charges</h2>
        <table data-test="charges">
            <thead><tr><th>Charge</th><th class="num">Rate / kWh</th><th class="num">Amount</th></tr></thead>
            <tbody>
            <?php foreach (['generation', 'transmission', 'distribution', 'system_loss'] as $t):
                foreach ($byType[$t] ?? [] as $c): ?>
                <tr data-charge="<?= e($t) ?>"><td><?= e($c['label']) ?></td><td class="num"><?= $c['rate'] !== null ? CURRENCY . number_format((float)$c['rate'], 4) : '' ?></td><td class="num"><?= money($c['amount']) ?></td></tr>
            <?php endforeach; endforeach; ?>
            <tr><td><strong>Subtotal</strong></td><td></td><td class="num"><strong><?= money($subtotal) ?></strong></td></tr>
            <?php foreach ($byType['promotion'] ?? [] as $c): ?>
                <tr class="discount" data-charge="promotion"><td><?= e($c['label']) ?></td><td></td><td class="num"><?= money($c['amount']) ?></td></tr>
            <?php endforeach; ?>
            <?php foreach (['government_tax', 'universal_charge'] as $t):
                foreach ($byType[$t] ?? [] as $c): ?>
                <tr data-charge="<?= e($t) ?>"><td><?= e($c['label']) ?></td><td class="num"><?= $c['rate'] !== null ? CURRENCY . number_format((float)$c['rate'], 4) : '' ?></td><td class="num"><?= money($c['amount']) ?></td></tr>
            <?php endforeach; endforeach; ?>
            <tr class="total"><td>Total amount due</td><td></td><td class="num" data-test="total"><?= money($bill['total_amount']) ?></td></tr>
            </tbody>
        </table>
        <?php if ($bill['status'] === 'Open'): ?>
            <p style="margin-top:16px"><a class="btn btn-primary" href="pay.php?bill=<?= (int)$bill['id'] ?>">Pay <?= money($bill['total_amount']) ?></a></p>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Promotions on this bill</h2>
        <?php if ($discounts < 0): ?>
            <p>You saved <strong class="trend-down"><?= money(-$discounts) ?></strong> on this bill.</p>
        <?php endif; ?>
        <?php if (!$allPromos): ?><p class="muted">No promotions were running during this period.</p><?php endif; ?>
        <?php foreach ($allPromos as $p):
            $isApplied = in_array('Promo: ' . $p['title'], $applied, true);
            $target = $p['applies_to'] === 'total' ? 'whole bill' : str_replace('_', ' ', $p['applies_to']) . ' charge';
            $amount = $p['discount_type'] === 'percent' ? rtrim(rtrim($p['discount_value'], '0'), '.') . '% off' : money($p['discount_value']) . ' off'; ?>
            <div class="promo <?= $isApplied ? '' : 'inactive' ?>">
                <strong><?= e($p['title']) ?> — <?= e($amount) ?> the <?= e($target) ?> <?= $isApplied ? '✓ applied' : '' ?></strong>
                <span><?= e($p['description']) ?></span>
                <?php if (!$isApplied && $p['max_kwh'] !== null): ?>
                    <div class="hint">Not applied: this bill used <?= kwh($kwhBilled, 1) ?>; the promo needs <?= kwh($p['max_kwh']) ?> or less (<?= kwh($kwhBilled - (float)$p['max_kwh'], 1) ?> over).</div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
</div>
<?php page_footer();
