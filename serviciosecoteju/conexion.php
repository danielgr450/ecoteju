<?php
function conexion(): PDO
{
    $dsn = getenv('ECOTEJU_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=ecoteju;charset=utf8mb4';
    $usuario = getenv('ECOTEJU_DB_USUARIO') ?: 'root';
    $clave = getenv('ECOTEJU_DB_CLAVE');
    $db = new PDO($dsn, $usuario, $clave === false ? '' : $clave, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $db->exec("SET time_zone = '+00:00'");
    return $db;
}

