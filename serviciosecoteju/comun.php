<?php
require_once __DIR__ . '/conexion.php';

function respuesta(int $codigo, string $mensaje, array $datos = []): never
{
    http_response_code($codigo);
    echo json_encode(['success' => $codigo < 400, 'message' => $mensaje] + $datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function servicio(array $metodos): string
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('Vary: Origin');
    $origen = $_SERVER['HTTP_ORIGIN'] ?? '';
    $basePermitidos = ['https://ecoteju.vercel.app', 'https://localhost', 'http://localhost', 'capacitor://localhost', 'http://localhost:4200', 'http://localhost:8100', 'http://127.0.0.1:4200', 'http://127.0.0.1:8100'];
    $configurados = explode(',', getenv('ECOTEJU_ORIGENES') ?: '');
    $permitidos = array_unique(array_filter([...$basePermitidos, ...array_map('trim', $configurados)]));
    if (in_array($origen, array_map('trim', $permitidos), true)) {
        header('Access-Control-Allow-Origin: ' . $origen);
    }
    $permitidosHttp = implode(', ', [...$metodos, 'OPTIONS']);
    header('Access-Control-Allow-Methods: ' . $permitidosHttp);
    header('Access-Control-Allow-Headers: Content-Type, Authorization');

    set_exception_handler(function (Throwable $error): void {
        error_log($error->getMessage());
        respuesta(500, 'No se pudo completar la operación.');
    });

    $metodo = $_SERVER['REQUEST_METHOD'];
    if ($metodo === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    if (!in_array($metodo, $metodos, true)) {
        header('Allow: ' . $permitidosHttp);
        respuesta(405, 'Método no permitido.');
    }
    return $metodo;
}

function consulta(PDO $db, string $sql, array $valores = []): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($valores);
    return $stmt;
}

function entrada(): array
{
    $cuerpo = file_get_contents('php://input', false, null, 0, 1_400_001);
    if (strlen($cuerpo) > 1_400_000) {
        respuesta(413, 'El archivo es demasiado grande.');
    }
    $json = json_decode($cuerpo);
    if (!$json instanceof stdClass) {
        respuesta(400, 'JSON inválido.');
    }
    return (array) $json;
}

function texto(array $datos, string $campo, int $maximo, string $etiqueta, int $minimo = 1): string
{
    $valor = $datos[$campo] ?? '';
    if (is_string($valor)) {
        $valor = trim($valor);
        $largo = mb_strlen($valor, 'UTF-8');
        if ($largo >= $minimo && $largo <= $maximo) {
            return $valor;
        }
    }
    respuesta(400, "$etiqueta debe tener entre $minimo y $maximo caracteres.");
}

function entero(mixed $valor, int $minimo = 1, int $maximo = 2147483647): int
{
    $numero = is_int($valor) || is_string($valor)
        ? filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimo, 'max_range' => $maximo]])
        : false;
    if ($numero === false) {
        respuesta(400, 'Número inválido.');
    }
    return $numero;
}

function token(): string
{
    $autorizacion = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? $_SERVER['HTTP_X_AUTHORIZATION']
        ?? '';
    if (!$autorizacion && function_exists('getallheaders')) {
        foreach (getallheaders() as $nombre => $valor) {
            if (strcasecmp($nombre, 'Authorization') === 0 || strcasecmp($nombre, 'X-Authorization') === 0) {
                $autorizacion = $valor;
                break;
            }
        }
    }
    if (!preg_match('/^Bearer ([a-f0-9]{64})$/D', trim($autorizacion), $coincidencia)) {
        respuesta(401, 'Inicia sesión para continuar.');
    }
    return hash('sha256', $coincidencia[1]);
}

function usuario(PDO $db, string ...$roles): array
{
    $usuario = consulta($db, 'SELECT u.id, u.nombre, u.rol FROM sesiones s JOIN usuarios u ON u.id = s.usuario_id WHERE s.token = ? AND s.vence > NOW()', [token()])->fetch();
    if (!$usuario) {
        respuesta(401, 'Tu sesión venció. Inicia sesión nuevamente.');
    }
    if ($roles && !in_array($usuario['rol'], $roles, true)) {
        respuesta(403, 'Tu perfil no tiene permiso para esta acción.');
    }
    return $usuario;
}

function credenciales(array $datos, bool $registro): array
{
    $correo = strtolower(texto($datos, 'correo', 254, 'El correo'));
    $clave = $datos['clave'] ?? '';
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        respuesta(400, 'Correo inválido.');
    }
    if (!is_string($clave) || strlen($clave) > 72 || str_contains($clave, "\0") ||
        mb_strlen($clave, 'UTF-8') < ($registro ? 8 : 1)) {
        respuesta(400, 'Escribe una contraseña válida. Para el registro usa al menos 8 caracteres y hasta 72 bytes.');
    }
    return [$correo, $clave];
}

