-- Recuperacion segura de la tabla usuarios para preu_asistencias_2026.
-- Este script esta limitado a la tabla `usuarios`.
-- No elimina ni modifica otras tablas del sistema.
--
-- IMPORTANTE antes de importar:
-- 1. Haz una copia de seguridad de la carpeta de datos de MySQL/XAMPP.
-- 2. Importa este archivo desde phpMyAdmin o desde el cliente mysql.
-- 3. Si DROP TABLE falla con Error 1932, no importes el CREATE por partes;
--    primero revisa la carpeta fisica de MySQL porque puede quedar un archivo
--    huerfano de InnoDB.

USE `preu_asistencias_2026`;

SET @OLD_FOREIGN_KEY_CHECKS = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `usuarios`;

CREATE TABLE `usuarios` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nombre_completo` VARCHAR(150) NOT NULL,
    `correo` VARCHAR(120) NOT NULL UNIQUE,
    `usuario` VARCHAR(60) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `rol` ENUM('admin', 'docente', 'estudiante') NOT NULL,
    `estado` ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    `reset_token` VARCHAR(100) NULL,
    `reset_expira` DATETIME NULL,
    `fecha_registro` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuarios base del respaldo original. Mantienen las referencias existentes:
-- docentes.usuario_id = 2 y estudiantes.usuario_id = 3.
INSERT INTO `usuarios`
    (`id`, `nombre_completo`, `correo`, `usuario`, `password`, `rol`, `estado`)
VALUES
    (1, 'DULDE', 'DULDE@GMAIL.COM', 'dulde', '$2y$10$hfA6B4pekeQUC/LHmMec1.mtqMACB6cVXS6f3gEWbtyzvxW1Dxl0q', 'admin', 'activo'),
    (2, 'Daniel Chen XP', 'danielchenxp@gmail.com', 'danielchenxp', '$2y$10$pzoUfT8axQCTDUD4DBDf0.LT5M8hAzzY8UXLtzw3psk/gzY9Ado9y', 'docente', 'activo'),
    (3, 'David', 'david@gmail.com', 'david', '$2y$10$P/yBnkp/7jt3m16zdKJS6elMWXAYxupjsv5gl35SFOhVEeorm0U/.', 'estudiante', 'activo'),
    (900001, 'Administrador Prueba', 'admin.prueba@local.test', 'admin_prueba', '$2y$10$bU0nBJrhAVs8SZAgD6lAnONPpzLRv3e1VmQ5beCyr4a85/5cRlIfG', 'admin', 'activo');

ALTER TABLE `usuarios` AUTO_INCREMENT = 900002;

SET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS;

SELECT
    `id`,
    `nombre_completo`,
    `correo`,
    `usuario`,
    `rol`,
    `estado`,
    `fecha_registro`
FROM `usuarios`
ORDER BY `id`;
