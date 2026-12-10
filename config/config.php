<?php
// ---------------------------------------------------------------
// Kidlat Electricity Billing App - configuration
// Edit these values to match your MySQL server (XAMPP defaults shown).
// ---------------------------------------------------------------

define('DB_HOST', 'sql205.infinityfree.com');
define('DB_PORT', 3306);
define('DB_NAME', 'if0_43666995_kidlat_billing');
define('DB_USER', 'if0_43666995');
define('DB_PASS', 'Kidlatbilling');

define('APP_NAME', 'Kidlat Electricity Billing');
define('CURRENCY', '₱');

// Demo mode: there is no real email server, so "emailed" links
// (set password, forgot password) are shown on screen instead, and the
// payment page lists the simulated gateway's test cards.
define('DEMO_MODE', true);

// setup.php creates the database and loads sample data.
// Set this to false after installing so nobody can reset your data.
define('ALLOW_SETUP', true);

// Days after the end of a billing period before the bill is due.
define('BILL_DUE_DAYS', 15);

date_default_timezone_set('Asia/Manila');
