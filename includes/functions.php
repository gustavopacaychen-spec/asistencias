<?php
require_once __DIR__ . '/../config/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    $location = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $location);
    exit;
}

function current_user(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['usuario']);
}

function redirect_by_role(?string $rol): void
{
    $routes = [
        'admin' => 'admin/dashboard.php',
        'docente' => 'docentes/dashboard.php',
        'estudiante' => 'estudiantes/dashboard.php',
    ];

    redirect($routes[$rol] ?? 'auth/login.php');
}

function require_login(array $roles = []): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Inicia sesion para continuar.');
        redirect('auth/login.php');
    }

    $userRole = $_SESSION['usuario']['rol'] ?? '';

    if ($roles && !in_array($userRole, $roles, true)) {
        set_flash('warning', 'No tienes permisos para acceder a esa pagina.');
        redirect_by_role($userRole);
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function flash_alert_html(): string
{
    $flash = get_flash();

    if (!$flash) {
        return '';
    }

    $typeMap = [
        'success' => 'success',
        'danger' => 'danger',
        'warning' => 'warning',
        'info' => 'info',
    ];
    $type = $typeMap[$flash['type']] ?? 'info';

    return '<div class="alert alert-' . $type . ' alert-dismissible fade show shadow-sm" role="alert">'
        . h($flash['message'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>'
        . '</div>';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function validate_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        set_flash('danger', 'La solicitud no es valida. Intentalo nuevamente.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
}

function db_all(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function db_one(mysqli $conn, string $sql, string $types = '', array $params = []): ?array
{
    $rows = db_all($conn, $sql, $types, $params);
    return $rows[0] ?? null;
}

function db_exec(mysqli $conn, string $sql, string $types = '', array $params = []): mysqli_stmt
{
    $stmt = $conn->prepare($sql);

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    return $stmt;
}

function count_table(mysqli $conn, string $table, string $where = '1=1'): int
{
    $allowed = ['usuarios', 'estudiantes', 'docentes', 'cursos', 'asistencias', 'inscripciones', 'notas', 'boletines'];

    if (!in_array($table, $allowed, true)) {
        return 0;
    }

    $row = db_one($conn, "SELECT COUNT(*) AS total FROM {$table} WHERE {$where}");
    return (int) ($row['total'] ?? 0);
}

function db_column_exists(mysqli $conn, string $table, string $column): bool
{
    $row = db_one(
        $conn,
        'SELECT COUNT(*) AS total
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        'ss',
        [$table, $column]
    );

    return (int) ($row['total'] ?? 0) > 0;
}

function ensure_db_column(mysqli $conn, string $table, string $column, string $definition): void
{
    if (!db_column_exists($conn, $table, $column)) {
        $conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function db_index_exists(mysqli $conn, string $table, string $index): bool
{
    $row = db_one(
        $conn,
        'SELECT COUNT(*) AS total
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
        'ss',
        [$table, $index]
    );

    return (int) ($row['total'] ?? 0) > 0;
}

function ensure_db_index(mysqli $conn, string $table, string $index, string $definition): void
{
    if (!db_index_exists($conn, $table, $index)) {
        $conn->query("ALTER TABLE `{$table}` ADD INDEX `{$index}` {$definition}");
    }
}

function db_constraint_exists(mysqli $conn, string $table, string $constraint): bool
{
    $row = db_one(
        $conn,
        'SELECT COUNT(*) AS total
         FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
        'ss',
        [$table, $constraint]
    );

    return (int) ($row['total'] ?? 0) > 0;
}

function ensure_db_foreign_key(mysqli $conn, string $table, string $constraint, string $definition): void
{
    if (db_constraint_exists($conn, $table, $constraint)) {
        return;
    }

    try {
        $conn->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}` {$definition}");
    } catch (Throwable $e) {
        // Existing installations may contain old data or constraints with different names.
        // The catalog fields and validations still keep new records consistent.
    }
}

function academic_catalog(): array
{
    static $catalog = null;

    if ($catalog !== null) {
        return $catalog;
    }

    $catalog = [
        'sections' => ['A', 'B', 'C', 'D'],
        'levels' => [
            'Basico' => [
                'label' => 'Basico',
                'default_career' => 'Basico comun',
                'grades' => [
                    'Primero basico',
                    'Segundo basico',
                    'Tercero basico',
                ],
                'courses' => [
                    'Matematica',
                    'Comunicacion y Lenguaje',
                    'Ciencias Naturales',
                    'Estudios Sociales',
                    'Ingles',
                ],
            ],
            'Diversificado' => [
                'label' => 'Diversificado',
                'grades' => [
                    'Cuarto',
                    'Quinto',
                    'Sexto',
                ],
                'careers' => [
                    'Bachillerato en Computacion' => [
                        'Programacion',
                        'Redes',
                        'Computacion',
                        'Matematica',
                        'Ingles',
                    ],
                    'Perito Contador' => [
                        'Contabilidad',
                        'Administracion',
                        'Economia',
                        'Matematica Financiera',
                    ],
                    'Ciencias y Letras' => [
                        'Fisica',
                        'Quimica',
                        'Biologia',
                        'Matematica',
                    ],
                ],
            ],
        ],
    ];

    return $catalog;
}

function academic_catalog_from_db(?mysqli $conn = null): array
{
    if (!$conn instanceof mysqli) {
        return academic_catalog();
    }

    try {
        $levels = db_all($conn, 'SELECT id, nombre FROM niveles_escolares WHERE estado = "activo" ORDER BY orden, nombre');
    } catch (Throwable $e) {
        return academic_catalog();
    }

    if (!$levels) {
        return academic_catalog();
    }

    $catalog = [
        'sections' => [],
        'levels' => [],
    ];

    try {
        $sections = db_all($conn, 'SELECT nombre FROM secciones WHERE estado = "activo" ORDER BY orden, nombre');
        foreach ($sections as $section) {
            $catalog['sections'][] = $section['nombre'];
        }
    } catch (Throwable $e) {
        $catalog['sections'] = academic_catalog()['sections'];
    }

    if (!$catalog['sections']) {
        $catalog['sections'] = academic_catalog()['sections'];
    }

    foreach ($levels as $level) {
        $levelId = (int) $level['id'];
        $levelName = $level['nombre'];
        $catalog['levels'][$levelName] = [
            'label' => $levelName,
            'grades' => [],
        ];

        $grades = db_all(
            $conn,
            'SELECT nombre FROM grados WHERE nivel_id = ? AND estado = "activo" ORDER BY orden, nombre',
            'i',
            [$levelId]
        );
        foreach ($grades as $grade) {
            $catalog['levels'][$levelName]['grades'][] = $grade['nombre'];
        }

        $careers = db_all(
            $conn,
            'SELECT id, nombre FROM carreras WHERE nivel_id = ? AND estado = "activo" ORDER BY orden, nombre',
            'i',
            [$levelId]
        );

        if ($careers) {
            $catalog['levels'][$levelName]['careers'] = [];
            foreach ($careers as $career) {
                $subjects = db_all(
                    $conn,
                    'SELECT nombre FROM materias WHERE nivel_id = ? AND carrera_id = ? AND estado = "activo" ORDER BY orden, nombre',
                    'ii',
                    [$levelId, (int) $career['id']]
                );
                $catalog['levels'][$levelName]['careers'][$career['nombre']] = array_column($subjects, 'nombre');
            }
        } else {
            $catalog['levels'][$levelName]['default_career'] = $levelName === 'Basico' ? 'Basico comun' : '';
            $subjects = db_all(
                $conn,
                'SELECT nombre FROM materias WHERE nivel_id = ? AND carrera_id IS NULL AND estado = "activo" ORDER BY orden, nombre',
                'i',
                [$levelId]
            );
            $catalog['levels'][$levelName]['courses'] = array_column($subjects, 'nombre');
        }
    }

    return $catalog;
}

function academic_catalog_json(?mysqli $conn = null): string
{
    return json_encode(
        academic_catalog_from_db($conn),
        JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?: '{}';
}

function normalize_academic_route(string $nivelEscolar, ?string $carrera = null, ?string $grado = null, ?string $curso = null, ?array $catalog = null): array
{
    $catalog = $catalog ?? academic_catalog();
    $levels = $catalog['levels'];
    $nivelEscolar = trim($nivelEscolar);
    $carrera = trim((string) $carrera);
    $grado = trim((string) $grado);
    $curso = $curso === null ? null : trim($curso);

    if (!isset($levels[$nivelEscolar])) {
        throw new RuntimeException('Selecciona un nivel escolar valido.');
    }

    $level = $levels[$nivelEscolar];
    $route = [
        'nivel_escolar' => $nivelEscolar,
        'carrera' => '',
        'grado' => '',
        'nombre_curso' => $curso,
    ];

    $validGrades = $level['grades'] ?? [];
    if (!$validGrades) {
        throw new RuntimeException('Configura al menos un grado para el nivel seleccionado.');
    }

    $grado = $grado !== '' ? $grado : $validGrades[0];
    if (!in_array($grado, $validGrades, true)) {
        throw new RuntimeException('Selecciona un grado valido para el nivel seleccionado.');
    }
    $route['grado'] = $grado;

    $careers = $level['careers'] ?? [];
    if ($careers) {
        if ($carrera === '' || !isset($careers[$carrera])) {
            throw new RuntimeException('Selecciona una carrera valida para el nivel seleccionado.');
        }

        $route['carrera'] = $carrera;

        if ($curso !== null && !in_array($curso, $careers[$carrera], true)) {
            throw new RuntimeException('El curso seleccionado no corresponde a la carrera seleccionada.');
        }

        return $route;
    }

    $route['carrera'] = $level['default_career'] ?? '';

    if ($curso !== null && !in_array($curso, $level['courses'] ?? [], true)) {
        throw new RuntimeException('El curso seleccionado no corresponde al nivel seleccionado.');
    }

    return $route;
}

function academic_route_ids(mysqli $conn, array $route): array
{
    $ids = [
        'nivel_id' => null,
        'grado_id' => null,
        'carrera_id' => null,
        'materia_id' => null,
    ];

    $level = db_one($conn, 'SELECT id FROM niveles_escolares WHERE nombre = ?', 's', [$route['nivel_escolar']]);
    if (!$level) {
        throw new RuntimeException('El nivel escolar no existe en el catalogo.');
    }
    $ids['nivel_id'] = (int) $level['id'];

    $grade = db_one(
        $conn,
        'SELECT id FROM grados WHERE nivel_id = ? AND nombre = ?',
        'is',
        [$ids['nivel_id'], $route['grado']]
    );
    if (!$grade) {
        throw new RuntimeException('El grado no existe en el catalogo.');
    }
    $ids['grado_id'] = (int) $grade['id'];

    if (($route['nivel_escolar'] ?? '') !== 'Basico') {
        $career = db_one(
            $conn,
            'SELECT id FROM carreras WHERE nivel_id = ? AND nombre = ?',
            'is',
            [$ids['nivel_id'], $route['carrera']]
        );
        if (!$career) {
            throw new RuntimeException('La carrera no existe en el catalogo.');
        }
        $ids['carrera_id'] = (int) $career['id'];
    }

    if (!empty($route['nombre_curso'])) {
        if ($ids['carrera_id'] === null) {
            $subject = db_one(
                $conn,
                'SELECT id FROM materias WHERE nivel_id = ? AND carrera_id IS NULL AND nombre = ?',
                'is',
                [$ids['nivel_id'], $route['nombre_curso']]
            );
        } else {
            $subject = db_one(
                $conn,
                'SELECT id FROM materias WHERE nivel_id = ? AND carrera_id = ? AND nombre = ?',
                'iis',
                [$ids['nivel_id'], $ids['carrera_id'], $route['nombre_curso']]
            );
        }

        if (!$subject) {
            throw new RuntimeException('El curso no existe en el catalogo academico.');
        }
        $ids['materia_id'] = (int) $subject['id'];
    }

    return $ids;
}

function academic_section_id(mysqli $conn, string $seccion): int
{
    $section = db_one($conn, 'SELECT id FROM secciones WHERE nombre = ? AND estado = "activo"', 's', [$seccion]);

    if (!$section) {
        throw new RuntimeException('La seccion no existe en el catalogo.');
    }

    return (int) $section['id'];
}

function migrate_academic_catalog_aliases(mysqli $conn): void
{
    try {
        $diversificado = db_one($conn, 'SELECT id FROM niveles_escolares WHERE nombre = "Diversificado"');
        if (!$diversificado) {
            return;
        }

        $levelId = (int) $diversificado['id'];
        $oldCareer = db_one($conn, 'SELECT id FROM carreras WHERE nivel_id = ? AND nombre = "Bachillerato en Ciencias y Letras"', 'i', [$levelId]);
        $newCareer = db_one($conn, 'SELECT id FROM carreras WHERE nivel_id = ? AND nombre = "Ciencias y Letras"', 'i', [$levelId]);

        if ($oldCareer && !$newCareer) {
            db_exec($conn, 'UPDATE carreras SET nombre = "Ciencias y Letras" WHERE id = ?', 'i', [(int) $oldCareer['id']]);
        } elseif ($oldCareer && $newCareer) {
            db_exec($conn, 'UPDATE materias SET carrera_id = ? WHERE carrera_id = ?', 'ii', [(int) $newCareer['id'], (int) $oldCareer['id']]);
            if (db_column_exists($conn, 'estudiantes', 'carrera_id')) {
                db_exec(
                    $conn,
                    'UPDATE estudiantes SET carrera_id = ?, carrera = "Ciencias y Letras" WHERE carrera_id = ? OR carrera = "Bachillerato en Ciencias y Letras"',
                    'ii',
                    [(int) $newCareer['id'], (int) $oldCareer['id']]
                );
            }
            if (db_column_exists($conn, 'cursos', 'carrera_id')) {
                db_exec(
                    $conn,
                    'UPDATE cursos SET carrera_id = ?, carrera = "Ciencias y Letras" WHERE carrera_id = ? OR carrera = "Bachillerato en Ciencias y Letras"',
                    'ii',
                    [(int) $newCareer['id'], (int) $oldCareer['id']]
                );
            }
            db_exec($conn, 'UPDATE carreras SET estado = "inactivo" WHERE id = ?', 'i', [(int) $oldCareer['id']]);
        }

        $conn->query("UPDATE estudiantes SET carrera = 'Ciencias y Letras' WHERE carrera = 'Bachillerato en Ciencias y Letras'");
        $conn->query("UPDATE cursos SET carrera = 'Ciencias y Letras' WHERE carrera = 'Bachillerato en Ciencias y Letras'");
    } catch (Throwable $e) {
        // Older databases can have partial catalog data; the rest of the schema repair still runs.
    }
}

function seed_academic_catalog(mysqli $conn): void
{
    $catalog = academic_catalog();
    $levelIds = [];
    $careerIds = [];

    $order = 1;
    foreach ($catalog['levels'] as $levelName => $level) {
        db_exec(
            $conn,
            'INSERT INTO niveles_escolares (nombre, orden, estado)
             VALUES (?, ?, "activo")
             ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
            'si',
            [$levelName, $order]
        );
        $levelIds[$levelName] = (int) db_one($conn, 'SELECT id FROM niveles_escolares WHERE nombre = ?', 's', [$levelName])['id'];

        if (!empty($level['grades'])) {
            foreach ($level['grades'] as $gradeOrder => $gradeName) {
                db_exec(
                    $conn,
                    'INSERT INTO grados (nivel_id, nombre, orden, estado)
                     VALUES (?, ?, ?, "activo")
                     ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
                    'isi',
                    [$levelIds[$levelName], $gradeName, $gradeOrder + 1]
                );
            }
        }

        if (!empty($level['careers'])) {
            foreach (array_keys($level['careers']) as $careerOrder => $careerName) {
                db_exec(
                    $conn,
                    'INSERT INTO carreras (nivel_id, nombre, orden, estado)
                     VALUES (?, ?, ?, "activo")
                     ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
                    'isi',
                    [$levelIds[$levelName], $careerName, $careerOrder + 1]
                );
                $careerIds[$careerName] = (int) db_one(
                    $conn,
                    'SELECT id FROM carreras WHERE nivel_id = ? AND nombre = ?',
                    'is',
                    [$levelIds[$levelName], $careerName]
                )['id'];
            }
        }

        if (!empty($level['courses'])) {
            foreach ($level['courses'] as $subjectOrder => $subjectName) {
                $subject = db_one(
                    $conn,
                    'SELECT id FROM materias WHERE nivel_id = ? AND carrera_id IS NULL AND nombre = ?',
                    'is',
                    [$levelIds[$levelName], $subjectName]
                );

                if ($subject) {
                    db_exec(
                        $conn,
                        'UPDATE materias SET orden = ?, estado = "activo" WHERE id = ?',
                        'ii',
                        [$subjectOrder + 1, (int) $subject['id']]
                    );
                } else {
                    db_exec(
                        $conn,
                        'INSERT INTO materias (nivel_id, carrera_id, nombre, orden, estado)
                         VALUES (?, NULL, ?, ?, "activo")',
                        'isi',
                        [$levelIds[$levelName], $subjectName, $subjectOrder + 1]
                    );
                }
            }
        }

        if (!empty($level['careers'])) {
            foreach ($level['careers'] as $careerName => $subjects) {
                foreach ($subjects as $subjectOrder => $subjectName) {
                    $subject = db_one(
                        $conn,
                        'SELECT id FROM materias WHERE nivel_id = ? AND carrera_id = ? AND nombre = ?',
                        'iis',
                        [$levelIds[$levelName], $careerIds[$careerName], $subjectName]
                    );

                    if ($subject) {
                        db_exec(
                            $conn,
                            'UPDATE materias SET orden = ?, estado = "activo" WHERE id = ?',
                            'ii',
                            [$subjectOrder + 1, (int) $subject['id']]
                        );
                    } else {
                        db_exec(
                            $conn,
                            'INSERT INTO materias (nivel_id, carrera_id, nombre, orden, estado)
                             VALUES (?, ?, ?, ?, "activo")',
                            'iisi',
                            [$levelIds[$levelName], $careerIds[$careerName], $subjectName, $subjectOrder + 1]
                        );
                    }
                }
            }
        }

        $order++;
    }

    foreach ($catalog['sections'] as $sectionOrder => $sectionName) {
        db_exec(
            $conn,
            'INSERT INTO secciones (nombre, orden, estado)
             VALUES (?, ?, "activo")
             ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
            'si',
            [$sectionName, $sectionOrder + 1]
        );
    }
}

function sync_academic_catalog_relations(mysqli $conn): void
{
    $conn->query("UPDATE estudiantes SET nombres = nombre_completo WHERE (nombres IS NULL OR nombres = '') AND (apellidos IS NULL OR apellidos = '')");
    $conn->query("UPDATE estudiantes SET carne = CONCAT('PREU-', LPAD(id, 3, '0')) WHERE carne IS NULL OR carne = ''");
    $conn->query("UPDATE estudiantes SET nivel_escolar = 'Basico' WHERE nivel_escolar NOT IN ('Basico', 'Diversificado') OR nivel_escolar = ''");
    $conn->query("UPDATE cursos SET nivel_escolar = 'Basico' WHERE nivel_escolar NOT IN ('Basico', 'Diversificado') OR nivel_escolar = ''");

    $conn->query("UPDATE estudiantes SET carrera = 'Basico comun' WHERE nivel_escolar = 'Basico'");
    $conn->query("UPDATE cursos SET carrera = 'Basico comun' WHERE nivel_escolar = 'Basico'");
    $conn->query("UPDATE estudiantes SET grado = 'Primero basico' WHERE nivel_escolar = 'Basico' AND LOWER(grado) = 'primero basico'");
    $conn->query("UPDATE estudiantes SET grado = 'Segundo basico' WHERE nivel_escolar = 'Basico' AND LOWER(grado) = 'segundo basico'");
    $conn->query("UPDATE estudiantes SET grado = 'Tercero basico' WHERE nivel_escolar = 'Basico' AND LOWER(grado) = 'tercero basico'");
    $conn->query("UPDATE cursos SET grado = 'Primero basico' WHERE nivel_escolar = 'Basico' AND LOWER(grado) = 'primero basico'");
    $conn->query("UPDATE cursos SET grado = 'Segundo basico' WHERE nivel_escolar = 'Basico' AND LOWER(grado) = 'segundo basico'");
    $conn->query("UPDATE cursos SET grado = 'Tercero basico' WHERE nivel_escolar = 'Basico' AND LOWER(grado) = 'tercero basico'");
    $conn->query("UPDATE estudiantes SET grado = 'Tercero basico' WHERE nivel_escolar = 'Basico' AND grado NOT IN ('Primero basico', 'Segundo basico', 'Tercero basico')");
    $conn->query("UPDATE cursos SET grado = 'Tercero basico' WHERE nivel_escolar = 'Basico' AND grado NOT IN ('Primero basico', 'Segundo basico', 'Tercero basico')");
    $conn->query("UPDATE cursos SET nombre_curso = 'Matematica' WHERE nivel_escolar = 'Basico' AND nombre_curso = 'Matematica Basica'");
    $conn->query("UPDATE cursos SET nombre_curso = 'Ciencias Naturales' WHERE nivel_escolar = 'Basico' AND nombre_curso = 'Fisica Introductoria'");
    $conn->query("UPDATE cursos SET nombre_curso = 'Estudios Sociales' WHERE nivel_escolar = 'Basico' AND nombre_curso = 'Orientacion Universitaria'");
    $conn->query("UPDATE estudiantes SET grado = 'Quinto' WHERE nivel_escolar = 'Diversificado' AND (grado = '' OR grado = 'Diversificado')");
    $conn->query("UPDATE cursos SET grado = 'Quinto' WHERE nivel_escolar = 'Diversificado' AND (grado = '' OR grado = 'Diversificado')");
    $conn->query("UPDATE estudiantes SET carrera = 'Bachillerato en Computacion' WHERE nivel_escolar = 'Diversificado' AND (carrera = '' OR carrera = 'Basico comun')");
    $conn->query("UPDATE cursos SET carrera = 'Bachillerato en Computacion' WHERE nivel_escolar = 'Diversificado' AND (carrera = '' OR carrera = 'Basico comun')");

    $conn->query('UPDATE estudiantes e INNER JOIN niveles_escolares n ON n.nombre = e.nivel_escolar SET e.nivel_id = n.id');
    $conn->query('UPDATE cursos c INNER JOIN niveles_escolares n ON n.nombre = c.nivel_escolar SET c.nivel_id = n.id');

    $conn->query('UPDATE estudiantes e LEFT JOIN grados g ON g.nivel_id = e.nivel_id AND g.nombre = e.grado SET e.grado_id = g.id WHERE e.nivel_escolar = "Basico"');
    $conn->query('UPDATE cursos c LEFT JOIN grados g ON g.nivel_id = c.nivel_id AND g.nombre = c.grado SET c.grado_id = g.id WHERE c.nivel_escolar = "Basico"');
    $conn->query('UPDATE estudiantes e LEFT JOIN grados g ON g.nivel_id = e.nivel_id AND g.nombre = e.grado SET e.grado_id = g.id WHERE e.nivel_escolar = "Diversificado"');
    $conn->query('UPDATE cursos c LEFT JOIN grados g ON g.nivel_id = c.nivel_id AND g.nombre = c.grado SET c.grado_id = g.id WHERE c.nivel_escolar = "Diversificado"');

    $conn->query('UPDATE estudiantes e LEFT JOIN carreras ca ON ca.nivel_id = e.nivel_id AND ca.nombre = e.carrera SET e.carrera_id = ca.id WHERE e.nivel_escolar = "Diversificado"');
    $conn->query('UPDATE cursos c LEFT JOIN carreras ca ON ca.nivel_id = c.nivel_id AND ca.nombre = c.carrera SET c.carrera_id = ca.id WHERE c.nivel_escolar = "Diversificado"');
    $conn->query('UPDATE estudiantes SET carrera_id = NULL WHERE nivel_escolar = "Basico"');
    $conn->query('UPDATE cursos SET carrera_id = NULL WHERE nivel_escolar = "Basico"');

    $conn->query('UPDATE estudiantes e LEFT JOIN secciones s ON s.nombre = e.seccion SET e.seccion_id = s.id');
    $conn->query('UPDATE cursos c LEFT JOIN secciones s ON s.nombre = c.seccion SET c.seccion_id = s.id');

    $conn->query(
        'UPDATE cursos c
         LEFT JOIN materias m
            ON m.nivel_id = c.nivel_id
           AND m.nombre = c.nombre_curso
           AND (
                (c.carrera_id IS NULL AND m.carrera_id IS NULL)
                OR c.carrera_id = m.carrera_id
           )
         SET c.materia_id = m.id'
    );
}

function ensure_academic_schema(mysqli $conn): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $conn->query(
        "CREATE TABLE IF NOT EXISTS niveles_escolares (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(80) NOT NULL UNIQUE,
            orden INT NOT NULL DEFAULT 0,
            estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
            fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS grados (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS carreras (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS materias (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS secciones (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(20) NOT NULL UNIQUE,
            orden INT NOT NULL DEFAULT 0,
            estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
            fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    migrate_academic_catalog_aliases($conn);
    seed_academic_catalog($conn);

    ensure_db_column($conn, 'cursos', 'nivel_id', 'INT NULL AFTER `id`');
    ensure_db_column($conn, 'cursos', 'grado_id', 'INT NULL AFTER `nivel_id`');
    ensure_db_column($conn, 'cursos', 'carrera_id', 'INT NULL AFTER `grado_id`');
    ensure_db_column($conn, 'cursos', 'materia_id', 'INT NULL AFTER `carrera_id`');
    ensure_db_column($conn, 'cursos', 'seccion_id', 'INT NULL AFTER `materia_id`');
    ensure_db_column($conn, 'cursos', 'nivel_escolar', "VARCHAR(80) NOT NULL DEFAULT 'Basico' AFTER `horario`");
    ensure_db_column($conn, 'cursos', 'carrera', "VARCHAR(120) NOT NULL DEFAULT 'Basico comun' AFTER `nivel_escolar`");
    ensure_db_column($conn, 'cursos', 'grado', "VARCHAR(80) NOT NULL DEFAULT 'Tercero basico' AFTER `carrera`");
    ensure_db_column($conn, 'cursos', 'seccion', "VARCHAR(20) NOT NULL DEFAULT 'A' AFTER `grado`");
    ensure_db_column($conn, 'cursos', 'ciclo_escolar', "VARCHAR(9) NOT NULL DEFAULT '2026' AFTER `seccion`");

    ensure_db_column($conn, 'docentes', 'nombres', 'VARCHAR(80) NULL AFTER `usuario_id`');
    ensure_db_column($conn, 'docentes', 'apellidos', 'VARCHAR(80) NULL AFTER `nombres`');
    ensure_db_column($conn, 'docentes', 'fotografia', 'VARCHAR(255) NULL AFTER `apellidos`');
    ensure_db_column($conn, 'docentes', 'dpi', 'VARCHAR(25) NULL AFTER `nombre_completo`');
    ensure_db_column($conn, 'docentes', 'direccion', 'VARCHAR(255) NULL AFTER `telefono`');

    ensure_db_column($conn, 'estudiantes', 'nivel_id', 'INT NULL AFTER `usuario_id`');
    ensure_db_column($conn, 'estudiantes', 'grado_id', 'INT NULL AFTER `nivel_id`');
    ensure_db_column($conn, 'estudiantes', 'carrera_id', 'INT NULL AFTER `grado_id`');
    ensure_db_column($conn, 'estudiantes', 'seccion_id', 'INT NULL AFTER `carrera_id`');
    ensure_db_column($conn, 'estudiantes', 'nombres', 'VARCHAR(80) NULL AFTER `seccion_id`');
    ensure_db_column($conn, 'estudiantes', 'apellidos', 'VARCHAR(80) NULL AFTER `nombres`');
    ensure_db_column($conn, 'estudiantes', 'carne', 'VARCHAR(30) NULL AFTER `apellidos`');
    ensure_db_column($conn, 'estudiantes', 'fotografia', 'VARCHAR(255) NULL AFTER `carne`');
    ensure_db_column($conn, 'estudiantes', 'nivel_escolar', "VARCHAR(80) NOT NULL DEFAULT 'Basico' AFTER `carrera`");
    ensure_db_column($conn, 'estudiantes', 'grado', "VARCHAR(80) NOT NULL DEFAULT 'Tercero basico' AFTER `nivel_escolar`");
    ensure_db_column($conn, 'estudiantes', 'seccion', "VARCHAR(20) NOT NULL DEFAULT 'A' AFTER `grado`");
    ensure_db_column($conn, 'estudiantes', 'ciclo_escolar', "VARCHAR(9) NOT NULL DEFAULT '2026' AFTER `seccion`");

    $conn->query("UPDATE docentes SET nombres = nombre_completo WHERE (nombres IS NULL OR nombres = '') AND (apellidos IS NULL OR apellidos = '')");

    sync_academic_catalog_relations($conn);

    ensure_db_index($conn, 'cursos', 'idx_cursos_catalogo', '(`nivel_id`, `grado_id`, `carrera_id`, `seccion_id`, `materia_id`)');
    ensure_db_index($conn, 'docentes', 'idx_docentes_dpi', '(`dpi`)');
    ensure_db_index($conn, 'estudiantes', 'idx_estudiantes_catalogo', '(`nivel_id`, `grado_id`, `carrera_id`, `seccion_id`)');
    ensure_db_index($conn, 'estudiantes', 'idx_estudiantes_carne', '(`carne`)');

    ensure_db_foreign_key($conn, 'cursos', 'fk_cursos_nivel_catalogo', 'FOREIGN KEY (`nivel_id`) REFERENCES `niveles_escolares`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'cursos', 'fk_cursos_grado_catalogo', 'FOREIGN KEY (`grado_id`) REFERENCES `grados`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'cursos', 'fk_cursos_carrera_catalogo', 'FOREIGN KEY (`carrera_id`) REFERENCES `carreras`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'cursos', 'fk_cursos_materia_catalogo', 'FOREIGN KEY (`materia_id`) REFERENCES `materias`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'cursos', 'fk_cursos_seccion_catalogo', 'FOREIGN KEY (`seccion_id`) REFERENCES `secciones`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'estudiantes', 'fk_estudiantes_nivel_catalogo', 'FOREIGN KEY (`nivel_id`) REFERENCES `niveles_escolares`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'estudiantes', 'fk_estudiantes_grado_catalogo', 'FOREIGN KEY (`grado_id`) REFERENCES `grados`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'estudiantes', 'fk_estudiantes_carrera_catalogo', 'FOREIGN KEY (`carrera_id`) REFERENCES `carreras`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    ensure_db_foreign_key($conn, 'estudiantes', 'fk_estudiantes_seccion_catalogo', 'FOREIGN KEY (`seccion_id`) REFERENCES `secciones`(`id`) ON DELETE SET NULL ON UPDATE CASCADE');

    $conn->query(
        "CREATE TABLE IF NOT EXISTS notas (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS boletines (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $done = true;
}

function academic_student_matches_course(array $student, array $course): bool
{
    if (($student['nivel_escolar'] ?? '') !== ($course['nivel_escolar'] ?? '')) {
        return false;
    }

    if (($student['seccion'] ?? '') !== ($course['seccion'] ?? '')) {
        return false;
    }

    if (($student['ciclo_escolar'] ?? '') !== ($course['ciclo_escolar'] ?? '')) {
        return false;
    }

    if (($student['grado'] ?? '') !== ($course['grado'] ?? '')) {
        return false;
    }

    if (($course['nivel_escolar'] ?? '') === 'Basico') {
        return true;
    }

    return ($student['carrera'] ?? '') === ($course['carrera'] ?? '');
}

function course_active_enrollment_count(mysqli $conn, int $courseId): int
{
    $row = db_one(
        $conn,
        'SELECT COUNT(*) AS total FROM inscripciones WHERE curso_id = ? AND estado = "activo"',
        'i',
        [$courseId]
    );

    return (int) ($row['total'] ?? 0);
}

function sync_course_enrollments(mysqli $conn, int $courseId): array
{
    $course = db_one(
        $conn,
        'SELECT id, nivel_escolar, carrera, grado, seccion, ciclo_escolar, estado
         FROM cursos
         WHERE id = ?',
        'i',
        [$courseId]
    );

    if (!$course) {
        return ['course_id' => $courseId, 'active' => 0, 'synced' => 0];
    }

    if (($course['estado'] ?? '') !== 'activo') {
        db_exec($conn, 'UPDATE inscripciones SET estado = "inactivo" WHERE curso_id = ?', 'i', [$courseId]);
        return ['course_id' => $courseId, 'active' => 0, 'synced' => 0];
    }

    if ($course['nivel_escolar'] === 'Basico') {
        db_exec(
            $conn,
            "DELETE i
             FROM inscripciones i
             LEFT JOIN estudiantes e ON e.id = i.estudiante_id
             WHERE i.curso_id = ?
               AND (
                    e.id IS NULL
                    OR e.estado <> 'activo'
                    OR e.nivel_escolar <> ?
                    OR e.grado <> ?
                    OR e.seccion <> ?
                    OR e.ciclo_escolar <> ?
               )",
            'issss',
            [$courseId, $course['nivel_escolar'], $course['grado'], $course['seccion'], $course['ciclo_escolar']]
        );

        db_exec(
            $conn,
            "INSERT INTO inscripciones (estudiante_id, curso_id, estado)
             SELECT e.id, ?, 'activo'
             FROM estudiantes e
             WHERE e.estado = 'activo'
               AND e.nivel_escolar = ?
               AND e.grado = ?
               AND e.seccion = ?
               AND e.ciclo_escolar = ?
             ON DUPLICATE KEY UPDATE estado = 'activo'",
            'issss',
            [$courseId, $course['nivel_escolar'], $course['grado'], $course['seccion'], $course['ciclo_escolar']]
        );

        $active = course_active_enrollment_count($conn, $courseId);
        return ['course_id' => $courseId, 'active' => $active, 'synced' => $active];
    }

    db_exec(
        $conn,
        "DELETE i
         FROM inscripciones i
         LEFT JOIN estudiantes e ON e.id = i.estudiante_id
         WHERE i.curso_id = ?
           AND (
                e.id IS NULL
                OR e.estado <> 'activo'
                OR e.nivel_escolar <> ?
                OR e.carrera <> ?
                OR e.grado <> ?
                OR e.seccion <> ?
                OR e.ciclo_escolar <> ?
           )",
        'isssss',
        [$courseId, $course['nivel_escolar'], $course['carrera'], $course['grado'], $course['seccion'], $course['ciclo_escolar']]
    );

    db_exec(
        $conn,
        "INSERT INTO inscripciones (estudiante_id, curso_id, estado)
         SELECT e.id, ?, 'activo'
         FROM estudiantes e
         WHERE e.estado = 'activo'
           AND e.nivel_escolar = ?
           AND e.carrera = ?
           AND e.grado = ?
           AND e.seccion = ?
           AND e.ciclo_escolar = ?
         ON DUPLICATE KEY UPDATE estado = 'activo'",
        'isssss',
        [$courseId, $course['nivel_escolar'], $course['carrera'], $course['grado'], $course['seccion'], $course['ciclo_escolar']]
    );

    $active = course_active_enrollment_count($conn, $courseId);
    return ['course_id' => $courseId, 'active' => $active, 'synced' => $active];
}

function sync_student_enrollments(mysqli $conn, int $studentId): void
{
    $student = db_one(
        $conn,
        'SELECT id, nivel_escolar, carrera, grado, seccion, ciclo_escolar, estado
         FROM estudiantes
         WHERE id = ?',
        'i',
        [$studentId]
    );

    if (!$student) {
        return;
    }

    if (($student['estado'] ?? '') !== 'activo') {
        db_exec($conn, 'UPDATE inscripciones SET estado = "inactivo" WHERE estudiante_id = ?', 'i', [$studentId]);
        return;
    }

    if ($student['nivel_escolar'] === 'Basico') {
        db_exec(
            $conn,
            "DELETE i
             FROM inscripciones i
             LEFT JOIN cursos c ON c.id = i.curso_id
             WHERE i.estudiante_id = ?
               AND (
                    c.id IS NULL
                    OR c.estado <> 'activo'
                    OR c.nivel_escolar <> ?
                    OR c.grado <> ?
                    OR c.seccion <> ?
                    OR c.ciclo_escolar <> ?
               )",
            'issss',
            [$studentId, $student['nivel_escolar'], $student['grado'], $student['seccion'], $student['ciclo_escolar']]
        );

        db_exec(
            $conn,
            "INSERT INTO inscripciones (estudiante_id, curso_id, estado)
             SELECT ?, c.id, 'activo'
             FROM cursos c
             WHERE c.estado = 'activo'
               AND c.nivel_escolar = ?
               AND c.grado = ?
               AND c.seccion = ?
               AND c.ciclo_escolar = ?
             ON DUPLICATE KEY UPDATE estado = 'activo'",
            'issss',
            [$studentId, $student['nivel_escolar'], $student['grado'], $student['seccion'], $student['ciclo_escolar']]
        );

        return;
    }

    db_exec(
        $conn,
        "DELETE i
         FROM inscripciones i
         LEFT JOIN cursos c ON c.id = i.curso_id
         WHERE i.estudiante_id = ?
           AND (
                c.id IS NULL
                OR c.estado <> 'activo'
                OR c.nivel_escolar <> ?
                OR c.carrera <> ?
                OR c.grado <> ?
                OR c.seccion <> ?
                OR c.ciclo_escolar <> ?
           )",
        'isssss',
        [$studentId, $student['nivel_escolar'], $student['carrera'], $student['grado'], $student['seccion'], $student['ciclo_escolar']]
    );

    db_exec(
        $conn,
        "INSERT INTO inscripciones (estudiante_id, curso_id, estado)
         SELECT ?, c.id, 'activo'
         FROM cursos c
         WHERE c.estado = 'activo'
           AND c.nivel_escolar = ?
           AND c.carrera = ?
           AND c.grado = ?
           AND c.seccion = ?
           AND c.ciclo_escolar = ?
         ON DUPLICATE KEY UPDATE estado = 'activo'",
        'isssss',
        [$studentId, $student['nivel_escolar'], $student['carrera'], $student['grado'], $student['seccion'], $student['ciclo_escolar']]
    );
}

function sync_all_academic_enrollments(mysqli $conn): array
{
    $courses = db_all($conn, 'SELECT id FROM cursos WHERE estado = "activo"');
    $totalActive = 0;

    foreach ($courses as $course) {
        $result = sync_course_enrollments($conn, (int) $course['id']);
        $totalActive += (int) ($result['active'] ?? 0);
    }

    return [
        'courses' => count($courses),
        'active_enrollments' => $totalActive,
    ];
}

function academic_career_display(?string $nivelEscolar, ?string $carrera): string
{
    if ($nivelEscolar === 'Basico') {
        return 'Basico comun';
    }

    return trim((string) $carrera) !== '' ? (string) $carrera : 'Sin carrera';
}

function badge_estado(string $estado): string
{
    $class = strtolower($estado) === 'activo' ? 'success' : 'secondary';
    return '<span class="badge text-bg-' . $class . '">' . h(ucfirst($estado)) . '</span>';
}

function badge_asistencia(string $estado): string
{
    $classes = [
        'Presente' => 'success',
        'Ausente' => 'danger',
        'Tarde' => 'warning',
        'Justificado' => 'info',
    ];

    $class = $classes[$estado] ?? 'secondary';
    return '<span class="badge text-bg-' . $class . '">' . h($estado) . '</span>';
}

function student_code(int $id, ?string $carne = null): string
{
    $carne = trim((string) $carne);
    if ($carne !== '') {
        return $carne;
    }

    return 'PREU-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

function student_initials(?string $name): string
{
    $parts = preg_split('/\s+/', trim((string) $name));
    $initials = '';

    foreach ($parts ?: [] as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
        if (strlen($initials) >= 2) {
            break;
        }
    }

    return $initials !== '' ? $initials : 'E';
}

function academic_status(?float $average): string
{
    if ($average === null) {
        return 'Pendiente';
    }

    return $average >= 60 ? 'Aprobado' : 'Reprobado';
}

function academic_grade_units(): array
{
    return ['Unidad 1', 'Unidad 2', 'Unidad 3', 'Unidad 4'];
}

function save_course_grade(mysqli $conn, int $studentId, int $courseId, string $unit, float $grade, string $date, ?int $docenteId = null): void
{
    if ($docenteId === null) {
        db_exec(
            $conn,
            'INSERT INTO notas (estudiante_id, curso_id, unidad, nota, fecha, observaciones, registrado_por)
             VALUES (?, ?, ?, ?, ?, "", NULL)
             ON DUPLICATE KEY UPDATE
                nota = VALUES(nota),
                fecha = VALUES(fecha),
                observaciones = "",
                registrado_por = NULL,
                fecha_registro = CURRENT_TIMESTAMP',
            'iisds',
            [$studentId, $courseId, $unit, $grade, $date]
        );

        return;
    }

    db_exec(
        $conn,
        'INSERT INTO notas (estudiante_id, curso_id, unidad, nota, fecha, observaciones, registrado_por)
         VALUES (?, ?, ?, ?, ?, "", ?)
         ON DUPLICATE KEY UPDATE
            nota = VALUES(nota),
            fecha = VALUES(fecha),
            observaciones = "",
            registrado_por = VALUES(registrado_por),
            fecha_registro = CURRENT_TIMESTAMP',
        'iisdsi',
        [$studentId, $courseId, $unit, $grade, $date, $docenteId]
    );
}

function delete_course_grade(mysqli $conn, int $studentId, int $courseId, string $unit): void
{
    db_exec(
        $conn,
        'DELETE FROM notas WHERE estudiante_id = ? AND curso_id = ? AND unidad = ?',
        'iis',
        [$studentId, $courseId, $unit]
    );
}

function get_logged_docente_id(mysqli $conn): ?int
{
    $userId = (int) ($_SESSION['usuario']['id'] ?? 0);
    $row = db_one($conn, 'SELECT id FROM docentes WHERE usuario_id = ?', 'i', [$userId]);
    return $row ? (int) $row['id'] : null;
}

function get_logged_estudiante_id(mysqli $conn): ?int
{
    $userId = (int) ($_SESSION['usuario']['id'] ?? 0);
    $row = db_one($conn, 'SELECT id FROM estudiantes WHERE usuario_id = ?', 'i', [$userId]);
    return $row ? (int) $row['id'] : null;
}

function active_nav(string $path): string
{
    $current = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if ($path === 'admin/cursos.php' && (str_contains($current, 'admin/curso.php') || str_contains($current, 'admin/reporte_curso.php'))) {
        return 'active';
    }

    if ($path === 'docentes/cursos.php' && str_contains($current, 'docentes/curso.php')) {
        return 'active';
    }

    if ($path === 'estudiantes/cursos.php' && str_contains($current, 'estudiantes/curso.php')) {
        return 'active';
    }

    if ($path === 'docentes/reportes.php' && str_contains($current, 'docentes/reporte_curso.php')) {
        return 'active';
    }

    return str_contains($current, $path) ? 'active' : '';
}

function format_date(?string $date): string
{
    if (!$date) {
        return 'Sin fecha';
    }

    return date('d/m/Y', strtotime($date));
}

function role_label(string $role): string
{
    return [
        'admin' => 'Administrador',
        'docente' => 'Docente',
        'estudiante' => 'Estudiante',
    ][$role] ?? ucfirst($role);
}
