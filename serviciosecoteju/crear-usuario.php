<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/conexion.php';
if ($argc !== 4 || !in_array($argv[1], ['administrador', 'recolector'], true)
    || !filter_var($argv[2], FILTER_VALIDATE_EMAIL) || strlen($argv[2]) > 254
    || mb_strlen(trim($argv[3])) < 3 || mb_strlen(trim($argv[3])) > 100) {
    exit("Uso: php crear-usuario.php administrador|recolector correo \"Nombre completo\"\n");
}
$clave = getenv('ECOTEJU_NUEVA_CLAVE');
if ($clave === false || mb_strlen($clave) < 8 || strlen($clave) > 72) {
    fwrite(STDERR, "Configura ECOTEJU_NUEVA_CLAVE con al menos 8 caracteres y hasta 72 bytes.\n");
    exit(1);
}
try {
    $stmt = conexion()->prepare('INSERT INTO usuarios (nombre, correo, clave, rol) VALUES (?, ?, ?, ?)');
    $stmt->execute([trim($argv[3]), strtolower($argv[2]), password_hash($clave, PASSWORD_DEFAULT), $argv[1]]);
    echo "Usuario creado.\n";
} catch (PDOException $error) {
    fwrite(STDERR, ($error->errorInfo[1] ?? null) === 1062 ? "El correo ya está registrado.\n" : "No se pudo crear el usuario. Revisa la conexión.\n");
    exit(1);
}

