-- Migración 007: recepción (rol, turnos manuales sin cuenta, seña y solicitud convertida en turno).
-- Idempotente: se puede correr más de una vez (MySQL 5.7+ / MariaDB 10.x). Requiere la 006.

ALTER TABLE usuarios MODIFY rol ENUM('admin','general','recepcion') NOT NULL DEFAULT 'general';
ALTER TABLE turnos MODIFY usuario_id INT NULL;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'turnos' AND COLUMN_NAME = 'cliente_nombre');
SET @q := IF(@e = 0, 'ALTER TABLE turnos ADD COLUMN cliente_nombre VARCHAR(80) NULL AFTER usuario_id', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'turnos' AND COLUMN_NAME = 'cliente_telefono');
SET @q := IF(@e = 0, 'ALTER TABLE turnos ADD COLUMN cliente_telefono VARCHAR(30) NULL AFTER cliente_nombre', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'turnos' AND COLUMN_NAME = 'origen');
SET @q := IF(@e = 0, 'ALTER TABLE turnos ADD COLUMN origen ENUM(''web'',''recepcion'') NOT NULL DEFAULT ''web''', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'turnos' AND COLUMN_NAME = 'sena_estado');
SET @q := IF(@e = 0, 'ALTER TABLE turnos ADD COLUMN sena_estado ENUM(''no_aplica'',''pendiente'',''recibida'') NOT NULL DEFAULT ''no_aplica''', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'turnos' AND COLUMN_NAME = 'sena_monto');
SET @q := IF(@e = 0, 'ALTER TABLE turnos ADD COLUMN sena_monto DECIMAL(10,2) NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @e := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'solicitudes' AND COLUMN_NAME = 'turno_id');
SET @q := IF(@e = 0, 'ALTER TABLE solicitudes ADD COLUMN turno_id INT NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
