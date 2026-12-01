<?php
declare(strict_types=1);

function hotel_pdo(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('RV_HOTEL_DB_HOST');
    $port = getenv('RV_HOTEL_DB_PORT');
    $database = getenv('RV_HOTEL_DB_NAME');
    $username = getenv('RV_HOTEL_DB_USER');
    $password = getenv('RV_HOTEL_DB_PASSWORD');

    $host = $host === false ? '127.0.0.1' : $host;
    $port = $port === false ? '3308' : $port;
    $database = $database === false ? 'rv_hotel' : $database;
    $username = $username === false ? 'root' : $username;
    $password = $password === false ? '' : $password;

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database
    );

    $connection = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}
