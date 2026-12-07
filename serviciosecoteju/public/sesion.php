<?php
require_once __DIR__ . '/../comun.php';
$metodo = servicio(['GET', 'POST', 'DELETE']);
$db = conexion();

if ($metodo === 'GET') {
    respuesta(200, 'Sesión activa.', ['usuario' => usuario($db)]);
}
if ($metodo === 'DELETE') {
    consulta($db, 'DELETE FROM sesiones WHERE token = ?', [token()]);
    respuesta(200, 'Sesión cerrada.');
}

[$correo, $clave] = credenciales(entrada(), false);
$origen = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
$ventana = intdiv(time(), 900);
consulta($db, 'INSERT INTO intentos_acceso VALUES (?, ?, 1)
    ON DUPLICATE KEY UPDATE intentos = IF(ventana = ?, intentos + 1, 1), ventana = ?',
    [$origen, $ventana, $ventana, $ventana]);
$intentos = consulta($db, 'SELECT intentos FROM intentos_acceso WHERE origen = ?', [$origen])->fetchColumn();
if ($intentos > 20) {
    respuesta(429, 'Demasiados intentos. Intenta nuevamente en unos minutos.');
}

$cuenta = consulta($db, 'SELECT id, nombre, rol, clave FROM usuarios WHERE correo = ?', [$correo])->fetch();
$hash = $cuenta['clave'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
if (!password_verify($clave, $hash) || !$cuenta) {
    respuesta(401, 'Correo o contraseña incorrectos.');
}
if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
    consulta($db, 'UPDATE usuarios SET clave = ? WHERE id = ? AND clave = ?',
        [password_hash($clave, PASSWORD_DEFAULT), $cuenta['id'], $hash]);
}

$token = bin2hex(random_bytes(32));
consulta($db, 'DELETE FROM sesiones WHERE vence <= NOW()');
consulta($db, 'INSERT INTO sesiones VALUES (?, ?, NOW() + INTERVAL 8 HOUR)', [hash('sha256', $token), $cuenta['id']]);
unset($cuenta['clave']);
respuesta(200, 'Sesión iniciada.', ['token' => $token, 'usuario' => $cuenta]);

