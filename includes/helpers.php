<?php
/** Escape output for HTML. Use on every value printed into a page. */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money($amount): string
{
    $amount = (float)$amount;
    $sign = $amount < 0 ? '-' : '';
    return $sign . CURRENCY . number_format(abs($amount), 2);
}

function kwh($value, int $decimals = 0): string
{
    return number_format((float)$value, $decimals) . ' kWh';
}

function fmt_date(?string $date, string $format = 'M j, Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function period_label(array $bill): string
{
    return date('M j', strtotime($bill['period_start'])) . ' – ' . date('M j, Y', strtotime($bill['period_end']));
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

// ---------- flash messages ----------
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** In demo mode, "send" an email by showing it on the next page. */
function send_demo_mail(string $to, string $subject, string $body, string $link): void
{
    if (DEMO_MODE) {
        $_SESSION['demo_mail'] = compact('to', 'subject', 'body', 'link');
    }
    // A real deployment would call mail() / PHPMailer here.
}

// ---------- CSRF protection ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sent = $_POST['csrf'] ?? '';
        if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
            http_response_code(400);
            exit('Your session expired. Please go back, refresh the page and try again.');
        }
    }
}

function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/** Percent change from $old to $new; null if not computable. */
function pct_change(float $old, float $new): ?float
{
    if ($old <= 0) {
        return null;
    }
    return ($new - $old) / $old * 100;
}

/**
 * Simple dependency-free SVG bar chart.
 * $highlight = index of the bar to highlight (current / most recent period).
 */
function svg_bar_chart(array $labels, array $values, ?int $highlight = null, string $unit = 'kWh'): string
{
    $n = count($values);
    if ($n === 0) {
        return '<p class="muted">No data yet.</p>';
    }
    $w = 720; $h = 260; $padL = 48; $padB = 36; $padT = 22; $padR = 10;
    $max = max(1, max($values));
    $step = pow(10, floor(log10($max)));
    $niceMax = ceil($max / $step) * $step;
    if ($niceMax / $step < 4) { $step /= 2; }
    $plotW = $w - $padL - $padR; $plotH = $h - $padT - $padB;
    $slot = $plotW / $n; $barW = min(46, $slot * 0.64);

    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Bar chart in ' . e($unit) . '">';
    for ($v = 0; $v <= $niceMax + 0.001; $v += $step) {
        $y = $padT + $plotH - ($v / $niceMax) * $plotH;
        $svg .= '<line x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '" class="gridline"/>';
        $svg .= '<text x="' . ($padL - 6) . '" y="' . round($y + 4, 1) . '" class="axis" text-anchor="end">' . e(number_format($v)) . '</text>';
    }
    foreach ($values as $i => $val) {
        $bh = ($val / $niceMax) * $plotH;
        $x = $padL + $slot * $i + ($slot - $barW) / 2;
        $y = $padT + $plotH - $bh;
        $cls = ($highlight === $i) ? 'bar bar-hi' : 'bar';
        $svg .= '<g><title>' . e($labels[$i] . ': ' . number_format($val, 1) . ' ' . $unit) . '</title>';
        $svg .= '<rect class="' . $cls . '" x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round($barW, 1) . '" height="' . round(max($bh, 0), 1) . '" rx="3"/></g>';
        if ($highlight === $i || $n <= 14) {
            $svg .= '<text x="' . round($x + $barW / 2, 1) . '" y="' . round($y - 5, 1) . '" class="val' . ($highlight === $i ? ' val-hi' : '') . '" text-anchor="middle">' . e(number_format($val)) . '</text>';
        }
        if ($n <= 14 || $i % (int)ceil($n / 12) === 0) {
            $svg .= '<text x="' . round($x + $barW / 2, 1) . '" y="' . ($h - $padB + 18) . '" class="axis" text-anchor="middle">' . e($labels[$i]) . '</text>';
        }
    }
    return $svg . '</svg>';
}
