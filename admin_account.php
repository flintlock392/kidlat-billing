<?php
// Super admin: one service account - its usage, meter readings, bills, details and owner.
require_once __DIR__ . '/includes/admin.php';
$user = require_admin();

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$account = db_one('SELECT * FROM service_accounts WHERE id = ?', [$id]);
if (!$account) {
    flash('error', 'That service account does not exist.');
    redirect('admin_usage.php');
}
$number = $account['account_number'];
$last = latest_bill($id);
// Readings can be entered only for days that are not billed yet.
$readingFrom = $last ? date('Y-m-d', strtotime($last['period_end'] . ' +1 day')) : date('Y-m-01');
$today = date('Y-m-d');
$error = null;

if (is_post()) {
    verify_csrf();
    switch (post('action')) {
        case 'reading':
            $date = post('usage_date');
            $kwhValue = filter_var(post('kwh'), FILTER_VALIDATE_FLOAT);
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < $readingFrom || $date > $today) {
                $error = 'Choose a date from ' . fmt_date($readingFrom) . ' to today. Earlier days are already billed.';
            } elseif ($kwhValue === false || $kwhValue < 0 || $kwhValue > 1000) {
                $error = 'Enter a reading between 0 and 1,000 kWh.';
            } else {
                db_exec('INSERT INTO daily_usage (service_account_id, usage_date, kwh) VALUES (?, ?, ?) '
                    . (db_is_pgsql() ? 'ON CONFLICT (service_account_id, usage_date) DO UPDATE SET kwh = EXCLUDED.kwh' : 'ON DUPLICATE KEY UPDATE kwh = VALUES(kwh)'), [$id, $date, round($kwhValue, 2)]);
                admin_log($user, 'Meter reading', "$number $date set to " . round($kwhValue, 2) . ' kWh');
                flash('success', 'Reading saved for ' . fmt_date($date) . '.');
            }
            break;
        case 'bill':
            billing_cycle([$id]); // finished months get their own bills first
            $last = latest_bill($id);
            $from = $last ? date('Y-m-d', strtotime($last['period_end'] . ' +1 day')) : date('Y-m-01');
            $used = $from > $today ? 0.0 : array_sum(array_column(daily_usage_between($id, $from, $today), 'kwh'));
            if ($used <= 0) {
                $error = 'There is no unbilled usage on this account.';
            } else {
                $billId = generate_bill($id, $from, $today);
                $bill = bill_for_account($billId, $id);
                admin_log($user, 'Bill issued', "{$bill['bill_number']} for $number: " . round($used, 2) . ' kWh');
                flash('success', 'Bill ' . $bill['bill_number'] . ' issued: ' . money($bill['total_amount']) . '.'
                    . ($account['user_id'] ? '' : ' Link a customer to this account so it can be paid online.'));
            }
            break;
        case 'details':
            $name = post('account_name');
            $address = post('service_address');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || mb_strlen($address) < 5 || mb_strlen($address) > 255) {
                $error = 'Enter an account name (2 to 120 characters) and a service address (5 to 255 characters).';
            } else {
                db_exec('UPDATE service_accounts SET account_name = ?, service_address = ? WHERE id = ?', [$name, $address, $id]);
                admin_log($user, 'Account edited', "$number: name \"$name\", address \"$address\"");
                flash('success', 'Account details saved.');
            }
            break;
        case 'owner':
            $ownerId = (int)post('user_id');
            $owner = $ownerId ? db_one('SELECT id, email FROM users WHERE id = ? AND role = \'user\'', [$ownerId]) : null;
            if ($ownerId && !$owner) {
                $error = 'That user does not exist.';
            } else {
                db_exec('UPDATE service_accounts SET user_id = ? WHERE id = ?', [$owner['id'] ?? null, $id]);
                admin_log($user, $owner ? 'Account linked' : 'Account unlinked', $number . ($owner ? ' to ' . $owner['email'] : ''));
                flash('success', $owner ? "Linked $number to " . $owner['email'] . '.' : "$number is no longer linked to a user.");
            }
            break;
        case 'pay':
            $billId = (int)post('bill_id');
            if (!bill_for_account($billId, $id)) {
                $error = 'That bill does not belong to this account.';
            } elseif (!($error = record_office_payment($user, $billId))) {
                flash('success', 'Payment recorded.');
            }
            break;
    }
    if (!$error) {
        redirect('admin_account.php?id=' . $id);
    }
}

$period = current_period($id);
$all = array_reverse(account_bills($id, 120)); // oldest first
$years = array_values(array_unique(array_merge([(int)date('Y')], array_map(fn($b) => (int)substr($b['period_start'], 0, 4), $all))));
rsort($years);
$year = (int)get_param('year');
if (!in_array($year, $years, true)) { $year = $years[0]; }
$inYear = array_values(array_filter($all, fn($b) => (int)substr($b['period_start'], 0, 4) === $year));
$days = daily_usage_between($id, $period['start'], $period['end']);
// What "Bill now" would charge: every reading up to today that is not on a bill yet.
$unbilled = $readingFrom > $today ? 0.0 : array_sum(array_column(daily_usage_between($id, $readingFrom, $today), 'kwh'));
$owners = db_all('SELECT id, full_name, email FROM users WHERE role = \'user\' ORDER BY full_name');
[$billRows, $pager] = paginate(array_reverse($inYear), 'bills in ' . $year);

page_header('Account ' . $number, $user, null);
?>
<p><a href="admin_usage.php">← All usage</a></p>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<div class="grid grid-4">
    <section class="card stat"><span class="stat-label">Holder</span><span class="stat-value" style="font-size:1.2rem"><?= e($account['account_name']) ?></span><span class="stat-sub"><?= e($account['meter_number']) ?></span></section>
    <section class="card stat"><span class="stat-label">This period</span><span class="stat-value"><?= kwh($period['kwh'], 1) ?></span><span class="stat-sub"><?= kwh($period['daily_average'], 1) ?>/day average</span></section>
    <section class="card stat"><span class="stat-label">Projected bill</span><span class="stat-value"><?= money(estimate_bill($period['projected_kwh'])['total']) ?></span><span class="stat-sub">~<?= kwh($period['projected_kwh']) ?></span></section>
    <section class="card stat"><span class="stat-label">Unpaid</span><span class="stat-value"><?= money(array_sum(array_column(open_bills($id), 'total_amount'))) ?></span><span class="stat-sub"><?= count(open_bills($id)) ?> open bill(s)</span></section>
</div>

<section class="card" style="margin-top:20px">
    <div class="card-head">
        <h2>kWh billed per month · <?= $year ?></h2>
        <form method="get" class="inline-form">
            <input type="hidden" name="id" value="<?= $id ?>">
            <label class="sr-only" for="year">Year</label>
            <select id="year" name="year" onchange="this.form.submit()"><?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select>
            <noscript><button class="btn btn-sm">Show</button></noscript>
        </form>
    </div>
    <?= svg_bar_chart(array_map(fn($b) => date('M', strtotime($b['period_start'])), $inYear), array_map(fn($b) => (float)$b['kwh_consumed'], $inYear)) ?>
</section>

<section class="card">
    <h2>Daily consumption this period</h2>
    <?= svg_bar_chart(array_map(fn($d) => date('j', strtotime($d['usage_date'])), $days), array_map(fn($d) => (float)$d['kwh'], $days), $days ? count($days) - 1 : null) ?>
    <form method="post" class="inline-form" style="margin-top:14px">
        <?= csrf_field() ?><input type="hidden" name="action" value="reading"><input type="hidden" name="id" value="<?= $id ?>">
        <label>Date <input type="date" name="usage_date" min="<?= e($readingFrom) ?>" max="<?= e($today) ?>" value="<?= e($today) ?>" required></label>
        <label>kWh <input type="number" name="kwh" min="0" max="1000" step="0.01" required></label>
        <button class="btn btn-primary" type="submit">Save reading</button>
    </form>
    <p class="hint">Adds a reading, or corrects the one already there.</p>
    <?php if ($unbilled > 0): ?>
    <form method="post" class="inline-form" style="margin-top:14px" onsubmit="return confirm('Issue a bill now? These days can no longer be changed.')">
        <?= csrf_field() ?><input type="hidden" name="action" value="bill"><input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn" type="submit">Bill now</button>
        <span class="hint"><?= kwh($unbilled, 1) ?> not billed yet (<?= fmt_date($readingFrom) ?> to <?= fmt_date($today) ?>), about <?= money(estimate_bill($unbilled)['total']) ?></span>
    </form>
    <?php elseif ($readingFrom > $today): ?>
    <p class="hint">Usage is billed up to today. The next reading can be added tomorrow.</p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Bills · <?= $year ?></h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Bill</th><th>Period</th><th class="num">kWh</th><th class="num">Amount</th><th>Due</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($billRows as $b): ?>
            <tr>
                <td><a href="admin_bills.php?bill=<?= (int)$b['id'] ?>"><?= e($b['bill_number']) ?></a></td>
                <td><?= e(period_label($b)) ?></td>
                <td class="num"><?= number_format((float)$b['kwh_consumed'], 1) ?></td>
                <td class="num"><?= money($b['total_amount']) ?></td>
                <td><?= fmt_date($b['due_date']) ?></td>
                <td><?= status_badge($b) ?></td>
                <td><?php if ($b['status'] === 'Open'): ?>
                    <form method="post" onsubmit="return confirm('Record <?= e($b['bill_number']) ?> as paid at the office?')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="bill_id" value="<?= (int)$b['id'] ?>">
                        <button class="btn btn-sm">Mark paid</button>
                    </form>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$billRows): ?><tr><td colspan="7" class="muted">No bills in <?= $year ?>.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?= $pager ?>
</section>

<div class="grid grid-2">
    <section class="card">
        <h2>Account details</h2>
        <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="details"><input type="hidden" name="id" value="<?= $id ?>">
            <label>Account name <input name="account_name" value="<?= e($account['account_name']) ?>" required maxlength="120"></label>
            <label>Service address <input name="service_address" value="<?= e($account['service_address']) ?>" required maxlength="255"></label>
            <button class="btn btn-primary" type="submit">Save details</button>
        </form>
    </section>
    <section class="card">
        <h2>Owner</h2>
        <form method="post" class="form" onsubmit="return confirm('Change who can see this account?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="owner"><input type="hidden" name="id" value="<?= $id ?>">
            <label>Linked user
                <select name="user_id">
                    <option value="0">— Not linked —</option>
                    <?php foreach ($owners as $o): ?>
                        <option value="<?= (int)$o['id'] ?>" <?= (int)$o['id'] === (int)$account['user_id'] ? 'selected' : '' ?>><?= e($o['full_name'] . ' (' . $o['email'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="btn btn-primary" type="submit">Save owner</button>
        </form>
    </section>
</div>
<?php page_footer();
