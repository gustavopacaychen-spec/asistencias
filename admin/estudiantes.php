<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);
ensure_academic_schema($conn);

$pageTitle = 'Gestionar estudiantes';
$academicCatalog = academic_catalog_from_db($conn);
$currentCycle = date('Y');

function admin_next_student_carne(mysqli $conn, string $cycle): string
{
    $row = db_one($conn, 'SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM estudiantes');
    return 'PREU-' . $cycle . '-' . str_pad((string) ((int) ($row['next_id'] ?? 1)), 4, '0', STR_PAD_LEFT);
}

function admin_student_photo_url(?string $path): ?string
{
    $path = trim((string) $path);
    return $path !== '' ? url($path) : null;
}

function admin_student_avatar(array $student, string $className = 'student-avatar'): string
{
    $photoUrl = admin_student_photo_url($student['fotografia'] ?? null);
    $name = (string) ($student['nombre_completo'] ?? '');

    if ($photoUrl) {
        return '<span class="' . h($className) . ' has-photo"><img src="' . h($photoUrl) . '" alt="Foto de ' . h($name) . '"></span>';
    }

    return '<span class="' . h($className) . '">' . h(student_initials($name)) . '</span>';
}

function admin_delete_student_photo(?string $path): void
{
    $path = trim((string) $path);
    if ($path === '') {
        return;
    }

    $baseDir = realpath(__DIR__ . '/../assets/uploads/estudiantes');
    $target = realpath(__DIR__ . '/../' . $path);

    if ($baseDir && $target && str_starts_with($target, $baseDir) && is_file($target)) {
        @unlink($target);
    }
}

function admin_upload_student_photo(int $studentId, ?string $currentPath = null): ?string
{
    $file = $_FILES['fotografia'] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return $currentPath;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo cargar la fotografia.');
    }

    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('La fotografia no debe superar 2 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('La fotografia debe ser JPG, PNG o WEBP.');
    }

    $uploadDir = __DIR__ . '/../assets/uploads/estudiantes';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
        throw new RuntimeException('No se pudo preparar la carpeta de fotografias.');
    }

    $filename = 'estudiante-' . $studentId . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $target = $uploadDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('No se pudo guardar la fotografia.');
    }

    admin_delete_student_photo($currentPath);
    return 'assets/uploads/estudiantes/' . $filename;
}

function admin_validate_student_uniques(mysqli $conn, string $carne, string $correo, string $usuario, int $studentId = 0, int $usuarioId = 0): void
{
    $existingCarne = db_one(
        $conn,
        'SELECT id FROM estudiantes WHERE carne = ? AND id <> ? LIMIT 1',
        'si',
        [$carne, $studentId]
    );
    if ($existingCarne) {
        throw new RuntimeException('El carne ya esta registrado.');
    }

    $existingEmail = db_one(
        $conn,
        'SELECT id FROM usuarios WHERE correo = ? AND id <> ? LIMIT 1',
        'si',
        [$correo, $usuarioId]
    );
    if ($existingEmail) {
        throw new RuntimeException('El correo ya esta vinculado a otro usuario.');
    }

    $existingUser = db_one(
        $conn,
        'SELECT id FROM usuarios WHERE usuario = ? AND id <> ? LIMIT 1',
        'si',
        [$usuario, $usuarioId]
    );
    if ($existingUser) {
        throw new RuntimeException('El usuario ya existe.');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        $conn->begin_transaction();

        if ($action === 'create' || $action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $nombres = trim($_POST['nombres'] ?? '');
            $apellidos = trim($_POST['apellidos'] ?? '');
            $nombre = trim($nombres . ' ' . $apellidos);
            $carne = trim($_POST['carne'] ?? '');
            $dpi = trim($_POST['dpi'] ?? '');
            $fechaNacimiento = $_POST['fecha_nacimiento'] ?: null;
            $genero = $_POST['genero'] ?? 'Otro';
            $telefono = trim($_POST['telefono'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            $correo = trim($_POST['correo'] ?? '');
            $nivelEscolar = trim($_POST['nivel_escolar'] ?? 'Basico') ?: 'Basico';
            $carrera = trim($_POST['carrera'] ?? '');
            $grado = trim($_POST['grado'] ?? '');
            $seccion = trim($_POST['seccion'] ?? 'A') ?: 'A';
            $cicloEscolar = trim($_POST['ciclo_escolar'] ?? $currentCycle) ?: $currentCycle;
            $usuarioLogin = trim($_POST['usuario'] ?? '');
            $estado = in_array($_POST['estado'] ?? 'activo', ['activo', 'inactivo'], true) ? $_POST['estado'] : 'activo';
            $validGenders = ['Masculino', 'Femenino', 'Otro'];

            if ($nombres === '' || $apellidos === '' || $correo === '' || $usuarioLogin === '') {
                throw new RuntimeException('Nombres, apellidos, correo y usuario son obligatorios.');
            }

            if ($carne === '') {
                $carne = $action === 'create' ? admin_next_student_carne($conn, $cicloEscolar) : student_code($id);
            }

            if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Ingresa un correo electronico valido.');
            }

            if (!in_array($genero, $validGenders, true)) {
                throw new RuntimeException('Selecciona un genero valido.');
            }

            if ($fechaNacimiento && $fechaNacimiento > date('Y-m-d')) {
                throw new RuntimeException('La fecha de nacimiento no puede ser futura.');
            }

            if ($dpi !== '' && !preg_match('/^[0-9 -]{4,25}$/', $dpi)) {
                throw new RuntimeException('El DPI solo debe contener numeros, espacios o guiones.');
            }

            if (!preg_match('/^\d{4}$/', $cicloEscolar)) {
                throw new RuntimeException('El ciclo escolar debe tener 4 digitos.');
            }

            if (!in_array($seccion, $academicCatalog['sections'], true)) {
                throw new RuntimeException('Selecciona una seccion valida.');
            }

            $route = normalize_academic_route($nivelEscolar, $carrera, $grado, null, $academicCatalog);
            $routeIds = academic_route_ids($conn, $route);
            $seccionId = academic_section_id($conn, $seccion);
            $nivelEscolar = $route['nivel_escolar'];
            $carrera = $route['carrera'];
            $grado = $route['grado'];

            if ($action === 'create') {
                admin_validate_student_uniques($conn, $carne, $correo, $usuarioLogin);

                $password = $_POST['password'] ?? '';
                if (strlen($password) < 6) {
                    throw new RuntimeException('La contrasena debe tener al menos 6 caracteres.');
                }

                $hash = password_hash($password, PASSWORD_BCRYPT);
                db_exec(
                    $conn,
                    'INSERT INTO usuarios (nombre_completo, correo, usuario, password, rol, estado) VALUES (?, ?, ?, ?, "estudiante", ?)',
                    'sssss',
                    [$nombre, $correo, $usuarioLogin, $hash, $estado]
                );
                $usuarioId = $conn->insert_id;

                db_exec(
                    $conn,
                    'INSERT INTO estudiantes (usuario_id, nivel_id, grado_id, carrera_id, seccion_id, nombres, apellidos, carne, fotografia, nombre_completo, dpi, fecha_nacimiento, genero, telefono, direccion, correo, carrera, nivel_escolar, grado, seccion, ciclo_escolar, estado)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    'iiiii' . str_repeat('s', 17),
                    [
                        $usuarioId,
                        $routeIds['nivel_id'],
                        $routeIds['grado_id'],
                        $routeIds['carrera_id'],
                        $seccionId,
                        $nombres,
                        $apellidos,
                        $carne,
                        null,
                        $nombre,
                        $dpi,
                        $fechaNacimiento,
                        $genero,
                        $telefono,
                        $direccion,
                        $correo,
                        $carrera,
                        $nivelEscolar,
                        $grado,
                        $seccion,
                        $cicloEscolar,
                        $estado,
                    ]
                );
                $studentId = $conn->insert_id;
                $photoPath = admin_upload_student_photo($studentId);
                if ($photoPath !== null) {
                    db_exec($conn, 'UPDATE estudiantes SET fotografia = ? WHERE id = ?', 'si', [$photoPath, $studentId]);
                }

                sync_student_enrollments($conn, $studentId);
                set_flash('success', 'Estudiante registrado y vinculado automaticamente a sus cursos.');
            } else {
                $estudiante = db_one($conn, 'SELECT usuario_id, fotografia FROM estudiantes WHERE id = ?', 'i', [$id]);
                if (!$estudiante) {
                    throw new RuntimeException('Estudiante no encontrado.');
                }

                $usuarioId = (int) $estudiante['usuario_id'];
                admin_validate_student_uniques($conn, $carne, $correo, $usuarioLogin, $id, $usuarioId);

                db_exec($conn, 'UPDATE usuarios SET nombre_completo = ?, correo = ?, usuario = ?, estado = ? WHERE id = ?', 'ssssi', [$nombre, $correo, $usuarioLogin, $estado, $usuarioId]);

                if (!empty($_POST['password'])) {
                    if (strlen($_POST['password']) < 6) {
                        throw new RuntimeException('La contrasena debe tener al menos 6 caracteres.');
                    }
                    $hash = password_hash($_POST['password'], PASSWORD_BCRYPT);
                    db_exec($conn, 'UPDATE usuarios SET password = ? WHERE id = ?', 'si', [$hash, $usuarioId]);
                }

                $photoPath = $estudiante['fotografia'] ?? null;
                if (($_POST['remove_fotografia'] ?? '') === '1') {
                    admin_delete_student_photo($photoPath);
                    $photoPath = null;
                }
                $photoPath = admin_upload_student_photo($id, $photoPath);

                db_exec(
                    $conn,
                    'UPDATE estudiantes
                     SET nivel_id = ?, grado_id = ?, carrera_id = ?, seccion_id = ?, nombres = ?, apellidos = ?, carne = ?, fotografia = ?, nombre_completo = ?, dpi = ?, fecha_nacimiento = ?, genero = ?, telefono = ?, direccion = ?, correo = ?, carrera = ?, nivel_escolar = ?, grado = ?, seccion = ?, ciclo_escolar = ?, estado = ?
                     WHERE id = ?',
                    'iiii' . str_repeat('s', 17) . 'i',
                    [
                        $routeIds['nivel_id'],
                        $routeIds['grado_id'],
                        $routeIds['carrera_id'],
                        $seccionId,
                        $nombres,
                        $apellidos,
                        $carne,
                        $photoPath,
                        $nombre,
                        $dpi,
                        $fechaNacimiento,
                        $genero,
                        $telefono,
                        $direccion,
                        $correo,
                        $carrera,
                        $nivelEscolar,
                        $grado,
                        $seccion,
                        $cicloEscolar,
                        $estado,
                        $id,
                    ]
                );
                sync_student_enrollments($conn, $id);
                set_flash('success', 'Estudiante actualizado y cursos sincronizados.');
            }
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $estudiante = db_one($conn, 'SELECT usuario_id, fotografia FROM estudiantes WHERE id = ?', 'i', [$id]);
            if ($estudiante) {
                db_exec($conn, 'DELETE FROM usuarios WHERE id = ?', 'i', [(int) $estudiante['usuario_id']]);
                admin_delete_student_photo($estudiante['fotografia'] ?? null);
            }
            set_flash('success', 'Estudiante eliminado correctamente.');
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        set_flash('danger', 'No se pudo completar la accion: ' . $e->getMessage());
    }

    redirect('admin/estudiantes.php');
}

$estudiantes = db_all(
    $conn,
    "SELECT e.*, u.usuario, u.id AS usuario_id,
            COALESCE(ca.cursos_activos, 0) AS cursos_activos,
            COALESCE(da.docentes_asignados, 0) AS docentes_asignados,
            na.promedio,
            COALESCE(na.notas_registradas, 0) AS notas_registradas,
            COALESCE(aa.registros_asistencia, 0) AS registros_asistencia,
            COALESCE(aa.asistencias_favorables, 0) AS asistencias_favorables
     FROM estudiantes e
     INNER JOIN usuarios u ON u.id = e.usuario_id
     LEFT JOIN (
        SELECT i.estudiante_id, COUNT(*) AS cursos_activos
        FROM inscripciones i
        INNER JOIN cursos c ON c.id = i.curso_id
        WHERE i.estado = 'activo' AND c.estado = 'activo'
        GROUP BY i.estudiante_id
     ) ca ON ca.estudiante_id = e.id
     LEFT JOIN (
        SELECT i.estudiante_id, COUNT(DISTINCT c.docente_id) AS docentes_asignados
        FROM inscripciones i
        INNER JOIN cursos c ON c.id = i.curso_id
        WHERE i.estado = 'activo' AND c.estado = 'activo' AND c.docente_id IS NOT NULL
        GROUP BY i.estudiante_id
     ) da ON da.estudiante_id = e.id
     LEFT JOIN (
        SELECT estudiante_id, AVG(nota) AS promedio, COUNT(*) AS notas_registradas
        FROM notas
        GROUP BY estudiante_id
     ) na ON na.estudiante_id = e.id
     LEFT JOIN (
        SELECT estudiante_id,
               COUNT(*) AS registros_asistencia,
               SUM(estado_asistencia IN ('Presente', 'Tarde', 'Justificado')) AS asistencias_favorables
        FROM asistencias
        GROUP BY estudiante_id
     ) aa ON aa.estudiante_id = e.id
     ORDER BY e.ciclo_escolar DESC, e.nivel_escolar, e.carrera, e.grado, e.seccion, e.nombre_completo"
);

$studentCoursesRows = db_all(
    $conn,
    "SELECT i.estudiante_id, c.nombre_curso, c.horario, c.ciclo_escolar, c.estado,
            c.nivel_escolar, c.carrera, c.grado, c.seccion,
            d.nombre_completo AS docente
     FROM inscripciones i
     INNER JOIN cursos c ON c.id = i.curso_id
     LEFT JOIN docentes d ON d.id = c.docente_id
     WHERE i.estado = 'activo'
     ORDER BY c.nombre_curso"
);
$studentCourses = [];
foreach ($studentCoursesRows as $row) {
    $studentCourses[(int) $row['estudiante_id']][] = $row;
}

$studentBulletinRows = db_all(
    $conn,
    "SELECT n.estudiante_id, c.nombre_curso, AVG(n.nota) AS promedio, COUNT(n.id) AS notas_registradas
     FROM notas n
     INNER JOIN cursos c ON c.id = n.curso_id
     GROUP BY n.estudiante_id, c.id, c.nombre_curso
     ORDER BY c.nombre_curso"
);
$studentBulletins = [];
foreach ($studentBulletinRows as $row) {
    $studentBulletins[(int) $row['estudiante_id']][] = $row;
}

$cycles = array_values(array_unique(array_filter(array_map(static fn($student): string => (string) ($student['ciclo_escolar'] ?? ''), $estudiantes))));
rsort($cycles);
$suggestedCarne = admin_next_student_carne($conn, $currentCycle);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="student-admin-page">
    <section class="panel">
        <div class="panel-title">
            <div>
                <span class="academic-kicker">Gestion academica</span>
                <h2>Estudiantes</h2>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#studentCreateModal">
                <i class="fa-solid fa-user-plus"></i>Nuevo estudiante
            </button>
        </div>

        <div class="academic-filter-panel student-filter-panel mb-3">
            <div class="academic-filter-grid student-filter-grid">
                <label class="academic-filter-field student-search-field">
                    <span>Busqueda</span>
                    <input class="form-control" id="studentLiveSearch" type="search" placeholder="Buscar por carne, nombre, correo o carrera">
                </label>
                <label class="academic-filter-field">
                    <span>Nivel</span>
                    <select class="form-select" id="studentFilterLevel">
                        <option value="">Todos</option>
                    </select>
                </label>
                <label class="academic-filter-field" id="studentFilterCareerWrap">
                    <span>Carrera</span>
                    <select class="form-select" id="studentFilterCareer" disabled>
                        <option value="">Todas</option>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Grado</span>
                    <select class="form-select" id="studentFilterGrade" disabled>
                        <option value="">Todos</option>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Seccion</span>
                    <select class="form-select" id="studentFilterSection">
                        <option value="">Todas</option>
                        <?php foreach ($academicCatalog['sections'] as $sectionName): ?>
                            <option value="<?= h($sectionName) ?>"><?= h($sectionName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Ciclo</span>
                    <select class="form-select" id="studentFilterCycle">
                        <option value="">Todos</option>
                        <?php foreach ($cycles as $cycle): ?>
                            <option value="<?= h($cycle) ?>"><?= h($cycle) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Estado</span>
                    <select class="form-select" id="studentFilterStatus">
                        <option value="">Todos</option>
                        <option value="activo">Activos</option>
                        <option value="inactivo">Inactivos</option>
                    </select>
                </label>
                <div class="academic-filter-actions">
                    <button class="btn btn-outline-secondary w-100" type="button" id="studentFilterClear">
                        <i class="fa-solid fa-rotate-left"></i>Limpiar
                    </button>
                </div>
            </div>
            <div class="academic-route" id="studentRouteLabel">Todos los estudiantes registrados</div>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
            <span class="academic-counter" id="studentCounter"><?= count($estudiantes) ?> <?= count($estudiantes) === 1 ? 'estudiante' : 'estudiantes' ?></span>
            <span class="student-sync-note"><i class="fa-solid fa-link"></i> Las inscripciones se sincronizan por carrera, grado, seccion y ciclo.</span>
        </div>

        <div class="table-responsive student-table-wrap">
            <table class="table table-hover align-middle" id="studentsTable">
                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Carne</th>
                        <th>Nombre completo</th>
                        <th>Carrera</th>
                        <th>Grado</th>
                        <th>Seccion</th>
                        <th>Estado academico</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($estudiantes as $estudiante): ?>
                        <?php
                        $average = $estudiante['promedio'] !== null ? (float) $estudiante['promedio'] : null;
                        $academicState = academic_status($average);
                        $statusClass = $academicState === 'Aprobado' ? 'success' : ($academicState === 'Reprobado' ? 'danger' : 'muted');
                        $studentId = (int) $estudiante['id'];
                        $studentCode = student_code($studentId, $estudiante['carne'] ?? null);
                        ?>
                        <tr
                            data-level="<?= h($estudiante['nivel_escolar']) ?>"
                            data-career="<?= h($estudiante['carrera']) ?>"
                            data-grade="<?= h($estudiante['grado']) ?>"
                            data-section="<?= h($estudiante['seccion']) ?>"
                            data-cycle="<?= h($estudiante['ciclo_escolar']) ?>"
                            data-status="<?= h($estudiante['estado']) ?>"
                        >
                            <td><?= admin_student_avatar($estudiante) ?></td>
                            <td>
                                <strong><?= h($studentCode) ?></strong>
                                <small class="d-block text-muted">Ciclo <?= h($estudiante['ciclo_escolar']) ?></small>
                            </td>
                            <td>
                                <strong><?= h($estudiante['nombre_completo']) ?></strong>
                                <small class="d-block text-muted"><?= h($estudiante['correo']) ?></small>
                            </td>
                            <td><?= h(academic_career_display($estudiante['nivel_escolar'], $estudiante['carrera'])) ?></td>
                            <td>
                                <strong><?= h($estudiante['grado']) ?></strong>
                                <small class="d-block text-muted"><?= h($estudiante['nivel_escolar']) ?></small>
                            </td>
                            <td><span class="section-chip"><?= h($estudiante['seccion']) ?></span></td>
                            <td>
                                <span class="status-pill <?= h($statusClass) ?>"><?= h($academicState) ?></span>
                                <small class="d-block text-muted">
                                    <?= $average === null ? 'Sin notas' : h(number_format($average, 2)) . ' promedio' ?>
                                </small>
                            </td>
                            <td>
                                <div class="action-cell">
                                    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#studentProfileModal<?= $studentId ?>" title="Ver perfil" aria-label="Ver perfil">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#studentEditModal<?= $studentId ?>" title="Editar" aria-label="Editar">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-success" type="button" data-bs-toggle="modal" data-bs-target="#studentBulletinModal<?= $studentId ?>" title="Ver boletin" aria-label="Ver boletin">
                                        <i class="fa-solid fa-file-lines"></i>
                                    </button>
                                    <form method="post" data-confirm-delete="Se eliminara el estudiante, su usuario, cursos vinculados, asistencias y notas relacionadas.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $studentId ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit" title="Eliminar" aria-label="Eliminar">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div class="modal fade" id="studentCreateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="post" enctype="multipart/form-data" class="modal-content needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Registrar estudiante</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <?php $studentForm = ['carne' => $suggestedCarne, 'ciclo_escolar' => $currentCycle]; include __DIR__ . '/partials/student_form.php'; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Guardar estudiante</button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($estudiantes as $studentForm): ?>
    <?php
    $studentId = (int) $studentForm['id'];
    $studentCode = student_code($studentId, $studentForm['carne'] ?? null);
    $average = $studentForm['promedio'] !== null ? (float) $studentForm['promedio'] : null;
    $academicState = academic_status($average);
    $statusClass = $academicState === 'Aprobado' ? 'success' : ($academicState === 'Reprobado' ? 'danger' : 'muted');
    $attendanceTotal = (int) ($studentForm['registros_asistencia'] ?? 0);
    $attendanceGood = (int) ($studentForm['asistencias_favorables'] ?? 0);
    $attendancePercent = $attendanceTotal > 0 ? round($attendanceGood * 100 / $attendanceTotal, 1) : 0;
    $courses = $studentCourses[$studentId] ?? [];
    $bulletinRows = $studentBulletins[$studentId] ?? [];
    ?>
    <div class="modal fade" id="studentEditModal<?= $studentId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <form method="post" enctype="multipart/form-data" class="modal-content needs-validation" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $studentId ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Editar estudiante</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?php include __DIR__ . '/partials/student_form.php'; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Actualizar estudiante</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="studentProfileModal<?= $studentId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Perfil del estudiante</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="student-profile-head">
                        <?= admin_student_avatar($studentForm, 'student-avatar profile-avatar') ?>
                        <div>
                            <span class="academic-kicker"><?= h($studentCode) ?></span>
                            <h2><?= h($studentForm['nombre_completo']) ?></h2>
                            <p><?= h($studentForm['grado']) ?> <?= h($studentForm['seccion']) ?> &middot; <?= h(academic_career_display($studentForm['nivel_escolar'], $studentForm['carrera'])) ?> &middot; Ciclo <?= h($studentForm['ciclo_escolar']) ?></p>
                        </div>
                        <?= badge_estado($studentForm['estado']) ?>
                    </div>

                    <div class="student-profile-grid">
                        <div class="student-info-card">
                            <span>Promedio</span>
                            <strong><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></strong>
                        </div>
                        <div class="student-info-card">
                            <span>Asistencia</span>
                            <strong><?= h((string) $attendancePercent) ?>%</strong>
                        </div>
                        <div class="student-info-card">
                            <span>Cursos</span>
                            <strong><?= (int) $studentForm['cursos_activos'] ?></strong>
                        </div>
                        <div class="student-info-card">
                            <span>Docentes</span>
                            <strong><?= (int) $studentForm['docentes_asignados'] ?></strong>
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-12 col-xl-5">
                            <div class="student-detail-box">
                                <h3>Datos personales</h3>
                                <dl class="row mb-0">
                                    <dt class="col-sm-4">DPI</dt>
                                    <dd class="col-sm-8"><?= h($studentForm['dpi'] ?: 'No registrado') ?></dd>
                                    <dt class="col-sm-4">Correo</dt>
                                    <dd class="col-sm-8"><?= h($studentForm['correo']) ?></dd>
                                    <dt class="col-sm-4">Telefono</dt>
                                    <dd class="col-sm-8"><?= h($studentForm['telefono'] ?: 'No registrado') ?></dd>
                                    <dt class="col-sm-4">Direccion</dt>
                                    <dd class="col-sm-8"><?= h($studentForm['direccion'] ?: 'No registrada') ?></dd>
                                    <dt class="col-sm-4">Nacimiento</dt>
                                    <dd class="col-sm-8"><?= h(format_date($studentForm['fecha_nacimiento'] ?? null)) ?></dd>
                                    <dt class="col-sm-4">Genero</dt>
                                    <dd class="col-sm-8"><?= h($studentForm['genero']) ?></dd>
                                </dl>
                            </div>
                        </div>
                        <div class="col-12 col-xl-7">
                            <div class="student-detail-box">
                                <h3>Cursos vinculados</h3>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle">
                                        <thead>
                                            <tr>
                                                <th>Curso</th>
                                                <th>Docente</th>
                                                <th>Horario</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($courses as $course): ?>
                                                <tr>
                                                    <td><strong><?= h($course['nombre_curso']) ?></strong></td>
                                                    <td><?= h($course['docente'] ?? 'Sin docente') ?></td>
                                                    <td><?= h($course['horario'] ?: 'Pendiente') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if (!$courses): ?>
                                                <tr><td colspan="3" class="text-center text-muted py-3">Aun no hay cursos activos para esta ruta academica.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#studentEditModal<?= $studentId ?>" data-bs-dismiss="modal">
                        <i class="fa-solid fa-pen"></i>Editar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="studentBulletinModal<?= $studentId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Boletin academico</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="bulletin-header">
                        <div>
                            <span class="academic-kicker"><?= h($studentCode) ?></span>
                            <h2><?= h($studentForm['nombre_completo']) ?></h2>
                            <p><?= h($studentForm['grado']) ?> <?= h($studentForm['seccion']) ?> &middot; Ciclo <?= h($studentForm['ciclo_escolar']) ?></p>
                        </div>
                        <span class="status-pill <?= h($statusClass) ?>"><?= h($academicState) ?></span>
                    </div>

                    <div class="student-profile-grid bulletin-metrics">
                        <div class="student-info-card">
                            <span>Promedio general</span>
                            <strong><?= $average === null ? 'Pendiente' : h(number_format($average, 2)) ?></strong>
                        </div>
                        <div class="student-info-card">
                            <span>Notas registradas</span>
                            <strong><?= (int) $studentForm['notas_registradas'] ?></strong>
                        </div>
                        <div class="student-info-card">
                            <span>Asistencia</span>
                            <strong><?= h((string) $attendancePercent) ?>%</strong>
                        </div>
                    </div>

                    <div class="table-responsive academic-table-wrap mt-3">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Curso</th>
                                    <th>Promedio</th>
                                    <th>Notas</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bulletinRows as $row): ?>
                                    <?php
                                    $courseAverage = $row['promedio'] !== null ? (float) $row['promedio'] : null;
                                    $courseState = academic_status($courseAverage);
                                    $courseStatusClass = $courseState === 'Aprobado' ? 'success' : ($courseState === 'Reprobado' ? 'danger' : 'muted');
                                    ?>
                                    <tr>
                                        <td><strong><?= h($row['nombre_curso']) ?></strong></td>
                                        <td><?= $courseAverage === null ? 'Pendiente' : h(number_format($courseAverage, 2)) ?></td>
                                        <td><?= (int) $row['notas_registradas'] ?></td>
                                        <td><span class="status-pill <?= h($courseStatusClass) ?>"><?= h($courseState) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$bulletinRows): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-4">No hay notas registradas para este estudiante.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary" onclick="window.print()">
                        <i class="fa-solid fa-print"></i>Imprimir
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php
$studentAjaxUrl = url('admin/ajax_academic_options.php');
$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", () => {
    const tableEl = document.getElementById("studentsTable");
    if (!tableEl || !window.DataTable) return;

    const searchInput = document.getElementById("studentLiveSearch");
    const levelSelect = document.getElementById("studentFilterLevel");
    const careerSelect = document.getElementById("studentFilterCareer");
    const careerWrap = document.getElementById("studentFilterCareerWrap");
    const gradeSelect = document.getElementById("studentFilterGrade");
    const sectionSelect = document.getElementById("studentFilterSection");
    const cycleSelect = document.getElementById("studentFilterCycle");
    const statusSelect = document.getElementById("studentFilterStatus");
    const clearButton = document.getElementById("studentFilterClear");
    const counter = document.getElementById("studentCounter");
    const routeLabel = document.getElementById("studentRouteLabel");
    const catalog = window.PREU_ACADEMIC_CATALOG || { levels: {}, sections: [] };
    const levels = Object.keys(catalog.levels || {});

    const fillSelect = (select, options, selected, placeholder) => {
        if (!select) return;
        select.replaceChildren();
        const first = document.createElement("option");
        first.value = "";
        first.textContent = placeholder;
        select.appendChild(first);
        options.forEach((value) => {
            const option = document.createElement("option");
            option.value = value;
            option.textContent = value;
            option.selected = value === selected;
            select.appendChild(option);
        });
    };

    fillSelect(levelSelect, levels, "", "Todos");

    const localOptions = (levelName) => {
        const level = catalog.levels?.[levelName] || {};
        return {
            grades: level.grades || [],
            careers: Object.keys(level.careers || {}),
            sections: catalog.sections || []
        };
    };

    const loadAcademicOptions = async () => {
        const levelName = levelSelect?.value || "";
        const selectedCareer = careerSelect?.value || "";
        let payload = localOptions(levelName);

        if (levelName) {
            try {
                const params = new URLSearchParams({ nivel: levelName, carrera: selectedCareer });
                const response = await fetch("' . h($studentAjaxUrl) . '?" + params.toString(), {
                    headers: { "Accept": "application/json" }
                });
                if (response.ok) {
                    payload = await response.json();
                }
            } catch (error) {
                payload = localOptions(levelName);
            }
        }

        const careers = payload.careers || [];
        const grades = payload.grades || [];
        const hasCareers = careers.length > 0;

        careerWrap?.classList.toggle("d-none", !hasCareers);
        if (careerSelect) {
            careerSelect.disabled = !hasCareers;
            fillSelect(careerSelect, hasCareers ? careers : [], hasCareers ? selectedCareer : "", "Todas");
        }

        if (gradeSelect) {
            gradeSelect.disabled = !levelName || grades.length === 0;
            fillSelect(gradeSelect, grades, gradeSelect.value, "Todos");
        }
    };

    const table = new DataTable(tableEl, {
        language: {
            search: "Buscar:",
            lengthMenu: "Mostrar _MENU_ registros",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            infoEmpty: "Sin registros",
            zeroRecords: "No se encontraron estudiantes",
            emptyTable: "No hay estudiantes registrados",
            paginate: {
                first: "Primero",
                last: "Ultimo",
                next: "Siguiente",
                previous: "Anterior"
            }
        },
        pageLength: 10,
        responsive: true,
        dom: "rt<\\"row align-items-center mt-3\\"<\\"col-md-6\\"i><\\"col-md-6 d-flex justify-content-md-end\\"p>>",
        columnDefs: [
            { orderable: false, targets: [0, 7] }
        ]
    });

    const studentFilter = (settings, data, dataIndex) => {
        if (settings.nTable !== tableEl) return true;
        const row = settings.aoData[dataIndex]?.nTr;
        if (!row) return true;

        const values = {
            level: levelSelect?.value || "",
            career: careerSelect && !careerSelect.disabled ? careerSelect.value : "",
            grade: gradeSelect && !gradeSelect.disabled ? gradeSelect.value : "",
            section: sectionSelect?.value || "",
            cycle: cycleSelect?.value || "",
            status: statusSelect?.value || ""
        };

        return (!values.level || row.dataset.level === values.level)
            && (!values.career || row.dataset.career === values.career)
            && (!values.grade || row.dataset.grade === values.grade)
            && (!values.section || row.dataset.section === values.section)
            && (!values.cycle || row.dataset.cycle === values.cycle)
            && (!values.status || row.dataset.status === values.status);
    };

    DataTable.ext.search.push(studentFilter);

    const updateSummary = () => {
        const visible = table.rows({ filter: "applied" }).count();
        if (counter) {
            counter.textContent = `${visible} ${visible === 1 ? "estudiante" : "estudiantes"}`;
        }
        if (routeLabel) {
            const parts = [
                levelSelect?.value || "",
                careerSelect && !careerSelect.disabled ? careerSelect.value : "",
                gradeSelect && !gradeSelect.disabled ? gradeSelect.value : "",
                sectionSelect?.value ? "Seccion " + sectionSelect.value : "",
                cycleSelect?.value ? "Ciclo " + cycleSelect.value : ""
            ].filter(Boolean);
            routeLabel.textContent = parts.length ? parts.join(" / ") : "Todos los estudiantes registrados";
        }
    };

    const redraw = () => {
        table.draw();
        updateSummary();
    };

    searchInput?.addEventListener("input", () => {
        table.search(searchInput.value).draw();
        updateSummary();
    });

    [gradeSelect, sectionSelect, cycleSelect, statusSelect].forEach((select) => select?.addEventListener("change", redraw));

    levelSelect?.addEventListener("change", async () => {
        if (careerSelect) careerSelect.value = "";
        if (gradeSelect) gradeSelect.value = "";
        await loadAcademicOptions();
        redraw();
    });

    careerSelect?.addEventListener("change", async () => {
        await loadAcademicOptions();
        redraw();
    });

    clearButton?.addEventListener("click", async () => {
        if (searchInput) searchInput.value = "";
        [levelSelect, careerSelect, gradeSelect, sectionSelect, cycleSelect, statusSelect].forEach((select) => {
            if (select) select.value = "";
        });
        table.search("");
        await loadAcademicOptions();
        redraw();
    });

    loadAcademicOptions().then(updateSummary);
});
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
