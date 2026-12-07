<?php
require_once __DIR__ . '/../comun.php';
servicio(['GET', 'POST']);
$db = conexion();
usuario($db, 'administrador');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = entrada();
    $nombre = texto($datos, 'nombre', 100, 'El nombre', 3);
    [$correo, $clave] = credenciales($datos, true);
    try {
        consulta($db, "INSERT INTO usuarios (nombre, correo, clave, rol) VALUES (?, ?, ?, 'recolector')", [
            $nombre, $correo, password_hash($clave, PASSWORD_DEFAULT),
        ]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? 0) === 1062) {
            respuesta(409, 'El correo ya está registrado.');
        }
        throw $error;
    }
    respuesta(201, 'Recolector creado correctamente.');
}

$recolectores = consulta($db, "SELECT id, nombre, correo FROM usuarios WHERE rol = 'recolector' ORDER BY nombre, id")->fetchAll();
respuesta(200, 'Recolectores consultados.', ['recolectores' => $recolectores]);

