param([string]$Base = 'http://localhost:8081')
$ErrorActionPreference = 'Stop'
$clave = $env:ECOTEJU_NUEVA_CLAVE
if (!$clave) { throw 'Configura ECOTEJU_NUEVA_CLAVE con la contraseña de las cuentas de prueba.' }

function Solicitud {
    param([string]$Ruta, [string]$Metodo = 'GET', [int]$Estado = 200, [hashtable]$Datos, [string]$Token)
    $headers = @{ Origin = 'http://localhost:4200' }
    if ($Token) { $headers.Authorization = "Bearer $Token" }
    $parametros = @{ Uri = "$Base/$Ruta"; Method = $Metodo; Headers = $headers; SkipHttpErrorCheck = $true }
    if ($null -ne $Datos) {
        $parametros.ContentType = 'application/json'
        $parametros.Body = $Datos | ConvertTo-Json -Compress
    }
    $r = Invoke-WebRequest @parametros
    if ($r.StatusCode -ne $Estado) { throw "$Metodo $Ruta esperaba $Estado y recibió $($r.StatusCode): $($r.Content)" }
    if ($r.Headers['Access-Control-Allow-Origin'] -ne 'http://localhost:4200') { throw 'Falta la cabecera CORS esperada.' }
    if ($r.Content) { $r.Content | ConvertFrom-Json }
}

function Entrar([string]$Correo) {
    (Solicitud 'sesion.php' POST -Datos @{ correo = $Correo; clave = $clave }).token
}

$identificador = [guid]::NewGuid().ToString('N')
$correo = "$identificador@example.test"
$otroCorreo = "otro-$identificador@example.test"
$contenedor = @{ name = "Prueba $identificador"; place = 'Registro temporal'; lat = 18.9; lng = -100.15; level = 0; fuente = 'https://example.test/prueba'; verificado = '2026-01-01' }
$payload = @{ type = 'Malos olores'; description = 'Reporte de integración'; place = 'Ubicación de prueba' }
Solicitud 'contenedores.php' OPTIONS 204
Solicitud 'contenedores.php' | Out-Null
Solicitud 'reportes.php' GET 401 | Out-Null
Solicitud 'reportes.php' POST 401 -Datos $payload | Out-Null
Solicitud 'registrar.php' POST 400 -Datos @{ nombre = 'Persona'; correo = 'invalido'; clave = $clave } | Out-Null
Solicitud 'registrar.php' POST 201 -Datos @{ nombre = 'Persona de prueba'; correo = $correo; clave = $clave; rol = 'administrador' } | Out-Null
Solicitud 'registrar.php' POST 409 -Datos @{ nombre = 'Persona de prueba'; correo = $correo; clave = $clave } | Out-Null
Solicitud 'registrar.php' POST 201 -Datos @{ nombre = 'Otra persona'; correo = $otroCorreo; clave = $clave } | Out-Null
Solicitud 'sesion.php' POST 401 -Datos @{ correo = $correo; clave = 'Incorrecta123' } | Out-Null
$ciudadano = Entrar $correo
$otroCiudadano = Entrar $otroCorreo
$admin = Entrar 'admin@example.test'
$recolector = Entrar 'recolector@example.test'
$otroRecolector = Entrar 'otro@example.test'
if ((Solicitud 'sesion.php' -Token $ciudadano).usuario.rol -ne 'ciudadano') { throw 'El registro elevó el rol.' }
Solicitud 'contenedores.php' POST 403 -Datos $contenedor -Token $ciudadano | Out-Null
Solicitud 'recolectores.php' GET 403 -Token $ciudadano | Out-Null
Solicitud 'contenedores.php' POST 201 -Datos $contenedor -Token $admin | Out-Null
$punto = (Solicitud 'contenedores.php').puntos | Where-Object name -eq $contenedor.name | Select-Object -First 1
if (!$punto.id) { throw 'No se encontró el marcador creado.' }
$contenedor.level = 2
Solicitud "contenedores.php?id=$($punto.id)" PUT -Datos $contenedor -Token $admin | Out-Null
if ((Solicitud 'contenedores.php').puntos.Where({ $_.id -eq $punto.id })[0].level -ne 2) { throw 'El estado no se actualizó.' }
Solicitud 'reportes.php' POST 400 -Datos ($payload + @{ photo = 'texto inválido' }) -Token $ciudadano | Out-Null
$num = (Solicitud 'reportes.php' POST 201 -Datos ($payload + @{ point = $punto.id }) -Token $ciudadano).numero
$ruta = "reportes.php?id=$num"
Solicitud $ruta GET 404 -Token $otroCiudadano | Out-Null
Solicitud $ruta PUT 403 -Datos @{ accion = 'iniciar' } -Token $ciudadano | Out-Null
$personal = (Solicitud 'recolectores.php' -Token $admin).recolectores | Where-Object correo -eq 'recolector@example.test'
Solicitud $ruta PUT -Datos @{ recolector = $personal.id; prioridad = 'Alta' } -Token $admin | Out-Null
Solicitud $ruta PUT 409 -Datos @{ recolector = $personal.id; prioridad = 'Normal' } -Token $admin | Out-Null
Solicitud $ruta PUT 409 -Datos @{ accion = 'iniciar' } -Token $otroRecolector | Out-Null
Solicitud $ruta PUT 409 -Datos @{ accion = 'atender' } -Token $recolector | Out-Null
Solicitud $ruta PUT -Datos @{ accion = 'iniciar' } -Token $recolector | Out-Null
$foto = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'
Solicitud $ruta PUT -Datos @{ accion = 'atender'; evidence = $foto } -Token $recolector | Out-Null
$detalle = (Solicitud $ruta -Token $ciudadano).reporte
if ($detalle.dates.Count -ne 4 -or $detalle.evidence -ne $foto) { throw 'No se guardó el seguimiento completo.' }
Solicitud "contenedores.php?id=$($punto.id)" DELETE -Token $admin | Out-Null
if ((Solicitud 'contenedores.php').puntos | Where-Object id -eq $punto.id) { throw 'El punto retirado sigue visible.' }
Solicitud $ruta -Token $ciudadano | Out-Null
Solicitud 'reportes.php' POST 201 -Datos $payload -Token $ciudadano | Out-Null
Solicitud 'sesion.php' DELETE -Token $ciudadano | Out-Null
Solicitud 'sesion.php' GET 401 -Token $ciudadano | Out-Null
'Pruebas de EcoTeju completadas.'

