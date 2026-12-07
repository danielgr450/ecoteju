<?php
require_once __DIR__ . '/../comun.php';

function coordenada(mixed $valor, int $limite): float
{
    if (is_numeric($valor) && abs((float) $valor) <= $limite) {
        return (float) $valor;
    }
    respuesta(400, 'Coordenadas inválidas.');
}

function coordenadaOpcional(mixed $valor, int $limite): ?float
{
    if ($valor === null || $valor === '') {
        return null;
    }
    return coordenada($valor, $limite);
}

$metodo = servicio(['GET', 'POST', 'PUT', 'DELETE']);
$db = conexion();
if ($metodo === 'GET') {
    $puntos = consulta($db, 'SELECT id, nombre AS name, lugar AS place, lat, lng, nivel AS level, fuente, verificado, estado_ubicacion AS locationStatus
        FROM contenedores WHERE activo = TRUE ORDER BY nombre, id')->fetchAll();
    foreach ($puntos as &$punto) {
        $punto['lat'] = $punto['lat'] === null ? null : (float) $punto['lat'];
        $punto['lng'] = $punto['lng'] === null ? null : (float) $punto['lng'];
    }
    respuesta(200, 'Contenedores consultados.', ['puntos' => $puntos]);
}

usuario($db, 'administrador');
$id = $metodo === 'POST' ? null : entero($_GET['id'] ?? null);
if ($metodo === 'DELETE') {
    $stmt = consulta($db, 'UPDATE contenedores SET activo = FALSE WHERE id = ? AND activo = TRUE', [$id]);
    if (!$stmt->rowCount()) {
        respuesta(404, 'Contenedor no encontrado.');
    }
    respuesta(200, 'Contenedor retirado del mapa.');
}

$datos = entrada();
$fuente = texto($datos, 'fuente', 500, 'La fuente');
if (!filter_var($fuente, FILTER_VALIDATE_URL) || parse_url($fuente, PHP_URL_SCHEME) !== 'https') {
    respuesta(400, 'Escribe un enlace HTTPS para la fuente.');
}
$fecha = texto($datos, 'verificado', 10, 'La fecha de verificación', 10);
$partes = explode('-', $fecha);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)
    || !checkdate((int) $partes[1], (int) $partes[2], (int) $partes[0])
    || $fecha > gmdate('Y-m-d') || $fecha < '1900-01-01') {
    respuesta(400, 'Fecha de verificación inválida.');
}
$valores = [
    texto($datos, 'name', 100, 'El nombre'), texto($datos, 'place', 250, 'El lugar'),
    coordenadaOpcional($datos['lat'] ?? null, 85), coordenadaOpcional($datos['lng'] ?? null, 180),
    entero($datos['level'] ?? null, 0, 2), $fuente, $fecha,
    in_array($datos['locationStatus'] ?? '', ['reportado', 'documentado', 'por verificar'], true)
        ? $datos['locationStatus'] : 'por verificar',
];
if ($metodo === 'POST') {
    consulta($db, 'INSERT INTO contenedores (nombre, lugar, lat, lng, nivel, fuente, verificado, estado_ubicacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $valores);
    respuesta(201, 'Contenedor registrado.');
}

$stmt = consulta($db, 'UPDATE contenedores SET nombre = ?, lugar = ?, lat = ?, lng = ?, nivel = ?, fuente = ?, verificado = ?, estado_ubicacion = ?
    WHERE id = ? AND activo = TRUE', [...$valores, $id]);
if (!$stmt->rowCount() && !consulta($db, 'SELECT id FROM contenedores WHERE id = ? AND activo = TRUE', [$id])->fetch()) {
    respuesta(404, 'Contenedor no encontrado.');
}
respuesta(200, 'Contenedor actualizado.');

