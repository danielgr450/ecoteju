<?php
require_once __DIR__ . '/../comun.php';

$metodo = servicio(['GET', 'POST']);
$db = conexion();
$perfil = usuario($db);

if ($metodo === 'GET') {
    if ($perfil['rol'] === 'ciudadano') {
        $filas = consulta($db, 'SELECT reporte_id AS reporte, estrellas, comentario, creado
            FROM calificaciones WHERE ciudadano_id = ? ORDER BY creado DESC', [$perfil['id']])->fetchAll();
        respuesta(200, 'Calificaciones consultadas.', ['calificaciones' => $filas]);
    }

    if ($perfil['rol'] === 'recolector') {
        $resumen = consulta($db, 'SELECT COALESCE(ROUND(AVG(estrellas), 1), 0) AS promedio,
            COUNT(*) AS total FROM calificaciones WHERE recolector_id = ?', [$perfil['id']])->fetch();
        $filas = consulta($db, 'SELECT c.reporte_id AS reporte, c.estrellas, c.comentario, c.creado,
            r.tipo, r.lugar FROM calificaciones c JOIN reportes r ON r.id = c.reporte_id
            WHERE c.recolector_id = ? ORDER BY c.creado DESC', [$perfil['id']])->fetchAll();
        respuesta(200, 'Calificaciones consultadas.', [
            'promedio' => (float) $resumen['promedio'],
            'total' => (int) $resumen['total'],
            'calificaciones' => $filas,
        ]);
    }

    $filas = consulta($db, 'SELECT u.id AS recolector, u.nombre, COALESCE(ROUND(AVG(c.estrellas), 1), 0) AS promedio,
        COUNT(c.id) AS total FROM usuarios u LEFT JOIN calificaciones c ON c.recolector_id = u.id
        WHERE u.rol = "recolector" GROUP BY u.id, u.nombre ORDER BY u.nombre')->fetchAll();
    respuesta(200, 'Calificaciones consultadas.', ['recolectores' => $filas]);
}

usuario($db, 'ciudadano');
$datos = entrada();
$reporte = entero($datos['reporte'] ?? null);
$estrellas = entero($datos['estrellas'] ?? null, 1, 5);
$comentario = null;
if (array_key_exists('comentario', $datos) && $datos['comentario'] !== '') {
    $comentario = texto($datos, 'comentario', 300, 'El comentario');
}

$reporteInfo = consulta($db, 'SELECT id, recolector_id, atendido FROM reportes
    WHERE id = ? AND ciudadano_id = ?', [$reporte, $perfil['id']])->fetch();
if (!$reporteInfo) {
    respuesta(404, 'El reporte no pertenece a tu cuenta.');
}
if (!$reporteInfo['recolector_id'] || !$reporteInfo['atendido']) {
    respuesta(409, 'Solo puedes calificar reportes atendidos por un recolector.');
}
if (consulta($db, 'SELECT 1 FROM calificaciones WHERE reporte_id = ?', [$reporte])->fetchColumn()) {
    respuesta(409, 'Este reporte ya tiene una calificación.');
}

consulta($db, 'INSERT INTO calificaciones (reporte_id, ciudadano_id, recolector_id, estrellas, comentario)
    VALUES (?, ?, ?, ?, ?)', [$reporte, $perfil['id'], $reporteInfo['recolector_id'], $estrellas, $comentario]);
respuesta(201, 'Calificación registrada. Gracias por evaluar la atención.');
