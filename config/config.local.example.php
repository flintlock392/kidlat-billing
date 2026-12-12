<?php
// Copy this file to config.local.php and fill in the values of the server you use.
// Never commit config.local.php: it holds the real password.

// --- Supabase (PostgreSQL) ---
// In the Supabase dashboard press "Connect" and copy the values of the "Session pooler".
// PHP needs the pdo_pgsql extension (in XAMPP: enable it in php.ini and restart Apache).
define('DB_DRIVER', 'pgsql');
define('DB_HOST', 'aws-0-REGION.pooler.supabase.com');
define('DB_PORT', 5432);
define('DB_NAME', 'postgres');
define('DB_USER', 'postgres.YOUR_PROJECT_REF');
define('DB_PASS', 'your_database_password');

// --- MySQL host instead: delete the six lines above and use these ---
// define('DB_HOST', 'your-host-database-server');
// define('DB_NAME', 'your_database_name');
// define('DB_USER', 'your_database_user');
// define('DB_PASS', 'your_database_password');
// define('ALLOW_SETUP', true); // run setup.php once (ERASES all data), then remove this line

// Pay bills with Banko ni Ceddy cards. Get the key from the bank team.
// define('BANK_API_URL', 'https://banko-ni-ceddy.vercel.app');
// define('BANK_API_KEY', 'the key from the bank team');
