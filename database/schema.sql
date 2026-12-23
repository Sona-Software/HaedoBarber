CREATE DATABASE IF NOT EXISTS turnero_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE turnero_db;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS solicitudes;
DROP TABLE IF EXISTS bloqueos_profesional;
DROP TABLE IF EXISTS horarios_profesional;
DROP TABLE IF EXISTS servicio_profesional;
DROP TABLE IF EXISTS turnos_intentos;
DROP TABLE IF EXISTS turnos;
DROP TABLE IF EXISTS barbero_fotos;
DROP TABLE IF EXISTS sede_galeria;
DROP TABLE IF EXISTS barberos;
DROP TABLE IF EXISTS servicios;
DROP TABLE IF EXISTS categorias;
DROP TABLE IF EXISTS sedes;
DROP TABLE IF EXISTS contactos;
DROP TABLE IF EXISTS intentos_acceso;
DROP TABLE IF EXISTS remember_tokens;
DROP TABLE IF EXISTS usuarios;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    apellido VARCHAR(80) NOT NULL,
    telefono VARCHAR(30),
    email VARCHAR(120) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    rol ENUM('admin','general','recepcion') NOT NULL DEFAULT 'general',
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ultimo_acceso DATETIME NULL
);

-- "Recordar inicio de sesion": un token (selector + hash SHA-256 del validator) por dispositivo.
CREATE TABLE remember_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    selector CHAR(18) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expira DATETIME NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_uso DATETIME NULL,
    UNIQUE KEY uq_remember_selector (selector),
    INDEX idx_remember_usuario (usuario_id, expira),
    CONSTRAINT fk_remember_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

-- Intentos de login/registro/contacto para bloqueo temporal (fuerza bruta / spam).
CREATE TABLE intentos_acceso (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(20) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    ident CHAR(64) NOT NULL DEFAULT '',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_intentos_tipo_ip (tipo, ip, creado_en),
    INDEX idx_intentos_tipo_ident (tipo, ident, creado_en)
);

CREATE TABLE contactos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL,
    asunto VARCHAR(150),
    mensaje TEXT NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE sedes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    direccion VARCHAR(150) NOT NULL,
    mapa_embed TEXT NULL,
    foto VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE sede_galeria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sede_id INT NOT NULL,
    foto VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sede_galeria_sede
        FOREIGN KEY (sede_id) REFERENCES sedes(id)
        ON DELETE CASCADE
);

CREATE TABLE barberos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    especialidad VARCHAR(120),
    foto VARCHAR(255) NULL,
    sede_id INT NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_barberos_sede
        FOREIGN KEY (sede_id) REFERENCES sedes(id)
);

CREATE TABLE barbero_fotos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barbero_id INT NOT NULL,
    foto VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_barbero_fotos_barbero
        FOREIGN KEY (barbero_id) REFERENCES barberos(id)
        ON DELETE CASCADE
);

CREATE TABLE categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    activo TINYINT(1) NOT NULL DEFAULT 1
);

INSERT INTO categorias (nombre, orden, activo) VALUES ('General', 0, 1);

CREATE TABLE servicios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categoria_id INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    descripcion TEXT,
    precio DECIMAL(10,2) NOT NULL,
    duracion_min INT NOT NULL DEFAULT 30,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    modo_reserva ENUM('directa','solicitud') NOT NULL DEFAULT 'directa',
    precio_tipo ENUM('fijo','desde','consultar') NOT NULL DEFAULT 'fijo',
    paso_min INT NULL,
    sena_nota VARCHAR(255) NULL,
    CONSTRAINT fk_servicios_categoria
        FOREIGN KEY (categoria_id) REFERENCES categorias(id)
);

-- Quién hace qué
CREATE TABLE servicio_profesional (
    servicio_id INT NOT NULL,
    barbero_id INT NOT NULL,
    PRIMARY KEY (servicio_id, barbero_id),
    CONSTRAINT fk_sp_servicio FOREIGN KEY (servicio_id) REFERENCES servicios(id) ON DELETE CASCADE,
    CONSTRAINT fk_sp_barbero FOREIGN KEY (barbero_id) REFERENCES barberos(id) ON DELETE CASCADE
);

CREATE TABLE turnos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NULL, -- NULL = turno cargado por recepción (cliente sin cuenta)
    cliente_nombre VARCHAR(80) NULL,
    cliente_telefono VARCHAR(30) NULL,
    sede_id INT NOT NULL,
    barbero_id INT NOT NULL,
    servicio_id INT NOT NULL,
    fecha DATE NOT NULL,
    hora TIME NOT NULL,
    estado ENUM('pendiente','confirmado','cancelado','completado','ausente') NOT NULL DEFAULT 'pendiente',
    -- 1 = reserva de la "canasta": excedió el cupo semanal y el admin debe confirmarla o rechazarla.
    requiere_confirmacion TINYINT(1) NOT NULL DEFAULT 0,
    observaciones TEXT NULL,
    recordatorio_enviado TINYINT(1) NOT NULL DEFAULT 0,
    origen ENUM('web','recepcion') NOT NULL DEFAULT 'web',
    sena_estado ENUM('no_aplica','pendiente','recibida') NOT NULL DEFAULT 'no_aplica',
    sena_monto DECIMAL(10,2) NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    hora_activa TIME GENERATED ALWAYS AS (IF(estado IN ('pendiente','confirmado'), hora, NULL)) VIRTUAL,

    CONSTRAINT fk_turnos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id),

    CONSTRAINT fk_turnos_sede
        FOREIGN KEY (sede_id) REFERENCES sedes(id),

    CONSTRAINT fk_turnos_barbero
        FOREIGN KEY (barbero_id) REFERENCES barberos(id),

    CONSTRAINT fk_turnos_servicio
        FOREIGN KEY (servicio_id) REFERENCES servicios(id)
);

CREATE INDEX idx_turnos_usuario ON turnos(usuario_id);
CREATE INDEX idx_turnos_sede ON turnos(sede_id);
CREATE INDEX idx_turnos_barbero ON turnos(barbero_id);
CREATE INDEX idx_turnos_servicio ON turnos(servicio_id);
CREATE INDEX idx_turnos_fecha ON turnos(fecha);
CREATE INDEX idx_turnos_usuario_creado ON turnos(usuario_id, creado_en);
CREATE INDEX idx_turnos_canasta ON turnos(requiere_confirmacion, estado);
-- Solo turnos activos ocupan el horario (un turno cancelado libera el slot).
CREATE UNIQUE INDEX uq_turno_activo_barbero_fecha_hora
ON turnos(barbero_id, fecha, hora_activa);

-- Registro de intentos de reserva/cancelación (rate limiting por IP y cuenta).
CREATE TABLE turnos_intentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    usuario_id INT NULL,
    accion VARCHAR(20) NOT NULL,
    exito TINYINT(1) NOT NULL DEFAULT 0,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_intentos_ip (ip, accion, creado_en),
    INDEX idx_intentos_usuario (usuario_id, accion, creado_en)
);

-- Horarios por profesional (dia_semana ISO 1 = lunes ... 7 = domingo)
CREATE TABLE horarios_profesional (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barbero_id INT NOT NULL,
    dia_semana TINYINT NOT NULL,
    inicio TIME NOT NULL,
    fin TIME NOT NULL,
    INDEX idx_hp_barbero (barbero_id, dia_semana),
    CONSTRAINT fk_hp_barbero FOREIGN KEY (barbero_id) REFERENCES barberos(id) ON DELETE CASCADE
);

-- Francos / bloqueos por fechas
CREATE TABLE bloqueos_profesional (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barbero_id INT NOT NULL,
    fecha_desde DATE NOT NULL,
    fecha_hasta DATE NOT NULL,
    motivo VARCHAR(120) NULL,
    INDEX idx_bp_barbero (barbero_id, fecha_desde, fecha_hasta),
    CONSTRAINT fk_bp_barbero FOREIGN KEY (barbero_id) REFERENCES barberos(id) ON DELETE CASCADE
);

-- Solicitudes (servicios que se piden y se coordinan por WhatsApp)
CREATE TABLE solicitudes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    servicio_id INT NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    telefono VARCHAR(20) NOT NULL,
    mensaje TEXT NULL,
    preferencia VARCHAR(120) NULL,
    estado ENUM('nueva','contactada','agendada','descartada') NOT NULL DEFAULT 'nueva',
    ip VARCHAR(45) NOT NULL,
    turno_id INT NULL, -- turno creado desde esta solicitud
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sol_estado (estado, creado_en),
    INDEX idx_sol_ip (ip, creado_en),
    CONSTRAINT fk_sol_servicio FOREIGN KEY (servicio_id) REFERENCES servicios(id)
);

-- Instalación vacía: sin usuarios, sedes, barberos ni servicios. Ver README (primer uso).
