<?php
// ---------------------------------------------------------------
// Kidlat Electricity Billing App - configuration
// The database values below are the XAMPP defaults. For an online server, do
// NOT edit them here (this file is in Git): copy config.local.example.php to
// config.local.php and put the server's values there. Git ignores that file.
// ---------------------------------------------------------------

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

defined('DB_HOST') || define('DB_HOST', 'localhost');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'kidlat_billing');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');

define('APP_NAME', 'Kidlat Electricity Billing');
define('CURRENCY', '₱');

// Demo mode: there is no real email server, so "emailed" links
// (set password, forgot password) are shown on screen instead, and the
// payment page lists the simulated gateway's test cards.
define('DEMO_MODE', true);

// setup.php creates the database and loads sample data.
// Keep this false: setup.php has no login and erases all data. To install in the
// browser, set it to true in config.local.php, run setup once, then remove it.
defined('ALLOW_SETUP') || define('ALLOW_SETUP', false);

// Days after the end of a billing period before the bill is due.
define('BILL_DUE_DAYS', 15);

date_default_timezone_set('Asia/Manila');
