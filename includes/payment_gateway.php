<?php
// Simulated payment gateway + banking system (KIDLAT-85, KIDLAT-86, KIDLAT-87, KIDLAT-88).
//
// The app sends a payment request to PaymentGateway, which validates it and asks
// BankingSystem for a real-time authorization. Swap BankingSystem for a real provider
// (PayMongo, Xendit, Stripe...) in production; the rest of the app stays the same.
//
// TEST CARDS (any cardholder name, any future expiry date):
//   4111 1111 1111 1111  Visa         -> approved
//   5555 5555 5555 4444  Mastercard   -> approved
//   4000 0566 5566 5556  Visa debit   -> approved
//   4000 0000 0000 9995  Visa         -> declined: Insufficient funds
//   4000 0000 0000 0002  Visa         -> declined: Card declined by issuing bank
//   4000 0000 0000 0119  Visa         -> declined: Bank system unavailable, please retry
//   CVV 000 on any card                -> declined: Incorrect CVV
//   Amount above ₱50,000               -> declined: Exceeds card limit

final class CardValidator
{
    public static function digits(string $number): string
    {
        return preg_replace('/\D/', '', $number);
    }

    public static function luhn(string $number): bool
    {
        $n = self::digits($number);
        if (strlen($n) < 13 || strlen($n) > 19) {
            return false;
        }
        $sum = 0;
        $alt = false;
        for ($i = strlen($n) - 1; $i >= 0; $i--) {
            $d = (int)$n[$i];
            if ($alt) {
                $d *= 2;
                if ($d > 9) { $d -= 9; }
            }
            $sum += $d;
            $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    public static function brand(string $number): string
    {
        $n = self::digits($number);
        if (preg_match('/^4/', $n)) { return 'Visa'; }
        if (preg_match('/^(5[1-5]|2(2[2-9]|[3-6]\d|7[01]|720))/', $n)) { return 'Mastercard'; }
        if (preg_match('/^3[47]/', $n)) { return 'Amex'; }
        if (preg_match('/^35(2[89]|[3-8]\d)/', $n)) { return 'JCB'; }
        return 'Card';
    }

    public static function expired(int $month, int $year, ?int $now = null): bool
    {
        $now = $now ?? time();
        if ($year < 100) { $year += 2000; }
        $lastDay = strtotime(sprintf('%04d-%02d-01 +1 month', $year, $month));
        return $lastDay <= $now;
    }

    /**
     * Validate the card form. Returns [field => message] errors (empty = valid).
     */
    public static function validate(array $card): array
    {
        $errors = [];
        if (!in_array($card['card_type'] ?? '', ['credit', 'debit'], true)) {
            $errors['card_type'] = 'Choose credit or debit.';
        }
        $name = trim($card['cardholder_name'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !preg_match('/^[\p{L} .\'-]+$/u', $name)) {
            $errors['cardholder_name'] = 'Enter the name exactly as printed on the card.';
        }
        if (!self::luhn($card['card_number'] ?? '')) {
            $errors['card_number'] = 'Enter a valid card number.';
        }
        $m = (int)($card['exp_month'] ?? 0);
        $y = (int)($card['exp_year'] ?? 0);
        if ($m < 1 || $m > 12 || $y < 2000 || $y > 2100) {
            $errors['expiry'] = 'Enter a valid expiry date.';
        } elseif (self::expired($m, $y)) {
            $errors['expiry'] = 'This card has expired.';
        }
        $cvvLen = self::brand($card['card_number'] ?? '') === 'Amex' ? 4 : 3;
        if (!preg_match('/^\d{' . $cvvLen . '}$/', $card['cvv'] ?? '')) {
            $errors['cvv'] = "Enter the $cvvLen-digit security code.";
        }
        return $errors;
    }
}

final class BankingSystem
{
    public const CARD_LIMIT = 50000.00;

    /** Real-time authorization check (simulated issuing bank). */
    public function authorize(string $cardNumber, string $cvv, float $amount, string $cardType): array
    {
        $n = CardValidator::digits($cardNumber);
        usleep(300000); // a short pause, like a real network call

        $declines = [
            '4000000000009995' => 'Insufficient funds',
            '4000000000000002' => 'Card declined by issuing bank',
            '4000000000000119' => 'Bank system unavailable, please retry',
        ];
        if (isset($declines[$n])) {
            return ['approved' => false, 'reason' => $declines[$n]];
        }
        if ($cvv === '000' || $cvv === '0000') {
            return ['approved' => false, 'reason' => 'Incorrect CVV'];
        }
        if ($amount > self::CARD_LIMIT) {
            return ['approved' => false, 'reason' => 'Exceeds card limit'];
        }
        return ['approved' => true, 'authorization_code' => self::authCode()];
    }

    private static function authCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $code;
    }
}

final class PaymentGateway
{
    private BankingSystem $bank;

    public function __construct(?BankingSystem $bank = null)
    {
        $this->bank = $bank ?? new BankingSystem();
    }

    /**
     * Submit a payment request. Returns a gateway response:
     * ['status' => 'Approved'|'Declined', 'reference', 'authorization_code'?, 'decline_reason'?, 'brand', 'last4']
     */
    public function submit(array $card, float $amount, string $billNumber): array
    {
        $digits = CardValidator::digits($card['card_number']);
        $base = [
            'reference' => 'GW' . strtoupper(bin2hex(random_bytes(6))),
            'brand'     => CardValidator::brand($digits),
            'last4'     => substr($digits, -4),
            'amount'    => round($amount, 2),
            'bill'      => $billNumber,
        ];
        if ($amount <= 0) {
            return $base + ['status' => 'Declined', 'decline_reason' => 'Invalid amount'];
        }
        if (CardValidator::validate($card)) {
            return $base + ['status' => 'Declined', 'decline_reason' => 'Card details are invalid'];
        }
        $auth = $this->bank->authorize($digits, $card['cvv'], $amount, $card['card_type']);
        return $auth['approved']
            ? $base + ['status' => 'Approved', 'authorization_code' => $auth['authorization_code']]
            : $base + ['status' => 'Declined', 'decline_reason' => $auth['reason']];
    }
}

/**
 * Pay a bill: locks the bill, calls the gateway, records the attempt, and marks the bill Paid
 * on approval — all in one transaction so a bill can never be paid twice.
 * Returns ['payment_id' => int] or ['error' => string].
 */
function process_bill_payment(int $billId, int $userId, array $card, ?PaymentGateway $gateway = null): array
{
    $gateway = $gateway ?? new PaymentGateway();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $bill = db_one(
            'SELECT b.* FROM bills b JOIN service_accounts a ON a.id = b.service_account_id
              WHERE b.id = ? AND a.user_id = ? FOR UPDATE',
            [$billId, $userId]
        );
        if (!$bill) {
            $pdo->rollBack();
            return ['error' => 'Bill not found.'];
        }
        if ($bill['status'] !== 'Open') {
            $pdo->rollBack();
            return ['error' => 'This bill is already paid.'];
        }

        $res = $gateway->submit($card, (float)$bill['total_amount'], $bill['bill_number']);

        db_exec(
            'INSERT INTO payments (bill_id, user_id, amount, card_type, card_brand, card_last4, cardholder_name, status, authorization_code, decline_reason, gateway_reference)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$bill['id'], $userId, $bill['total_amount'], $card['card_type'], $res['brand'], $res['last4'], trim($card['cardholder_name']),
             $res['status'], $res['authorization_code'] ?? null, $res['decline_reason'] ?? null, $res['reference']]
        );
        $paymentId = (int)$pdo->lastInsertId();

        if ($res['status'] === 'Approved') {
            db_exec('UPDATE bills SET status = "Paid", paid_at = NOW() WHERE id = ? AND status = "Open"', [$bill['id']]);
        }
        $pdo->commit();
        return ['payment_id' => $paymentId];
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Payment failed: ' . $t->getMessage());
        return ['error' => 'We could not reach the payment gateway. You were not charged. Please try again.'];
    }
}
