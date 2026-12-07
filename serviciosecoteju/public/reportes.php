<?php
require_once is_file(__DIR__ . '/../comun.php')
    ? __DIR__ . '/../comun.php'
    : __DIR__ . '/interno/comun.php';

function imagen(mixed $valor): ?string
{
    if ($valor === null || $valor === '') {
        return null;
    }
    if (is_string($valor) && preg_match('#^data:(image/(?:jpeg|png|webp|gif));base64,#', $valor, $partes)) {
        $bytes = base64_decode(substr($valor, strlen($partes[0])), true);
        if ($bytes !== false && strlen($bytes) <= 1_000_000) {
            $info = @getimagesizefromstring($bytes);
            if ($info && $info['mime'] === $partes[1]) {
                return $partes[0] . base64_encode($bytes);
            }
        }
    }
    respuesta(400, 'Selecciona una imagen JPG, PNG, WebP o GIF de hasta 1 MB.');
}

$metodo = servicio(['GET', 'POST', 'PUT']);
$db = conexion();
$perfil = usuario($db);
$id = isset($_GET['id']) ? entero($_GET['id']) : null;

if ($metodo === 'GET') {
    $condiciones = [];
    $parametros = [];
    if ($perfil['rol'] !== 'administrador') {
        $condiciones[] = $perfil['rol'] === 'ciudadano' ? 'r.ciudadano_id = ?' : 'r.recolector_id = ?';
        $parametros[] = $perfil['id'];
    }
    if ($id !== null) {
        $condiciones[] = 'r.id = ?';
        $parametros[] = $id;
    }
    $where = $condiciones ? ' WHERE ' . implode(' AND ', $condiciones) : '';
    $imagenes = $id === null ? '' : ', r.foto AS photo, r.evidencia AS evidence';
    $filas = consulta($db, "SELECT r.id AS numero, r.contenedor_id AS point, r.lugar AS place, r.tipo AS type,
        r.descripcion AS description, u.nombre AS worker, r.prioridad AS priority,
        r.recibido, r.asignado, r.iniciado, r.atendido $imagenes
        FROM reportes r LEFT JOIN usuarios u ON u.id = r.recolector_id $where ORDER BY r.id DESC", $parametros)->fetchAll();

    foreach ($filas as &$fila) {
        $fila['id'] = 'ET-' . $fila['numero'];
        $fila['dates'] = [];
        foreach (['recibido', 'asignado', 'iniciado', 'atendido'] as $campo) {
            if ($fila[$campo]) {
                $fila['dates'][] = str_replace(' ', 'T', $fila[$campo]) . 'Z';
            }
            unset($fila[$campo]);
        }
    }
    if ($id !== null) {
        if (!$filas) {
            respuesta(404, 'Reporte no encontrado.');
        }
        respuesta(200, 'Reporte consultado.', ['reporte' => $filas[0]]);
    }
    respuesta(200, 'Reportes consultados.', ['reportes' => $filas]);
}

if ($metodo === 'POST') {
    if ($perfil['rol'] !== 'ciudadano') {
        respuesta(403, 'Solo el perfil ciudadano puede registrar reportes.');
    }
    $datos = entrada();
    $tipo = texto($datos, 'type', 40, 'El tipo de incidencia');
    if (!in_array($tipo, ['Contenedor lleno', 'Contenedor por llenarse', 'Basura desbordada', 'Malos olores', 'Contenedor dañado'], true)) {
        respuesta(400, 'Selecciona un tipo de incidencia válido.');
    }
    $descripcion = texto($datos, 'description', 500, 'La descripción');
    $foto = imagen($datos['photo'] ?? null);
    $punto = empty($datos['point']) ? null : entero($datos['point']);
    $nivel = match ($tipo) {
        'Contenedor lleno', 'Basura desbordada' => 2,
        'Contenedor por llenarse' => 1,
        default => null,
    };
    if ($punto === null) {
        $lugar = texto($datos, 'place', 250, 'La ubicación', 3);
        consulta($db, 'INSERT INTO reportes (ciudadano_id, lugar, tipo, descripcion, foto) VALUES (?, ?, ?, ?, ?)',
            [$perfil['id'], $lugar, $tipo, $descripcion, $foto]);
    } else {
        $stmt = consulta($db, "INSERT INTO reportes (ciudadano_id, contenedor_id, lugar, tipo, descripcion, foto)
            SELECT ?, id, CONCAT_WS(' · ', nombre, LEFT(lugar, 145)), ?, ?, ?
            FROM contenedores WHERE id = ? AND activo = TRUE",
            [$perfil['id'], $tipo, $descripcion, $foto, $punto]);
        if (!$stmt->rowCount()) {
            respuesta(400, 'Selecciona un contenedor activo.');
        }
        if ($nivel !== null) {
            consulta($db, 'UPDATE contenedores SET nivel = ? WHERE id = ? AND activo = TRUE', [$nivel, $punto]);
        }
    }
    $numero = (int) $db->lastInsertId();
    respuesta(201, 'Reporte registrado con folio ET-' . $numero . '.', ['numero' => $numero]);
}

if ($perfil['rol'] === 'ciudadano') {
    respuesta(403, 'Tu perfil no tiene permiso para actualizar reportes.');
}
if ($id === null) {
    respuesta(400, 'Selecciona un reporte.');
}
$datos = entrada();
if ($perfil['rol'] === 'administrador') {
    $recolector = entero($datos['recolector'] ?? null);
    $prioridad = $datos['prioridad'] ?? '';
    if (!in_array($prioridad, ['Normal', 'Alta'], true)) {
        respuesta(400, 'Selecciona una prioridad válida.');
    }
    $stmt = consulta($db, "UPDATE reportes r JOIN usuarios u ON u.id = ? AND u.rol = 'recolector'
        SET r.recolector_id = u.id, r.prioridad = ?, r.asignado = NOW()
        WHERE r.id = ? AND r.asignado IS NULL", [$recolector, $prioridad, $id]);
} else {
    $accion = $datos['accion'] ?? '';
    if ($accion === 'iniciar') {
        $stmt = consulta($db, 'UPDATE reportes SET iniciado = NOW()
            WHERE id = ? AND recolector_id = ? AND asignado IS NOT NULL AND iniciado IS NULL', [$id, $perfil['id']]);
    } elseif ($accion === 'atender') {
        $stmt = consulta($db, 'UPDATE reportes SET atendido = NOW(), evidencia = ?
            WHERE id = ? AND recolector_id = ? AND iniciado IS NOT NULL AND atendido IS NULL',
            [imagen($datos['evidence'] ?? null), $id, $perfil['id']]);
        if ($stmt->rowCount()) {
            consulta($db, "UPDATE contenedores c JOIN reportes r ON r.contenedor_id = c.id
                SET c.nivel = 0 WHERE r.id = ? AND c.activo = TRUE
                AND r.tipo IN ('Contenedor lleno', 'Contenedor por llenarse', 'Basura desbordada')", [$id]);
        }
    } else {
        respuesta(400, 'Selecciona una acción válida.');
    }
}
if (!$stmt->rowCount()) {
    respuesta(409, 'El reporte cambió de estado o no está disponible para esta acción.');
}
respuesta(200, 'Reporte actualizado.');

