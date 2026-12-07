# EcoTeju

## Arranque local en Windows

1. Inicia Apache y MySQL en Wamp. Los servicios instalados están en `C:\wamp64\www\serviciosproyecto` y el mapa consulta `http://127.0.0.1/serviciosproyecto/contenedores.php`.
2. Para reinstalar la base en otro equipo, importa `serviciosecoteju/ecoteju.sql` desde phpMyAdmin o el cliente MySQL. El archivo crea la base `ecoteju` y conserva las tablas que ya existan con el mismo esquema.
3. En PowerShell, desde la raíz de Ionic, instala las dependencias con `npm ci` y ejecuta `npm start`. Abre `http://localhost:4200`.

La URL de desarrollo se ajusta en `src/environments/environment.ts`. Si cambias el origen de Ionic, indica los orígenes permitidos en `ECOTEJU_ORIGENES`, separados por comas. El backend local usa `127.0.0.1:3306`, usuario `root` y contraseña local vacía como valores iniciales. Si tu conexión difiere, configura `ECOTEJU_DSN`, `ECOTEJU_DB_USUARIO` y `ECOTEJU_DB_CLAVE` en el entorno de Apache y de la consola de alta de personal. Para publicar, usa HTTPS, sirve `www` desde Apache y configura una cuenta MySQL propia para la aplicación.

## Perfiles

- **Visitante**. Consulta el mapa sin iniciar sesión.
- **Ciudadano**. Crea su cuenta, registra reportes con una ubicación escrita o un contenedor del mapa y consulta sus propios folios. Puede adjuntar fotos.
- **Administrador**. Da de alta, edita y retira contenedores del mapa. Consulta reportes y asigna cada reporte recibido a un recolector.
- **Recolector**. Consulta sus asignaciones, inicia la atención y cierra el reporte con evidencia opcional.

Para crear personal, usa el mismo entorno de conexión que PHP. La contraseña debe tener al menos 8 caracteres y hasta 72 bytes.

```powershell
$env:ECOTEJU_NUEVA_CLAVE = Read-Host 'Contraseña inicial' -MaskInput
php serviciosecoteju/crear-usuario.php administrador admin@example.test "Administrador EcoTeju"
Remove-Item Env:ECOTEJU_NUEVA_CLAVE
```

Repite con el rol `recolector` y el correo correspondiente. El proyecto no trae cuentas de ejemplo. Los reportes locales del prototipo eran demostraciones y quedan fuera de la base nueva.

## Datos y pruebas

Consulta `serviciosecoteju/fuentes-tejupilco.md` para distinguir referencias oficiales de puntos pendientes. El mapa muestra los registros activos que se carguen con coordenadas y fuente. Retirar un contenedor conserva las referencias de reportes anteriores.

Para la prueba de integración, arranca una base de pruebas separada, importa el esquema y crea tres cuentas de personal. Usa `php crear-usuario.php` con la misma contraseña temporal para `admin@example.test`, `recolector@example.test` y `otro@example.test`. Define `ECOTEJU_NUEVA_CLAVE` con esa contraseña y ejecuta `pwsh -File serviciosecoteju/pruebas/api.ps1`. La prueba genera reportes y cuentas ciudadanas de ejemplo en esa base. Ejecuta `npm run build` para verificar la compilación de Ionic.
