CREATE DATABASE IF NOT EXISTS ecoteju CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ecoteju;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(254) NOT NULL UNIQUE,
    clave VARCHAR(255) NOT NULL,
    rol ENUM('ciudadano','recolector','administrador') NOT NULL DEFAULT 'ciudadano'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sesiones (
    token CHAR(64) PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    vence DATETIME NOT NULL,
    INDEX (vence),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contenedores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    lugar VARCHAR(250) NOT NULL,
    lat DECIMAL(9,6) NULL,
    lng DECIMAL(9,6) NULL,
    nivel TINYINT UNSIGNED NOT NULL DEFAULT 0,
    fuente VARCHAR(500) NOT NULL,
    verificado DATE NOT NULL,
    estado_ubicacion ENUM('reportado','documentado','por verificar') NOT NULL DEFAULT 'por verificar',
    activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reportes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ciudadano_id INT UNSIGNED NOT NULL,
    contenedor_id INT UNSIGNED NULL,
    lugar VARCHAR(250) NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    descripcion VARCHAR(500) NOT NULL,
    foto MEDIUMTEXT NULL,
    evidencia MEDIUMTEXT NULL,
    recolector_id INT UNSIGNED NULL,
    prioridad ENUM('Normal','Alta') NOT NULL DEFAULT 'Normal',
    recibido DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    asignado DATETIME NULL,
    iniciado DATETIME NULL,
    atendido DATETIME NULL,
    FOREIGN KEY (ciudadano_id) REFERENCES usuarios(id),
    FOREIGN KEY (recolector_id) REFERENCES usuarios(id),
    FOREIGN KEY (contenedor_id) REFERENCES contenedores(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS intentos_acceso (
    origen CHAR(64) PRIMARY KEY,
    ventana BIGINT NOT NULL,
    intentos INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS calificaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporte_id INT UNSIGNED NOT NULL UNIQUE,
    ciudadano_id INT UNSIGNED NOT NULL,
    recolector_id INT UNSIGNED NOT NULL,
    estrellas TINYINT UNSIGNED NOT NULL,
    comentario VARCHAR(300) NULL,
    creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE,
    FOREIGN KEY (ciudadano_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (recolector_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT chk_calificacion_estrellas CHECK (estrellas BETWEEN 1 AND 5),
    INDEX (recolector_id),
    INDEX (ciudadano_id)
) ENGINE=InnoDB;

-- Los hallazgos sin coordenadas verificadas están en fuentes-tejupilco.md.
