<?php
// Dashboard (KIDLAT-8): amount due & due date, charges breakdown, bill status,
// current period consumption, consumption trend vs last month, daily average usage.
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$account = current_account($user);
page_header('Dashboard', $user, $account);

if (!$account) { no_account_notice(); page_footer(); exit; }
$accId = (int)$account['id'];

$bills = account_bills($accId, 2);
$latest = $bills[0] ?? null;
$previous = $bills[1] ?? null;
$open = open_bills($accId);
$amountDue = array_sum(array_map(fn($b) => (float)$b['total_amount'], $open));
$nextDue = $open[0] ?? null;
$overdue = array_values(array_filter($open, 'is_overdue')); // oldest first
$overdueTotal = array_sum(array_map(fn($b) => (float)$b['total_amount'], $overdue));
$otherOverdue = (int)db_one(
    'SELECT COUNT(*) AS n FROM bills b JOIN service_accounts a ON a.id = b.service_account_id
      WHERE a.user_id = ? AND a.id <> ? AND b.status = \'Open\' AND b.due_date < ?',
    [$user['id'], $accId, date('Y-m-d')]
)['n'];
$charges = $latest ? bill_charges((int)$latest['id']) : [];
$period = current_period($accId);
$trend = ($latest && $previous) ? pct_change((float)$previous['kwh_consumed'], (float)$latest['kwh_consumed']) : null;
$lastAvg = $latest ? (float)$latest['kwh_consumed'] / bill_days($latest) : 0;
$progress = $period['days_in_period'] ? min(100, $period['days_with_data'] / $period['days_in_period'] * 100) : 0;
?>
<div class="grid grid-3 dash-grid">
    <section class="card hero stat">
        <span class="stat-label">Amount due</span>
        <span class="stat-value" data-test="amount-due"><?= money($amountDue) ?></span>
        <?php if ($nextDue): ?>
            <span class="stat-sub">Due <strong data-test="due-date"><?= fmt_date($nextDue['due_date'], 'F j, Y') ?></strong>
                <?= is_overdue($nextDue) ? '· <strong>overdue</strong>' : '' ?>
                <?= count($open) > 1 ? '· ' . count($open) . ' open bills' : '' ?></span>
            <div style="margin-top:12px"><a class="btn" href="pay.php?bill=<?= (int)$nextDue['id'] ?>">Pay now</a></div>
        <?php else: ?>
            <span class="stat-sub">You're all paid up. 🎉</span>
        <?php endif; ?>
    </section>

    <section class="card stat">
        <span class="stat-label">Bill status</span>
        <?php if ($overdue): ?>
            <span class="stat-value" data-test="bill-status"><?= status_badge($overdue[0]) ?></span>
            <span class="stat-sub overdue-head"><?= count($overdue) ?> overdue bill<?= count($overdue) > 1 ? 's' : '' ?> · <?= money($overdueTotal) ?></span>
            <ul class="overdue-list" data-test="overdue-bills">
                <?php foreach (array_slice($overdue, 0, 3) as $b): ?>
                    <li><a href="pay.php?bill=<?= (int)$b['id'] ?>"><?= fmt_date($b['period_start'], 'M Y') ?></a>
                        <span>due <?= fmt_date($b['due_date'], 'M j') ?></span> <strong><?= money($b['total_amount']) ?></strong></li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($overdue) > 3): ?><span class="stat-sub"><a href="pay.php">+ <?= count($overdue) - 3 ?> more overdue</a></span><?php endif; ?>
        <?php elseif ($latest): ?>
            <span class="stat-value" data-test="bill-status"><?= status_badge($latest) ?></span>
            <span class="stat-sub">Bill <?= e($latest['bill_number']) ?> · <?= e(period_label($latest)) ?></span>
            <span class="stat-sub"><?= $latest['status'] === 'Paid' ? 'Paid on ' . fmt_date($latest['paid_at']) : 'Due ' . fmt_date($latest['due_date']) ?></span>
        <?php else: ?>
            <span class="stat-sub">No bills yet.</span>
        <?php endif; ?>
        <?php if ($otherOverdue): ?><span class="stat-sub overdue-head">+ <?= $otherOverdue ?> overdue on your other account<?= $otherOverdue > 1 ? 's' : '' ?></span><?php endif; ?>
        <?= status_guide() ?>
    </section>

    <section class="card stat">
        <span class="stat-label">Consumption trend vs. last month</span>
        <?php if ($trend !== null): ?>
            <span class="stat-value <?= $trend > 0 ? 'trend-up' : 'trend-down' ?>" data-test="trend"><?= $trend > 0 ? '▲' : ($trend < 0 ? '▼' : '') ?> <?= number_format(abs($trend), 1) ?>%</span>
            <span class="stat-sub"><?= kwh($latest['kwh_consumed'], 1) ?> in <?= fmt_date($latest['period_start'], 'F') ?> vs <?= kwh($previous['kwh_consumed'], 1) ?> in <?= fmt_date($previous['period_start'], 'F') ?></span>
            <span class="stat-sub"><?= $trend > 0 ? 'You used more electricity than the month before.' : 'Nice — you used less than the month before.' ?></span>
        <?php else: ?>
            <span class="stat-sub">Need two billing periods to compare.</span>
        <?php endif; ?>
    </section>

    <section class="card stat">
        <span class="stat-label">Current period consumption</span>
        <span class="stat-value" data-test="current-kwh"><?= kwh($period['kwh'], 1) ?></span>
        <span class="stat-sub"><?= fmt_date($period['start'], 'M j') ?> – <?= fmt_date($period['end'], 'M j, Y') ?> · <?= (int)$period['days_with_data'] ?> of <?= (int)$period['days_in_period'] ?> days read</span>
        <div class="progress" aria-hidden="true"><span style="width:<?= round($progress) ?>%"></span></div>
        <span class="stat-sub">Projected: about <?= kwh($period['projected_kwh']) ?> by period end</span>
    </section>

    <section class="card stat dash-wide">
        <span class="stat-label">Daily average usage</span>
        <span class="stat-value" data-test="daily-average"><?= kwh($period['daily_average'], 1) ?></span>
        <span class="stat-sub">This period, per day</span>
        <span class="stat-sub">Last bill: <?= kwh($lastAvg, 1) ?>/day
            <?php if ($lastAvg > 0 && $period['days_with_data'] > 0):
                $d = pct_change($lastAvg, $period['daily_average']); ?>
                (<span class="<?= $d > 0 ? 'trend-up' : 'trend-down' ?>"><?= $d > 0 ? '+' : '' ?><?= number_format($d, 1) ?>%</span>)
            <?php endif; ?></span>
    </section>

    <section class="card dash-charges">
        <div class="card-head"><h2>Charges breakdown</h2><?php if ($latest): ?><a href="bill_breakdown.php?bill=<?= (int)$latest['id'] ?>">Details →</a><?php endif; ?></div>
        <?php if ($charges): ?>
        <table>
            <?php foreach ($charges as $c): ?>
                <tr class="<?= $c['charge_type'] === 'promotion' ? 'discount' : '' ?>"><td><?= e($c['label']) ?></td><td class="num"><?= money($c['amount']) ?></td></tr>
            <?php endforeach; ?>
            <tr class="total"><td>Total</td><td class="num"><?= money($latest['total_amount']) ?></td></tr>
        </table>
        <?php else: ?><p class="muted">No bills yet.</p><?php endif; ?>
    </section>
</div>
<?php page_footer();
