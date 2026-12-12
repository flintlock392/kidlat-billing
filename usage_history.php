<?php
// Usage History (KIDLAT-9): kWh consumed per billing period (chart), month-over-month comparison,
// highlight of the current / most recent billing period.
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);
page_header('Usage History', $user, $account);

if (!$account) { no_account_notice(); page_footer(); exit; }
$accId = (int)$account['id'];

$all = array_reverse(account_bills($accId, 120)); // oldest first
$period = current_period($accId);
$currentYear = (int)substr($period['start'], 0, 4);
$years = array_values(array_unique(array_merge(
    [$currentYear],
    array_map(fn($b) => (int)substr($b['period_start'], 0, 4), $all)
)));
rsort($years);

// One filter for the whole page: a calendar year, or the latest 6 / 12 / 24 billing periods.
$filter = (string)($_GET['filter'] ?? $currentYear);
$recent = ['last6' => 6, 'last12' => 12, 'last24' => 24];
if (!isset($recent[$filter]) && !in_array((int)$filter, $years, true)) { $filter = (string)$currentYear; }
$year = isset($recent[$filter]) ? null : (int)$filter;

// Keys stay the positions in $all, so each month can still be compared with the one before it.
$shown = $year === null
    ? array_slice($all, -$recent[$filter], null, true)
    : array_filter($all, fn($b) => (int)substr($b['period_start'], 0, 4) === $year);
$withCurrent = $year === null || $year === $currentYear; // include the month still in progress
$latestIdx = $all ? count($all) - 1 : null;
$bills = array_values($shown);

$labels = array_map(fn($b) => date('M y', strtotime($b['period_start'])), $bills);
$values = array_map(fn($b) => (float)$b['kwh_consumed'], $bills);
$hiPos = array_search($latestIdx, array_keys($shown), true);
$hi = $hiPos === false ? null : $hiPos;

$total = array_sum($values);
$avg = $bills ? $total / count($bills) : 0;
$peakIdx = $values ? array_search(max($values), $values, true) : null;
$lowIdx = $values ? array_search(min($values), $values, true) : null;

// For a year filter, compare its monthly average with the year before.
$yearBefore = $year === null ? [] : array_map(
    fn($b) => (float)$b['kwh_consumed'],
    array_filter($all, fn($b) => (int)substr($b['period_start'], 0, 4) === $year - 1)
);
$yearChange = $yearBefore && $bills ? pct_change(array_sum($yearBefore) / count($yearBefore), $avg) : null;
?>
<section class="card">
    <div class="card-head">
        <h2>kWh consumed per billing period</h2>
        <!-- Two separate filters: choosing one replaces the other. -->
        <div class="chart-filters">
            <form method="get">
                <label for="filter-year">Year</label>
                <select id="filter-year" name="filter" onchange="this.form.submit()">
                    <?php if ($year === null): ?><option value="" selected disabled>Choose…</option><?php endif; ?>
                    <?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= $year === $y ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
            <form method="get">
                <label for="filter-periods">Periods</label>
                <select id="filter-periods" name="filter" onchange="this.form.submit()">
                    <?php if ($year !== null): ?><option value="" selected disabled>Choose…</option><?php endif; ?>
                    <?php foreach ($recent as $key => $n): ?><option value="<?= $key ?>" <?= $filter === $key ? 'selected' : '' ?>>Last <?= $n ?> periods</option><?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
        </div>
    </div>
    <?= svg_bar_chart($labels, $values, $hi) ?>
    <div class="legend"><?php if ($hi !== null): ?><span><i style="background:var(--brand)"></i>Most recent billing period</span><?php endif; ?><span><i style="background:#9db7ff"></i><?= $hi !== null ? 'Earlier periods' : 'Billing periods' ?></span></div>
</section>

<div class="grid grid-4">
    <section class="card stat"><span class="stat-label">Total</span><span class="stat-value"><?= kwh($total) ?></span><span class="stat-sub"><?= count($bills) ?> billing periods<?= $year === null ? '' : ' in ' . $year ?></span></section>
    <section class="card stat"><span class="stat-label">Monthly average</span><span class="stat-value"><?= kwh($avg) ?></span><?php if ($yearChange !== null): ?><span class="stat-sub <?= $yearChange > 0 ? 'trend-up' : 'trend-down' ?>"><?= ($yearChange > 0 ? '▲ ' : '▼ ') . number_format(abs($yearChange), 1) ?>% vs. <?= $year - 1 ?></span><?php endif; ?></section>
    <section class="card stat"><span class="stat-label">Highest</span><span class="stat-value"><?= $peakIdx !== null ? kwh($values[$peakIdx]) : '—' ?></span><span class="stat-sub"><?= $peakIdx !== null ? e(date('F Y', strtotime($bills[$peakIdx]['period_start']))) : '' ?></span></section>
    <section class="card stat"><span class="stat-label">Lowest</span><span class="stat-value"><?= $lowIdx !== null ? kwh($values[$lowIdx]) : '—' ?></span><span class="stat-sub"><?= $lowIdx !== null ? e(date('F Y', strtotime($bills[$lowIdx]['period_start']))) : '' ?></span></section>
</div>

<section class="card" style="margin-top:20px">
    <h2 id="comparison">Month-over-month comparison<?= $year === null ? '' : ' · ' . $year ?></h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Billing period</th><th class="num">kWh</th><th class="num">Change (kWh)</th><th class="num">Change (%)</th><th class="num">Daily avg</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php
        $rows = $all;
        // Newest first; -1 stands for the month still in progress, at the top when it is included.
        $order = array_merge($withCurrent ? [-1] : [], array_reverse(array_keys($shown)));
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
            $b = $rows[$i]; $p = $rows[$i - 1] ?? null;
            $diff = $p ? (float)$b['kwh_consumed'] - (float)$p['kwh_consumed'] : null;
            $pct = $p ? pct_change((float)$p['kwh_consumed'], (float)$b['kwh_consumed']) : null; ?>
            <tr class="<?= $i === $latestIdx ? 'highlight' : '' ?>">
                <td><?= e(period_label($b)) ?><?= $i === $latestIdx ? ' <span class="badge badge-current">Most recent</span>' : '' ?></td>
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
        $link = fn(int $n) => 'usage_history.php?' . http_build_query(['filter' => $filter, 'page' => $n]) . '#comparison'; ?>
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
