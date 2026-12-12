<?php
// Keeps Banko ni Ceddy's copy of the bills up to date, so bank customers can pay
// them from their bank accounts.
//
// The app always calls the bank (the bank cannot call a free web host):
//   1. asks which bills were paid at the bank and marks them Paid
//   2. sends the open bills and the recently paid ones
//
// Does nothing when BANK_API_URL is empty.

const BANK_SYNC_SECONDS = 60; // at most once a minute, unless forced

/** Runs on page loads. A bank problem never stops the page. */
function bank_sync(bool $force = false): void
{
    if (!defined('BANK_API_URL') || BANK_API_URL === '') {
        return;
    }
    if (!$force && time() - ($_SESSION['bank_synced_at'] ?? 0) < BANK_SYNC_SECONDS) {
        return;
    }
    $_SESSION['bank_synced_at'] = time(); // set first: if the bank is down, don't retry on every page

    try {
        bank_sync_payments();
        bank_sync_bills();
    } catch (Throwable $t) {
        error_log('Bank sync failed: ' . $t->getMessage());
    }
}

/** Mark bills that were paid at the bank, then tell the bank we did. */
function bank_sync_payments(): void
{
    $answer = bank_request('GET', '/api/partner/bill-payments');
    $done = [];
    foreach ($answer['payments'] ?? [] as $payment) {
        $bill = db_one('SELECT id FROM bills WHERE bill_number = ?', [$payment['billNumber']]);
        if (!$bill) {
            continue; // not one of our bills: leave it listed
        }
        db_exec('UPDATE bills SET status = \'Paid\', paid_at = NOW() WHERE id = ? AND status = \'Open\'', [$bill['id']]);
        $done[] = $payment['id'];
    }
    if ($done) {
        bank_request('POST', '/api/partner/bill-payments', ['ids' => $done]);
    }
}

/** Send open bills, and bills paid in the last 30 days. */
function bank_sync_bills(): void
{
    $rows = db_all(
        'SELECT b.*, a.account_number, a.account_name, a.service_address
           FROM bills b JOIN service_accounts a ON a.id = b.service_account_id
          WHERE b.total_amount > 0 AND (b.status = \'Open\' OR b.paid_at >= ?)
          ORDER BY b.id DESC',
        [date('Y-m-d H:i:s', strtotime('-30 days'))]
    );

    $bills = [];
    foreach ($rows as $row) {
        // The bank takes 8 to 10 digits. One wrong number must not block the others.
        if (!preg_match('/^\d{8,10}$/', preg_replace('/\D/', '', $row['account_number']))) {
            continue;
        }
        $bills[] = [
            'billNumber'     => $row['bill_number'],
            'accountNumber'  => $row['account_number'],
            'accountName'    => $row['account_name'],
            'serviceAddress' => $row['service_address'],
            'billingPeriod'  => period_label($row),
            'dueDate'        => $row['due_date'],
            'consumptionKwh' => (float)$row['kwh_consumed'],
            'amountDue'      => number_format((float)$row['total_amount'], 2, '.', ''),
            'status'         => $row['status'] === 'Paid' ? 'paid' : 'open',
        ];
    }
    foreach (array_chunk($bills, 200) as $chunk) {
        bank_request('POST', '/api/partner/bills', ['bills' => $chunk]);
    }
}

/** Calls the bank. Returns its answer, or throws. */
function bank_request(string $method, string $path, ?array $body = null): array
{
    $curl = curl_init(rtrim(BANK_API_URL, '/') . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-api-key: ' . BANK_API_KEY],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 8,
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $response = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    $answer = is_string($response) ? json_decode($response, true) : null;
    if ($status !== 200 || !is_array($answer)) {
        throw new RuntimeException("$method $path answered HTTP $status");
    }
    return $answer;
}
