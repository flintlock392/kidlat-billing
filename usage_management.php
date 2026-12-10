<?php
// Usage Management (KIDLAT-12): current period, consumption, cost per kWh, bill for kWh.
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);
page_header('Usage Management', $user, $account);

if (!$account) { no_account_notice(); page_footer(); exit; }
$accId = (int)$account['id'];

$period = current_period($accId);
$rate = rates_on(date('Y-m-d'));
$perKwh = cost_per_kwh($rate);
$soFar = estimate_bill($period['kwh']);
$projected = estimate_bill($period['projected_kwh']);

$days = daily_usage_between($accId, $period['start'], $period['end']);
$labels = array_map(fn($d) => date('j', strtotime($d['usage_date'])), $days);
$values = array_map(fn($d) => (float)$d['kwh'], $days);

$calcKwh = null; $calc = null; $calcError = null;
if (isset($_GET['kwh']) && $_GET['kwh'] !== '') {
    $calcKwh = filter_var($_GET['kwh'], FILTER_VALIDATE_FLOAT);
    if ($calcKwh === false || $calcKwh < 0 || $calcKwh > 100000) {
        $calcError = 'Enter a kWh value between 0 and 100,000.';
        $calcKwh = null;
    } else {
        $calc = estimate_bill($calcKwh);
    }
}
?>
<div class="grid grid-4">
    <section class="card stat">
        <span class="stat-label">Current period</span>
        <span class="stat-value" style="font-size:1.25rem"><?= fmt_date($period['start'], 'M j') ?> – <?= fmt_date($period['end'], 'M j, Y') ?></span>
        <span class="stat-sub"><?= (int)$period['days_left'] ?> day(s) left · last reading <?= fmt_date($period['last_reading'], 'M j') ?></span>
    </section>
    <section class="card stat">
        <span class="stat-label">Consumption so far</span>
        <span class="stat-value" data-test="consumption"><?= kwh($period['kwh'], 1) ?></span>
        <span class="stat-sub"><?= kwh($period['daily_average'], 1) ?>/day average</span>
    </section>
    <section class="card stat">
        <span class="stat-label">Cost per kWh</span>
        <span class="stat-value" data-test="cost-per-kwh"><?= CURRENCY . number_format($perKwh, 4) ?></span>
        <span class="stat-sub">All-in, before promotions</span>
    </section>
    <section class="card stat">
        <span class="stat-label">Bill for kWh so far</span>
        <span class="stat-value" data-test="bill-so-far"><?= money($soFar['total']) ?></span>
        <span class="stat-sub">Projected for full period: <?= money($projected['total']) ?> (~<?= kwh($period['projected_kwh']) ?>)</span>
    </section>
</div>

<section class="card" style="margin-top:20px">
    <h2>Daily consumption this period</h2>
    <?= svg_bar_chart($labels, $values, $values ? count($values) - 1 : null) ?>
    <div class="legend"><span><i style="background:var(--brand)"></i>Latest reading</span><span>Day of month on the horizontal axis</span></div>
</section>

<div class="grid grid-2">
    <section class="card">
        <h2>Cost per kWh breakdown</h2>
        <p class="muted">Rates effective <?= fmt_date($rate['effective_from']) ?>.</p>
        <table>
            <thead><tr><th>Component</th><th class="num">Per kWh</th></tr></thead>
            <tr><td>Generation</td><td class="num"><?= CURRENCY . number_format((float)$rate['generation_rate'], 4) ?></td></tr>
            <tr><td>Transmission</td><td class="num"><?= CURRENCY . number_format((float)$rate['transmission_rate'], 4) ?></td></tr>
            <tr><td>Distribution</td><td class="num"><?= CURRENCY . number_format((float)$rate['distribution_rate'], 4) ?></td></tr>
            <tr><td>System loss</td><td class="num"><?= CURRENCY . number_format((float)$rate['system_loss_rate'], 4) ?></td></tr>
            <?php $energy = (float)$rate['generation_rate'] + (float)$rate['transmission_rate'] + (float)$rate['distribution_rate'] + (float)$rate['system_loss_rate']; ?>
            <tr><td>VAT <?= rtrim(rtrim($rate['vat_percent'], '0'), '.') ?>% on the above</td><td class="num"><?= CURRENCY . number_format($energy * (float)$rate['vat_percent'] / 100, 4) ?></td></tr>
            <tr><td>Universal charge</td><td class="num"><?= CURRENCY . number_format((float)$rate['universal_charge_rate'], 4) ?></td></tr>
            <tr class="total"><td>Total per kWh</td><td class="num"><?= CURRENCY . number_format($perKwh, 4) ?></td></tr>
        </table>
    </section>

    <section class="card">
        <h2>Bill calculator</h2>
        <p class="muted">See what a bill would be for any kWh at today's rates, including promotions you'd qualify for.</p>
        <form method="get" class="inline-form">
            <label>kWh <input type="number" name="kwh" min="0" max="100000" step="0.01" value="<?= e($calcKwh ?? round($period['projected_kwh'])) ?>" required></label>
            <button class="btn btn-primary" type="submit">Calculate</button>
        </form>
        <?php if ($calcError): ?><div class="alert alert-error" style="margin-top:12px"><?= e($calcError) ?></div><?php endif; ?>
        <?php $show = $calc ?? $projected; ?>
        <table style="margin-top:14px" data-test="calculator">
            <?php foreach ($show['lines'] as $l): ?>
                <tr class="<?= $l['type'] === 'promotion' ? 'discount' : '' ?>"><td><?= e($l['label']) ?></td><td class="num"><?= money($l['amount']) ?></td></tr>
            <?php endforeach; ?>
            <tr class="total"><td>Estimated bill for <?= kwh($show['kwh'], 2) ?></td><td class="num"><?= money($show['total']) ?></td></tr>
        </table>
    </section>
</div>
<?php page_footer();
