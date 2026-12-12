<?php
/** Shared PDO connection. All queries use prepared statements. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = db_is_pgsql()
            ? 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';sslmode=' . DB_SSLMODE
            : 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            if (db_is_pgsql()) {
                // Supabase runs in UTC; NOW() must match the app's clock, as it does with local MySQL.
                $pdo->exec('SET TIME ZONE ' . $pdo->quote(date_default_timezone_get()));
            } else {
                // A web host's MySQL clock is often in another time zone than the app.
                $pdo->exec('SET time_zone = ' . $pdo->quote(date('P')));
            }
        } catch (PDOException $ex) {
            if (PHP_SAPI === 'cli') {
                throw $ex;
            }
            http_response_code(500);
            echo '<!doctype html><meta charset="utf-8"><title>Database not ready</title>'
               . '<div style="font-family:sans-serif;max-width:560px;margin:60px auto;line-height:1.5">'
               . '<h2>Cannot connect to the database</h2>'
               . '<p>Check the database settings in <code>config/config.local.php</code> (or <code>config/config.php</code>) '
               . 'and make sure the database server is running.</p></div>';
            error_log('Database connection failed: ' . $ex->getMessage()); // details stay in the server log
            exit;
        }
    }
    return $pdo;
}

/** True when the app runs on PostgreSQL (Supabase) instead of MySQL. */
function db_is_pgsql(): bool
{
    return DB_DRIVER === 'pgsql';
}

/** A date and time this many minutes from now, ready to store. */
function db_time_after(int $minutes): string
{
    return date('Y-m-d H:i:s', time() + $minutes * 60);
}

function db_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function db_exec(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}
