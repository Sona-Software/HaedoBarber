-- Migración 006: motor multirubro (categorías, quién hace qué, horarios por profesional, francos y solicitudes).
-- Idempotente: se puede correr más de una vez (MySQL 5.7+ / MariaDB 10.x).

-- 1) Categorías de servicios
CREATE TABLE IF NOT EXISTS categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1
);

INSERT INTO categorias (nombre, orden, activo)
SELECT 'General', 0, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nombre = 'General');

-- 2) Columnas nuevas en servicios
SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'servicios' AND COLUMN_NAME = 'categoria_id');
SET @q := IF(@e = 0, 'ALTER TABLE servicios ADD COLUMN categoria_id INT NULL AFTER id', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'servicios' AND COLUMN_NAME = 'modo_reserva');
SET @q := IF(@e = 0, 'ALTER TABLE servicios ADD COLUMN modo_reserva ENUM(''directa'',''solicitud'') NOT NULL DEFAULT ''directa''', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'servicios' AND COLUMN_NAME = 'precio_tipo');
SET @q := IF(@e = 0, 'ALTER TABLE servicios ADD COLUMN precio_tipo ENUM(''fijo'',''desde'',''consultar'') NOT NULL DEFAULT ''fijo''', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'servicios' AND COLUMN_NAME = 'paso_min');
SET @q := IF(@e = 0, 'ALTER TABLE servicios ADD COLUMN paso_min INT NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'servicios' AND COLUMN_NAME = 'sena_nota');
SET @q := IF(@e = 0, 'ALTER TABLE servicios ADD COLUMN sena_nota VARCHAR(255) NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 3) Servicios existentes pasan a la categoría General; luego categoria_id es obligatoria con FK
UPDATE servicios SET categoria_id = (SELECT id FROM categorias WHERE nombre = 'General' ORDER BY id LIMIT 1) WHERE categoria_id IS NULL;
ALTER TABLE servicios MODIFY categoria_id INT NOT NULL;

SET @e := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'servicios' AND CONSTRAINT_NAME = 'fk_servicios_categoria');
SET @q := IF(@e = 0, 'ALTER TABLE servicios ADD CONSTRAINT fk_servicios_categoria FOREIGN KEY (categoria_id) REFERENCES categorias(id)', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- 4) Quién hace qué
CREATE TABLE IF NOT EXISTS servicio_profesional (
    servicio_id INT NOT NULL,
    barbero_id INT NOT NULL,
    PRIMARY KEY (servicio_id, barbero_id),
    CONSTRAINT fk_sp_servicio FOREIGN KEY (servicio_id) REFERENCES servicios(id) ON DELETE CASCADE,
    CONSTRAINT fk_sp_barbero FOREIGN KEY (barbero_id) REFERENCES barberos(id) ON DELETE CASCADE
);

-- Primera vez (tabla vacía): todos los servicios existentes quedan asignados a todos los profesionales,
-- para que lo ya cargado siga siendo reservable. Después se ajusta desde Admin > Barberos > Servicios y horarios.
INSERT INTO servicio_profesional (servicio_id, barbero_id)
SELECT s.id, b.id FROM servicios s CROSS JOIN barberos b
WHERE NOT EXISTS (SELECT 1 FROM servicio_profesional);

-- 5) Horarios por profesional (dia_semana ISO 1 = lunes ... 7 = domingo)
CREATE TABLE IF NOT EXISTS horarios_profesional (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barbero_id INT NOT NULL,
    dia_semana TINYINT NOT NULL,
    inicio TIME NOT NULL,
    fin TIME NOT NULL,
    INDEX idx_hp_barbero (barbero_id, dia_semana),
    CONSTRAINT fk_hp_barbero FOREIGN KEY (barbero_id) REFERENCES barberos(id) ON DELETE CASCADE
);

-- 6) Francos / bloqueos por fechas
CREATE TABLE IF NOT EXISTS bloqueos_profesional (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barbero_id INT NOT NULL,
    fecha_desde DATE NOT NULL,
    fecha_hasta DATE NOT NULL,
    motivo VARCHAR(120) NULL,
    INDEX idx_bp_barbero (barbero_id, fecha_desde, fecha_hasta),
    CONSTRAINT fk_bp_barbero FOREIGN KEY (barbero_id) REFERENCES barberos(id) ON DELETE CASCADE
);

-- 7) Solicitudes (servicios que se piden y se coordinan por WhatsApp)
CREATE TABLE IF NOT EXISTS solicitudes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    servicio_id INT NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    telefono VARCHAR(20) NOT NULL,
    mensaje TEXT NULL,
    preferencia VARCHAR(120) NULL,
    estado ENUM('nueva','contactada','agendada','descartada') NOT NULL DEFAULT 'nueva',
    ip VARCHAR(45) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sol_estado (estado, creado_en),
    INDEX idx_sol_ip (ip, creado_en),
    CONSTRAINT fk_sol_servicio FOREIGN KEY (servicio_id) REFERENCES servicios(id)
);
