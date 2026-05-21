-- ============================================================================
-- LIMPIAR DATOS DE PRUEBA - CATÁLOGO ACADÉMICO Y REGISTROS
-- ============================================================================
-- Este script elimina todos los datos de prueba pero MANTIENE la estructura
-- de tablas, relaciones y el diseño de la base de datos.
-- 
-- Vacía:
-- - Datos de usuarios (excepto estructura)
-- - Niveles, grados, carreras, secciones, cursos base
-- - Estudiantes, docentes
-- - Cursos, inscripciones
-- - Asistencias, notas, boletines
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- Limpiar tablas de registros (dependientes)
DELETE FROM asistencias;
DELETE FROM boletines;
DELETE FROM notas;
DELETE FROM inscripciones;
DELETE FROM cursos;

-- Limpiar tablas de usuarios
DELETE FROM estudiantes;
DELETE FROM docentes;
DELETE FROM usuarios;

-- Limpiar tablas del catálogo académico
DELETE FROM materias;
DELETE FROM carreras;
DELETE FROM grados;
DELETE FROM secciones;
DELETE FROM niveles_escolares;

-- Reiniciar AUTO_INCREMENT desde 1
ALTER TABLE usuarios AUTO_INCREMENT = 1;
ALTER TABLE niveles_escolares AUTO_INCREMENT = 1;
ALTER TABLE grados AUTO_INCREMENT = 1;
ALTER TABLE carreras AUTO_INCREMENT = 1;
ALTER TABLE materias AUTO_INCREMENT = 1;
ALTER TABLE secciones AUTO_INCREMENT = 1;
ALTER TABLE docentes AUTO_INCREMENT = 1;
ALTER TABLE estudiantes AUTO_INCREMENT = 1;
ALTER TABLE cursos AUTO_INCREMENT = 1;
ALTER TABLE inscripciones AUTO_INCREMENT = 1;
ALTER TABLE asistencias AUTO_INCREMENT = 1;
ALTER TABLE notas AUTO_INCREMENT = 1;
ALTER TABLE boletines AUTO_INCREMENT = 1;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- Confirmación: todas las tablas están vacías y AUTO_INCREMENT reseteado
-- ============================================================================
SELECT 'LIMPIEZA COMPLETADA - Base de datos lista para nuevos datos' AS estado;
