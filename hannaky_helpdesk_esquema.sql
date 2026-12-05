
-- Hannaky HelpDesk
-- Esquema inicial para MariaDB
-- Base de datos: hannaky_helpdesk
-- Ejecutar conectado con el usuario helpdesk_app.

USE hannaky_helpdesk;

-- =========================================
-- TABLA: ROLES
-- =========================================

CREATE TABLE IF NOT EXISTS roles (
    id_rol INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE,
    descripcion VARCHAR(150) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: USUARIOS
-- =========================================

CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_rol INT UNSIGNED NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_roles
        FOREIGN KEY (id_rol) REFERENCES roles(id_rol)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_usuarios_rol (id_rol),
    INDEX idx_usuarios_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: CATEGORIAS
-- =========================================

CREATE TABLE IF NOT EXISTS categorias (
    id_categoria INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,
    descripcion VARCHAR(200) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: PRIORIDADES
-- =========================================

CREATE TABLE IF NOT EXISTS prioridades (
    id_prioridad INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE,
    nivel TINYINT UNSIGNED NOT NULL UNIQUE,
    descripcion VARCHAR(150) NULL,
    CONSTRAINT chk_prioridades_nivel CHECK (nivel BETWEEN 1 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: ESTADOS
-- =========================================

CREATE TABLE IF NOT EXISTS estados (
    id_estado INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE,
    descripcion VARCHAR(150) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: TICKETS
-- =========================================

CREATE TABLE IF NOT EXISTS tickets (
    id_ticket INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) NOT NULL UNIQUE,
    titulo VARCHAR(150) NOT NULL,
    descripcion TEXT NOT NULL,
    id_usuario INT UNSIGNED NOT NULL,
    id_tecnico INT UNSIGNED NULL,
    id_categoria INT UNSIGNED NOT NULL,
    id_prioridad INT UNSIGNED NOT NULL,
    id_estado INT UNSIGNED NOT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tickets_creador
        FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tickets_tecnico
        FOREIGN KEY (id_tecnico) REFERENCES usuarios(id_usuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tickets_categoria
        FOREIGN KEY (id_categoria) REFERENCES categorias(id_categoria)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tickets_prioridad
        FOREIGN KEY (id_prioridad) REFERENCES prioridades(id_prioridad)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tickets_estado
        FOREIGN KEY (id_estado) REFERENCES estados(id_estado)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_tickets_creador (id_usuario),
    INDEX idx_tickets_tecnico (id_tecnico),
    INDEX idx_tickets_estado (id_estado),
    INDEX idx_tickets_categoria (id_categoria),
    INDEX idx_tickets_prioridad (id_prioridad),
    INDEX idx_tickets_fecha (fecha_creacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: COMENTARIOS
-- =========================================

CREATE TABLE IF NOT EXISTS comentarios (
    id_comentario INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_ticket INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NOT NULL,
    contenido TEXT NOT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comentarios_ticket
        FOREIGN KEY (id_ticket) REFERENCES tickets(id_ticket)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_comentarios_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_comentarios_ticket_fecha (id_ticket, fecha_creacion),
    INDEX idx_comentarios_usuario (id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: ADJUNTOS
-- =========================================

CREATE TABLE IF NOT EXISTS adjuntos (
    id_adjunto INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_ticket INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NOT NULL,
    nombre_archivo VARCHAR(255) NOT NULL,
    ruta_archivo VARCHAR(500) NOT NULL,
    tipo_mime VARCHAR(100) NOT NULL,
    tamano_bytes BIGINT UNSIGNED NOT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_adjuntos_ticket
        FOREIGN KEY (id_ticket) REFERENCES tickets(id_ticket)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_adjuntos_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_adjuntos_ticket (id_ticket),
    INDEX idx_adjuntos_usuario (id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: HISTORIAL DE ESTADOS
-- =========================================

CREATE TABLE IF NOT EXISTS historial_estados (
    id_historial INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_ticket INT UNSIGNED NOT NULL,
    id_estado_anterior INT UNSIGNED NULL,
    id_estado_nuevo INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NOT NULL,
    comentario VARCHAR(500) NULL,
    fecha_cambio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_historial_ticket
        FOREIGN KEY (id_ticket) REFERENCES tickets(id_ticket)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_historial_estado_anterior
        FOREIGN KEY (id_estado_anterior) REFERENCES estados(id_estado)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_historial_estado_nuevo
        FOREIGN KEY (id_estado_nuevo) REFERENCES estados(id_estado)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_historial_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_historial_ticket_fecha (id_ticket, fecha_cambio),
    INDEX idx_historial_usuario (id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- TABLA: CONFIGURACION DEL SISTEMA
-- =========================================

CREATE TABLE IF NOT EXISTS configuracion_sistema (
    id_configuracion TINYINT UNSIGNED PRIMARY KEY,
    nombre_sistema VARCHAR(100) NOT NULL,
    correo_soporte VARCHAR(150) NULL,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================
-- DATOS INICIALES DE CATALOGOS
-- =========================================

INSERT IGNORE INTO roles (nombre, descripcion) VALUES
('Administrador', 'Administra la plataforma, usuarios y asignaciones'),
('Tecnico', 'Atiende y actualiza los tickets asignados'),
('Empleado', 'Registra solicitudes y consulta sus tickets');

INSERT IGNORE INTO categorias (nombre, descripcion) VALUES
('Redes', 'Conectividad y comunicaciones'),
('Software', 'Aplicaciones y sistemas'),
('Servidores', 'Servidores y servicios de infraestructura'),
('Hardware', 'Equipos y componentes físicos');

INSERT IGNORE INTO prioridades (nombre, nivel, descripcion) VALUES
('Baja', 1, 'Solicitud sin urgencia'),
('Media', 2, 'Solicitud de atención normal'),
('Alta', 3, 'Afectación importante del trabajo'),
('Critica', 4, 'Afectación crítica que requiere atención prioritaria');

INSERT IGNORE INTO estados (nombre, descripcion) VALUES
('Abierto', 'Ticket registrado y pendiente de atención'),
('Pendiente', 'En espera de información o de una acción externa'),
('En proceso', 'Un técnico está trabajando en la solicitud'),
('Resuelto', 'Se registró una solución'),
('Cerrado', 'La atención fue finalizada');

-- =========================================
-- CONFIGURACION INICIAL
-- =========================================

INSERT IGNORE INTO configuracion_sistema
    (id_configuracion, nombre_sistema, correo_soporte)
VALUES
    (1, 'Hannaky HelpDesk', NULL);

-- =========================================
-- USUARIO ADMINISTRADOR
-- =========================================

-- No se crea ningún usuario administrador aquí.
-- Los usuarios se registrarán posteriormente desde el flujo seguro
-- de la aplicación, generando password_hash con password_hash() de PHP.
