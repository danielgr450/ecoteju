<?php

declare(strict_types=1);

function conexion(): PDO
{
    $host = getenv('MYSQLHOST');
    $port = getenv('MYSQLPORT') ?: '3306';
    $database = getenv('MYSQLDATABASE');
    $user = getenv('MYSQLUSER');
    $password = getenv('MYSQLPASSWORD');

    if ($host && $database && $user && $password !== false) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
    } else {
        $dsn = getenv('ECOTEJU_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=ecoteju;charset=utf8mb4';
        $user = getenv('ECOTEJU_DB_USUARIO') ?: 'root';
        $password = getenv('ECOTEJU_DB_CLAVE') ?: '';
    }

    $db = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $db->exec("SET time_zone = '+00:00'");
    return $db;
}

