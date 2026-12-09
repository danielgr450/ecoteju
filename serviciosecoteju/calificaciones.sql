-- Ejecuta este archivo una vez en la base de datos ecoteju existente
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
