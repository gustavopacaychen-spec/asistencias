CREATE DATABASE IF NOT EXISTS preu_asistencias_2026
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE preu_asistencias_2026;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS asistencias;
DROP TABLE IF EXISTS boletines;
DROP TABLE IF EXISTS notas;
DROP TABLE IF EXISTS inscripciones;
DROP TABLE IF EXISTS cursos;
DROP TABLE IF EXISTS estudiantes;
DROP TABLE IF EXISTS docentes;
DROP TABLE IF EXISTS usuarios;
DROP TABLE IF EXISTS materias;
DROP TABLE IF EXISTS carreras;
DROP TABLE IF EXISTS grados;
DROP TABLE IF EXISTS secciones;
DROP TABLE IF EXISTS niveles_escolares;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_completo VARCHAR(150) NOT NULL,
    correo VARCHAR(120) NOT NULL UNIQUE,
    usuario VARCHAR(60) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'docente', 'estudiante') NOT NULL,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    reset_token VARCHAR(100) NULL,
    reset_expira DATETIME NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE niveles_escolares (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,
    orden INT NOT NULL DEFAULT 0,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE grados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nivel_id INT NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_grado_nivel (nivel_id, nombre),
    CONSTRAINT fk_grados_nivel
        FOREIGN KEY (nivel_id) REFERENCES niveles_escolares(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE carreras (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nivel_id INT NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_carrera_nivel (nivel_id, nombre),
    CONSTRAINT fk_carreras_nivel
        FOREIGN KEY (nivel_id) REFERENCES niveles_escolares(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE materias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nivel_id INT NOT NULL,
    carrera_id INT NULL,
    nombre VARCHAR(130) NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_materias_nivel (nivel_id),
    INDEX idx_materias_carrera (carrera_id),
    CONSTRAINT fk_materias_nivel
        FOREIGN KEY (nivel_id) REFERENCES niveles_escolares(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_materias_carrera
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE secciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(20) NOT NULL UNIQUE,
    orden INT NOT NULL DEFAULT 0,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE docentes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    nombres VARCHAR(80) NULL,
    apellidos VARCHAR(80) NULL,
    fotografia VARCHAR(255) NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    dpi VARCHAR(25) NULL,
    especialidad VARCHAR(120) NULL,
    telefono VARCHAR(25) NULL,
    direccion VARCHAR(255) NULL,
    correo VARCHAR(120) NOT NULL,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_docentes_estado (estado),
    INDEX idx_docentes_dpi (dpi),
    CONSTRAINT fk_docentes_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE estudiantes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    nivel_id INT NULL,
    grado_id INT NULL,
    carrera_id INT NULL,
    seccion_id INT NULL,
    nombres VARCHAR(80) NULL,
    apellidos VARCHAR(80) NULL,
    carne VARCHAR(30) NULL,
    fotografia VARCHAR(255) NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    dpi VARCHAR(25) NULL,
    fecha_nacimiento DATE NULL,
    genero ENUM('Masculino', 'Femenino', 'Otro') NOT NULL DEFAULT 'Otro',
    telefono VARCHAR(25) NULL,
    direccion VARCHAR(255) NULL,
    correo VARCHAR(120) NOT NULL,
    carrera VARCHAR(120) NULL,
    nivel_escolar VARCHAR(80) NOT NULL DEFAULT 'Basico',
    grado VARCHAR(80) NOT NULL DEFAULT 'Tercero basico',
    seccion VARCHAR(20) NOT NULL DEFAULT 'A',
    ciclo_escolar VARCHAR(9) NOT NULL DEFAULT '2026',
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_estudiantes_estado (estado),
    INDEX idx_estudiantes_carne (carne),
    INDEX idx_estudiantes_carrera (carrera),
    INDEX idx_estudiantes_ruta (nivel_escolar, grado, seccion, ciclo_escolar),
    INDEX idx_estudiantes_catalogo (nivel_id, grado_id, carrera_id, seccion_id),
    CONSTRAINT fk_estudiantes_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_estudiantes_nivel_catalogo
        FOREIGN KEY (nivel_id) REFERENCES niveles_escolares(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_estudiantes_grado_catalogo
        FOREIGN KEY (grado_id) REFERENCES grados(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_estudiantes_carrera_catalogo
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_estudiantes_seccion_catalogo
        FOREIGN KEY (seccion_id) REFERENCES secciones(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cursos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nivel_id INT NULL,
    grado_id INT NULL,
    carrera_id INT NULL,
    materia_id INT NULL,
    seccion_id INT NULL,
    nombre_curso VARCHAR(130) NOT NULL,
    descripcion TEXT NULL,
    docente_id INT NULL,
    horario VARCHAR(150) NULL,
    nivel_escolar VARCHAR(80) NOT NULL DEFAULT 'Basico',
    carrera VARCHAR(120) NOT NULL DEFAULT 'Basico comun',
    grado VARCHAR(80) NOT NULL DEFAULT 'Tercero basico',
    seccion VARCHAR(20) NOT NULL DEFAULT 'A',
    ciclo_escolar VARCHAR(9) NOT NULL DEFAULT '2026',
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cursos_estado (estado),
    INDEX idx_cursos_ruta (nivel_escolar, carrera, grado, seccion, ciclo_escolar),
    INDEX idx_cursos_catalogo (nivel_id, grado_id, carrera_id, seccion_id, materia_id),
    CONSTRAINT fk_cursos_docente
        FOREIGN KEY (docente_id) REFERENCES docentes(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_cursos_nivel_catalogo
        FOREIGN KEY (nivel_id) REFERENCES niveles_escolares(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_cursos_grado_catalogo
        FOREIGN KEY (grado_id) REFERENCES grados(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_cursos_carrera_catalogo
        FOREIGN KEY (carrera_id) REFERENCES carreras(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_cursos_materia_catalogo
        FOREIGN KEY (materia_id) REFERENCES materias(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_cursos_seccion_catalogo
        FOREIGN KEY (seccion_id) REFERENCES secciones(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inscripciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    estudiante_id INT NOT NULL,
    curso_id INT NOT NULL,
    estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
    fecha_inscripcion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inscripcion (estudiante_id, curso_id),
    CONSTRAINT fk_inscripciones_estudiante
        FOREIGN KEY (estudiante_id) REFERENCES estudiantes(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_inscripciones_curso
        FOREIGN KEY (curso_id) REFERENCES cursos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE asistencias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    estudiante_id INT NOT NULL,
    curso_id INT NOT NULL,
    fecha DATE NOT NULL,
    estado_asistencia ENUM('Presente', 'Ausente', 'Tarde', 'Justificado') NOT NULL DEFAULT 'Presente',
    observaciones VARCHAR(255) NULL,
    registrado_por INT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_asistencia (estudiante_id, curso_id, fecha),
    INDEX idx_asistencias_fecha (fecha),
    INDEX idx_asistencias_estado (estado_asistencia),
    CONSTRAINT fk_asistencias_estudiante
        FOREIGN KEY (estudiante_id) REFERENCES estudiantes(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_asistencias_curso
        FOREIGN KEY (curso_id) REFERENCES cursos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_asistencias_docente
        FOREIGN KEY (registrado_por) REFERENCES docentes(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    estudiante_id INT NOT NULL,
    curso_id INT NOT NULL,
    unidad VARCHAR(40) NOT NULL,
    nota DECIMAL(5,2) NOT NULL,
    fecha DATE NOT NULL,
    observaciones VARCHAR(255) NULL,
    registrado_por INT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nota_estudiante_curso_unidad (estudiante_id, curso_id, unidad),
    INDEX idx_notas_curso (curso_id),
    INDEX idx_notas_unidad (unidad),
    CONSTRAINT fk_notas_estudiante
        FOREIGN KEY (estudiante_id) REFERENCES estudiantes(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_notas_curso
        FOREIGN KEY (curso_id) REFERENCES cursos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_notas_docente
        FOREIGN KEY (registrado_por) REFERENCES docentes(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE boletines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    estudiante_id INT NOT NULL,
    curso_id INT NOT NULL,
    promedio_general DECIMAL(5,2) NULL,
    asistencia_porcentaje DECIMAL(5,2) NULL,
    cursos_aprobados INT NOT NULL DEFAULT 0,
    cursos_reprobados INT NOT NULL DEFAULT 0,
    observaciones VARCHAR(500) NULL,
    generado_por INT NULL,
    fecha_generacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_boletin_estudiante_curso (estudiante_id, curso_id),
    INDEX idx_boletines_curso (curso_id),
    CONSTRAINT fk_boletines_estudiante
        FOREIGN KEY (estudiante_id) REFERENCES estudiantes(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_boletines_curso
        FOREIGN KEY (curso_id) REFERENCES cursos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_boletines_usuario
        FOREIGN KEY (generado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO niveles_escolares (id, nombre, orden, estado) VALUES
(1, 'Basico', 1, 'activo'),
(2, 'Diversificado', 2, 'activo');

INSERT INTO grados (id, nivel_id, nombre, orden, estado) VALUES
(1, 1, 'Primero basico', 1, 'activo'),
(2, 1, 'Segundo basico', 2, 'activo'),
(3, 1, 'Tercero basico', 3, 'activo'),
(4, 2, 'Cuarto', 1, 'activo'),
(5, 2, 'Quinto', 2, 'activo'),
(6, 2, 'Sexto', 3, 'activo');

INSERT INTO carreras (id, nivel_id, nombre, orden, estado) VALUES
(1, 2, 'Bachillerato en Computacion', 1, 'activo'),
(2, 2, 'Perito Contador', 2, 'activo'),
(3, 2, 'Ciencias y Letras', 3, 'activo');

INSERT INTO materias (id, nivel_id, carrera_id, nombre, orden, estado) VALUES
(1, 1, NULL, 'Matematica', 1, 'activo'),
(2, 1, NULL, 'Comunicacion y Lenguaje', 2, 'activo'),
(3, 1, NULL, 'Ciencias Naturales', 3, 'activo'),
(4, 1, NULL, 'Estudios Sociales', 4, 'activo'),
(5, 1, NULL, 'Ingles', 5, 'activo'),
(6, 2, 1, 'Programacion', 1, 'activo'),
(7, 2, 1, 'Redes', 2, 'activo'),
(8, 2, 1, 'Computacion', 3, 'activo'),
(9, 2, 1, 'Matematica', 4, 'activo'),
(10, 2, 1, 'Ingles', 5, 'activo'),
(11, 2, 2, 'Contabilidad', 1, 'activo'),
(12, 2, 2, 'Administracion', 2, 'activo'),
(13, 2, 2, 'Economia', 3, 'activo'),
(14, 2, 2, 'Matematica Financiera', 4, 'activo'),
(15, 2, 3, 'Fisica', 1, 'activo'),
(16, 2, 3, 'Quimica', 2, 'activo'),
(17, 2, 3, 'Biologia', 3, 'activo'),
(18, 2, 3, 'Matematica', 4, 'activo');

INSERT INTO secciones (id, nombre, orden, estado) VALUES
(1, 'A', 1, 'activo'),
(2, 'B', 2, 'activo'),
(3, 'C', 3, 'activo'),
(4, 'D', 4, 'activo');

INSERT INTO usuarios (id, nombre_completo, correo, usuario, password, rol, estado) VALUES
(1, 'DULDE', 'DULDE@GMAIL.COM', 'dulde', '$2y$10$hfA6B4pekeQUC/LHmMec1.mtqMACB6cVXS6f3gEWbtyzvxW1Dxl0q', 'admin', 'activo'),
(2, 'Daniel Chen XP', 'danielchenxp@gmail.com', 'danielchenxp', '$2y$10$pzoUfT8axQCTDUD4DBDf0.LT5M8hAzzY8UXLtzw3psk/gzY9Ado9y', 'docente', 'activo'),
(3, 'David', 'david@gmail.com', 'david', '$2y$10$P/yBnkp/7jt3m16zdKJS6elMWXAYxupjsv5gl35SFOhVEeorm0U/.', 'estudiante', 'activo');

INSERT INTO docentes (id, usuario_id, nombres, apellidos, fotografia, nombre_completo, dpi, especialidad, telefono, direccion, correo, estado) VALUES
(1, 2, 'Daniel', 'Chen XP', NULL, 'Daniel Chen XP', '3001123450202', 'Matematica y fisica', '5550-1001', 'Guatemala', 'danielchenxp@gmail.com', 'activo');

INSERT INTO estudiantes (id, usuario_id, nivel_id, grado_id, carrera_id, seccion_id, nombres, apellidos, carne, fotografia, nombre_completo, dpi, fecha_nacimiento, genero, telefono, direccion, correo, carrera, nivel_escolar, grado, seccion, ciclo_escolar, estado) VALUES
(1, 3, 1, 3, NULL, 1, 'David', '', 'PREU-001', NULL, 'David', '3001123450101', '2006-04-12', 'Masculino', '5551-2001', 'Guatemala', 'david@gmail.com', 'Basico comun', 'Basico', 'Tercero basico', 'A', '2026', 'activo');

INSERT INTO cursos (id, nivel_id, grado_id, carrera_id, materia_id, seccion_id, nombre_curso, descripcion, docente_id, horario, nivel_escolar, carrera, grado, seccion, ciclo_escolar, estado) VALUES
(1, 1, 3, NULL, 1, 1, 'Matematica', 'Aritmetica, algebra y razonamiento numerico para Basico.', 1, 'Lunes y miercoles 08:00 - 10:00', 'Basico', 'Basico comun', 'Tercero basico', 'A', '2026', 'activo'),
(2, 1, 3, NULL, 2, 1, 'Comunicacion y Lenguaje', 'Lectura critica, redaccion y comprension verbal.', 1, 'Martes y jueves 10:00 - 12:00', 'Basico', 'Basico comun', 'Tercero basico', 'A', '2026', 'activo'),
(3, 1, 3, NULL, 3, 1, 'Ciencias Naturales', 'Biologia, ambiente, salud y fundamentos de ciencia.', 1, 'Viernes 08:00 - 09:30', 'Basico', 'Basico comun', 'Tercero basico', 'A', '2026', 'activo'),
(4, 1, 3, NULL, 4, 1, 'Estudios Sociales', 'Historia, ciudadania y realidad social de Guatemala.', 1, 'Viernes 09:45 - 11:15', 'Basico', 'Basico comun', 'Tercero basico', 'A', '2026', 'activo'),
(5, 1, 3, NULL, 5, 1, 'Ingles', 'Comunicacion basica en idioma ingles.', 1, 'Sabado 09:00 - 11:00', 'Basico', 'Basico comun', 'Tercero basico', 'A', '2026', 'activo');

INSERT INTO inscripciones (estudiante_id, curso_id, estado) VALUES
(1, 1, 'activo'),
(1, 2, 'activo'),
(1, 3, 'activo'),
(1, 4, 'activo'),
(1, 5, 'activo');

INSERT INTO asistencias (estudiante_id, curso_id, fecha, estado_asistencia, observaciones, registrado_por) VALUES
(1, 1, CURDATE(), 'Presente', 'Participacion activa', 1),
(1, 2, CURDATE(), 'Presente', '', 1),
(1, 3, CURDATE(), 'Justificado', 'Cita medica', 1),
(1, 4, CURDATE(), 'Presente', '', 1),
(1, 5, CURDATE(), 'Tarde', 'Ingreso despues de la primera actividad', 1);

INSERT INTO notas (estudiante_id, curso_id, unidad, nota, fecha, observaciones, registrado_por) VALUES
(1, 1, 'Unidad 1', 88.50, CURDATE(), 'Buen desempeno', 1),
(1, 1, 'Unidad 2', 91.00, CURDATE(), 'Participacion constante', 1),
(1, 2, 'Unidad 1', 84.00, CURDATE(), 'Lectura completada', 1);
