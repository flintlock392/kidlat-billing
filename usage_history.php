<?php
// Usage History (KIDLAT-9): kWh consumed per billing period (chart), month-over-month comparison,
// highlight of the current / most recent billing period.
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);
page_header('Usage History', $user, $account);

if (!$account) { no_account_notice(); page_footer(); exit; }
$accId = (int)$account['id'];

$months = (int)($_GET['months'] ?? 12);
if (!in_array($months, [6, 12, 24], true)) { $months = 12; }

$bills = array_reverse(account_bills($accId, $months + 1)); // one extra for the first comparison
$compareBase = count($bills) > $months ? array_shift($bills) : null;
$period = current_period($accId);

$labels = array_map(fn($b) => date('M y', strtotime($b['period_start'])), $bills);
$values = array_map(fn($b) => (float)$b['kwh_consumed'], $bills);
$hi = $bills ? count($bills) - 1 : null;

$total = array_sum($values);
$avg = $bills ? $total / count($bills) : 0;
$peakIdx = $values ? array_search(max($values), $values, true) : null;
$lowIdx = $values ? array_search(min($values), $values, true) : null;
?>
<section class="card">
    <div class="card-head">
        <h2>kWh consumed per billing period</h2>
        <form method="get" class="inline-form">
            <label class="sr-only" for="months">Range</label>
            <select id="months" name="months" onchange="this.form.submit()">
                <?php foreach ([6, 12, 24] as $m): ?><option value="<?= $m ?>" <?= $m === $months ? 'selected' : '' ?>>Last <?= $m ?> periods</option><?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-sm">Show</button></noscript>
        </form>
    </div>
    <?= svg_bar_chart($labels, $values, $hi) ?>
    <div class="legend"><span><i style="background:var(--brand)"></i>Most recent billing period</span><span><i style="background:#9db7ff"></i>Earlier periods</span></div>
</section>

<div class="grid grid-4">
    <section class="card stat"><span class="stat-label">Total</span><span class="stat-value"><?= kwh($total) ?></span><span class="stat-sub"><?= count($bills) ?> billing periods</span></section>
    <section class="card stat"><span class="stat-label">Monthly average</span><span class="stat-value"><?= kwh($avg) ?></span></section>
    <section class="card stat"><span class="stat-label">Highest</span><span class="stat-value"><?= $peakIdx !== null ? kwh($values[$peakIdx]) : '—' ?></span><span class="stat-sub"><?= $peakIdx !== null ? e(date('F Y', strtotime($bills[$peakIdx]['period_start']))) : '' ?></span></section>
    <section class="card stat"><span class="stat-label">Lowest</span><span class="stat-value"><?= $lowIdx !== null ? kwh($values[$lowIdx]) : '—' ?></span><span class="stat-sub"><?= $lowIdx !== null ? e(date('F Y', strtotime($bills[$lowIdx]['period_start']))) : '' ?></span></section>
</div>

<section class="card" style="margin-top:20px">
    <h2 id="comparison">Month-over-month comparison</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Billing period</th><th class="num">kWh</th><th class="num">Change (kWh)</th><th class="num">Change (%)</th><th class="num">Daily avg</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php
        $rows = $bills;
        $prevOf = [];
        foreach ($rows as $i => $b) { $prevOf[$i] = $i > 0 ? $rows[$i - 1] : $compareBase; }
        // Newest first: the month still in progress (-1) is at the top. It counts as one of the
        // chosen periods, so "last 12" runs from December back to January this month.
        $order = [-1];
        for ($i = count($rows) - 1; $i >= 0; $i--) { $order[] = $i; }
        $order = array_slice($order, 0, $months);
        $perPage = 10;
        $totalPages = max(1, (int)ceil(count($order) / $perPage));
        $pageNo = min($totalPages, max(1, (int)($_GET['page'] ?? 1)));
        foreach (array_slice($order, ($pageNo - 1) * $perPage, $perPage) as $i):
            if ($i === -1): ?>
        <tr>
            <td><?= fmt_date($period['start'], 'M j') ?> – <?= fmt_date($period['end'], 'M j, Y') ?> <span class="badge badge-current">In progress</span></td>
            <td class="num"><?= number_format($period['kwh'], 1) ?></td>
            <td class="num muted" colspan="2">so far (<?= (int)$period['days_with_data'] ?> days)</td>
            <td class="num"><?= number_format($period['daily_average'], 1) ?></td>
            <td class="num muted">—</td><td></td>
        </tr>
        <?php continue; endif;
            $b = $rows[$i]; $p = $prevOf[$i];
            $diff = $p ? (float)$b['kwh_consumed'] - (float)$p['kwh_consumed'] : null;
            $pct = $p ? pct_change((float)$p['kwh_consumed'], (float)$b['kwh_consumed']) : null; ?>
            <tr class="<?= $i === $hi ? 'highlight' : '' ?>">
                <td><?= e(period_label($b)) ?><?= $i === $hi ? ' <span class="badge badge-current">Most recent</span>' : '' ?></td>
                <td class="num"><?= number_format((float)$b['kwh_consumed'], 1) ?></td>
                <td class="num <?= $diff === null ? 'muted' : ($diff > 0 ? 'trend-up' : 'trend-down') ?>"><?= $diff === null ? '—' : ($diff > 0 ? '+' : '') . number_format($diff, 1) ?></td>
                <td class="num <?= $pct === null ? 'muted' : ($pct > 0 ? 'trend-up' : 'trend-down') ?>"><?= $pct === null ? '—' : ($pct > 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '%' ?></td>
                <td class="num"><?= number_format((float)$b['kwh_consumed'] / bill_days($b), 1) ?></td>
                <td class="num"><a href="bill_breakdown.php?bill=<?= (int)$b['id'] ?>"><?= money($b['total_amount']) ?></a></td>
                <td><?= status_badge($b) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php if ($totalPages > 1):
        $from = ($pageNo - 1) * $perPage + 1;
        $to = min(count($order), $pageNo * $perPage);
        $link = fn(int $n) => 'usage_history.php?' . http_build_query(['months' => $months, 'page' => $n]) . '#comparison'; ?>
    <nav class="pager" aria-label="Pages of billing periods">
        <span class="muted">Showing <?= $from ?>–<?= $to ?> of <?= count($order) ?> billing periods</span>
        <span class="pager-links">
            <?php if ($pageNo > 1): ?><a class="btn btn-sm" href="<?= e($link($pageNo - 1)) ?>">← Previous</a><?php endif; ?>
            <?php for ($n = 1; $n <= $totalPages; $n++):
                if ($n === $pageNo): ?><span class="btn btn-sm current" aria-current="page"><?= $n ?></span>
                <?php else: ?><a class="btn btn-sm" href="<?= e($link($n)) ?>"><?= $n ?></a><?php endif;
            endfor; ?>
            <?php if ($pageNo < $totalPages): ?><a class="btn btn-sm" href="<?= e($link($pageNo + 1)) ?>">Next →</a><?php endif; ?>
        </span>
    </nav>
    <?php endif; ?>
</section>
<?php page_footer();
