<?php
require_once __DIR__ . '/../comun.php';
servicio(['POST']);
$datos = entrada();
[$correo, $clave] = credenciales($datos, true);
$nombre = texto($datos, 'nombre', 100, 'El nombre', 3);

try {
    consulta(conexion(), 'INSERT INTO usuarios (nombre, correo, clave) VALUES (?, ?, ?)',
        [$nombre, $correo, password_hash($clave, PASSWORD_DEFAULT)]);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? 0) === 1062) {
        respuesta(409, 'El correo ya está registrado.');
    }
    throw $error;
}
respuesta(201, 'Usuario registrado correctamente.');

