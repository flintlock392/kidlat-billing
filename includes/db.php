<?php
/** Shared PDO connection. All queries use prepared statements. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $ex) {
            if (PHP_SAPI === 'cli') {
                throw $ex;
            }
            http_response_code(500);
            echo '<!doctype html><meta charset="utf-8"><title>Database not ready</title>'
               . '<div style="font-family:sans-serif;max-width:560px;margin:60px auto;line-height:1.5">'
               . '<h2>Cannot connect to the database</h2>'
               . '<p>Check the settings in <code>config/config.php</code> and make sure MySQL is running. '
               . 'If this is a fresh install, open <a href="setup.php">setup.php</a> to create the database.</p>'
               . '<p style="color:#888">' . htmlspecialchars($ex->getMessage()) . '</p></div>';
            exit;
        }
    }
    return $pdo;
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
