<?php
// Run from the command line or a scheduled task, once a day:
//   C:\xampp\php\php.exe C:\xampp\htdocs\kidlat-billing\tools\generate_bills.php
// Brings every service account's meter readings up to date and issues a bill for each
// finished month. Running it twice does no harm.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this from the command line.');
}

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/cycle.php';

$result = billing_cycle();
echo date('Y-m-d H:i:s') . ' - added ' . $result['readings'] . ' daily readings and ' . $result['bills'] . " new bill(s).\n";
