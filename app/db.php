<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Hebron');

function config(string $key): mixed
{
    static $config = null;
    $config ??= require __DIR__ . '/config.php';
    return $config[$key];
}

/** Opens the connection on first use. */
function db(bool $selectDatabase = true): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', config('db_host'), config('db_port'));
        if ($selectDatabase) {
            $dsn .= ';dbname=' . config('db_name');
        }
        $pdo = new PDO($dsn, config('db_user'), config('db_password'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
        // The same clock as PHP, for "today" and for quiz time limits.
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

/** Runs a statement. Values always go in $params, never inside the SQL text. */
function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function row(string $sql, array $params = []): ?array
{
    return query($sql, $params)->fetch() ?: null;
}

function rows(string $sql, array $params = []): array
{
    return query($sql, $params)->fetchAll();
}

function value(string $sql, array $params = []): mixed
{
    return query($sql, $params)->fetchColumn();
}

/** Runs $work completely or not at all. */
function transaction(callable $work): mixed
{
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $error) {
        db()->rollBack();
        throw $error;
    }
}
