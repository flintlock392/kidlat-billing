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
            // Usually an old page: the session ended while it sat open. Nothing from the form is
            // used; reload the same page (which has a fresh token) and ask the user to try again.
            flash('info', 'Your session expired, so nothing was submitted. Please try again.');
            $query = $_SERVER['QUERY_STRING'] ?? '';
            redirect(basename($_SERVER['SCRIPT_NAME']) . ($query !== '' ? '?' . $query : ''));
        }
    }
}

function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/**
 * Rebuilds an account or meter number from what the customer typed: digits and dashes only,
 * because the form already shows the prefix. Returns '' if anything else was entered.
 * The prefix is also accepted in the input, for numbers pasted from a bill.
 */
function with_prefix(string $value, string $prefix): string
{
    $value = preg_replace('/^' . preg_quote($prefix, '/') . '/i', '', trim($value));
    return preg_match('/^\d[\d-]*$/', $value) ? $prefix . $value : '';
}

/** Text box with a fixed prefix in front, accepting only digits and dashes. */
function prefixed_input(string $name, string $prefix, string $value, string $placeholder): string
{
    $value = preg_replace('/^' . preg_quote($prefix, '/') . '/i', '', $value);
    // The prefix is only a grey placeholder: it vanishes once the user types, and the server adds it back.
    return '<input name="' . e($name) . '" value="' . e($value) . '" placeholder="' . e($prefix . $placeholder) . '"'
         . ' required inputmode="text" pattern="[0-9][0-9\-]*" autocomplete="off" title="Numbers and dashes only"'
         . ' oninput="this.value=this.value.replace(/[^0-9-]/g,\'\').replace(/^-+/,\'\')">';
}

/** Eye button that shows or hides the password box before it. Both go inside a .pw-field. */
function password_eye(): string
{
    return '<button type="button" class="pw-eye" aria-label="Show password" title="Show password"'
         . ' onclick="const show=this.classList.toggle(\'on\');this.previousElementSibling.type=show?\'text\':\'password\';this.title=show?\'Hide password\':\'Show password\';this.setAttribute(\'aria-label\',this.title)">'
         . '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M3 3l18 18"/></svg></button>';
}

/**
 * Live Weak / Medium / Strong bar for the password box named $inputName in the same form.
 * "Strong" means every rule in password_problem() is met: 8+ characters, a capital letter,
 * a number and a special character. Keep the checks below in step with that function.
 */
function password_meter(string $inputName): string
{
    static $scriptDone = false;
    $html = '<div class="pw-meter" data-for="' . e($inputName) . '" aria-live="polite">'
          . '<span class="pw-bars"><i></i><i></i><i></i></span><span class="pw-label"></span></div>';
    if (!$scriptDone) {
        $scriptDone = true;
        $html .= <<<'JS'
<script>
document.querySelectorAll('.pw-meter').forEach(function (meter) {
    var input = meter.closest('form').elements[meter.dataset.for];
    var label = meter.querySelector('.pw-label');
    function update() {
        var p = input.value;
        var met = (p.length >= 8) + /[A-Z]/.test(p) + /\d/.test(p) + /[^A-Za-z0-9]/.test(p);
        var level = p === '' ? 0 : (met <= 2 ? 1 : (met === 3 ? 2 : 3));
        meter.dataset.level = level;
        label.textContent = ['', 'Weak', 'Medium', 'Strong'][level];
    }
    input.addEventListener('input', update);
    update();
});
</script>
JS;
    }
    return $html;
}

/**
 * Three "question + answer" pairs for registration and the Profile page. A question chosen in one
 * box is greyed out in the others so the same question cannot be picked twice.
 */
function security_question_fields(array $keys = [], array $answers = []): string
{
    static $scriptDone = false;
    $html = '<div class="sq-fields">';
    for ($i = 0; $i < 3; $i++) {
        $selected = $keys[$i] ?? '';
        $html .= '<div class="sq-pair"><label>Question ' . ($i + 1)
              . '<select name="sq_key[]" required><option value="">Choose a question…</option>';
        foreach (SECURITY_QUESTIONS as $key => $text) {
            $html .= '<option value="' . e($key) . '"' . ($key === $selected ? ' selected' : '') . '>' . e($text) . '</option>';
        }
        $html .= '</select></label>'
               . '<input name="sq_answer[]" value="' . e($answers[$i] ?? '') . '" placeholder="Your answer" required maxlength="100"'
               . ' autocomplete="off" aria-label="Answer to question ' . ($i + 1) . '"></div>';
    }
    $html .= '</div>';
    if (!$scriptDone) {
        $scriptDone = true;
        $html .= <<<'JS'
<script>
document.querySelectorAll('.sq-fields').forEach(function (box) {
    var selects = Array.from(box.querySelectorAll('select'));
    function sync() {
        var chosen = selects.map(function (s) { return s.value; });
        selects.forEach(function (s) {
            Array.from(s.options).forEach(function (o) {
                o.disabled = o.value !== '' && o.value !== s.value && chosen.indexOf(o.value) !== -1;
            });
        });
    }
    selects.forEach(function (s) { s.addEventListener('change', sync); });
    sync();
});
</script>
JS;
    }
    return $html;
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
