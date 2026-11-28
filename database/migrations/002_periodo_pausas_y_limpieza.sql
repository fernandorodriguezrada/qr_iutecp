-- ==============================================================================
-- Migration: 002_periodo_pausas_y_limpieza.sql
-- Description: Agrega tabla periodo_pausas para pausar/reanudar cuatrimestres,
--              unifica fecha de inicio de periodo y elimina tablas obsoletas
--              de control de estudio (calificaciones y prerrequisitos).
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `sesiones_php` (
    `id` VARCHAR(128) NOT NULL PRIMARY KEY,
    `data` MEDIUMTEXT NOT NULL,
    `updated_at` INT(11) NOT NULL,
    KEY `idx_updated_at` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `periodo_pausas` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `periodo_codigo` VARCHAR(10) NOT NULL,
    `fecha_inicio` DATE NOT NULL,
    `fecha_fin` DATE DEFAULT NULL,
    `motivo` VARCHAR(255) DEFAULT NULL,
    `creado_por` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_pausa_periodo` (`periodo_codigo`),
    KEY `idx_pausa_creado_por` (`creado_por`),
    CONSTRAINT `periodo_pausas_ibfk_1` FOREIGN KEY (`periodo_codigo`) REFERENCES `periodos` (`codigo`) ON DELETE CASCADE,
    CONSTRAINT `periodo_pausas_ibfk_2` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

ALTER TABLE `periodos` DROP COLUMN IF EXISTS `fecha_inicio_nuevos`;
ALTER TABLE `usuarios` DROP COLUMN IF EXISTS `es_nuevo_ingreso`;

DROP TABLE IF EXISTS `calificaciones`;
DROP TABLE IF EXISTS `prerrequisitos`;
