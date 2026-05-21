<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);
ensure_academic_schema($conn);

$pageTitle = 'Gestionar docentes';
$academicCatalog = academic_catalog_from_db($conn);

function admin_ensure_teacher_schema(mysqli $conn): void
{
    ensure_db_column($conn, 'docentes', 'nombres', 'VARCHAR(80) NULL AFTER `usuario_id`');
    ensure_db_column($conn, 'docentes', 'apellidos', 'VARCHAR(80) NULL AFTER `nombres`');
    ensure_db_column($conn, 'docentes', 'fotografia', 'VARCHAR(255) NULL AFTER `apellidos`');
    ensure_db_column($conn, 'docentes', 'dpi', 'VARCHAR(25) NULL AFTER `nombre_completo`');
    ensure_db_column($conn, 'docentes', 'direccion', 'VARCHAR(255) NULL AFTER `telefono`');
    ensure_db_index($conn, 'docentes', 'idx_docentes_dpi', '(`dpi`)');

    $conn->query("UPDATE docentes SET nombres = nombre_completo WHERE (nombres IS NULL OR nombres = '') AND (apellidos IS NULL OR apellidos = '')");
}

function admin_teacher_photo_url(?string $path): ?string
{
    $path = trim((string) $path);
    return $path !== '' ? url($path) : null;
}

function admin_teacher_avatar(array $teacher, string $className = 'student-avatar teacher-avatar'): string
{
    $photoUrl = admin_teacher_photo_url($teacher['fotografia'] ?? null);
    $name = (string) ($teacher['nombre_completo'] ?? '');

    if ($photoUrl) {
        return '<span class="' . h($className) . ' has-photo"><img src="' . h($photoUrl) . '" alt="Foto de ' . h($name) . '"></span>';
    }

    return '<span class="' . h($className) . '">' . h(student_initials($name)) . '</span>';
}

function admin_delete_teacher_photo(?string $path): void
{
    $path = trim((string) $path);
    if ($path === '') {
        return;
    }

    $baseDir = realpath(__DIR__ . '/../assets/uploads/docentes');
    $target = realpath(__DIR__ . '/../' . $path);

    if ($baseDir && $target && str_starts_with($target, $baseDir) && is_file($target)) {
        @unlink($target);
    }
}

function admin_upload_teacher_photo(int $teacherId, ?string $currentPath = null): ?string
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

    $uploadDir = __DIR__ . '/../assets/uploads/docentes';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
        throw new RuntimeException('No se pudo preparar la carpeta de fotografias.');
    }

    $filename = 'docente-' . $teacherId . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $target = $uploadDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('No se pudo guardar la fotografia.');
    }

    admin_delete_teacher_photo($currentPath);
    return 'assets/uploads/docentes/' . $filename;
}

function admin_validate_teacher_uniques(mysqli $conn, string $correo, string $usuario, string $dpi, int $teacherId = 0, int $usuarioId = 0): void
{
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

    if ($dpi !== '') {
        $existingDpi = db_one(
            $conn,
            'SELECT id FROM docentes WHERE dpi = ? AND id <> ? LIMIT 1',
            'si',
            [$dpi, $teacherId]
        );
        if ($existingDpi) {
            throw new RuntimeException('El DPI ya esta registrado en otro docente.');
        }
    }
}

function admin_valid_course_ids(mysqli $conn, array $courseIds): array
{
    $courseIds = array_values(array_unique(array_filter(array_map('intval', $courseIds), static fn($id): bool => $id > 0)));
    if (!$courseIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($courseIds), '?'));
    $rows = db_all(
        $conn,
        "SELECT id FROM cursos WHERE estado = 'activo' AND id IN ({$placeholders})",
        str_repeat('i', count($courseIds)),
        $courseIds
    );

    return array_values(array_map(static fn($row): int => (int) $row['id'], $rows));
}

function admin_sync_teacher_courses(mysqli $conn, int $teacherId, array $courseIds): void
{
    $courseIds = admin_valid_course_ids($conn, $courseIds);

    if (!$courseIds) {
        db_exec($conn, 'UPDATE cursos SET docente_id = NULL WHERE docente_id = ?', 'i', [$teacherId]);
        return;
    }

    $placeholders = implode(',', array_fill(0, count($courseIds), '?'));

    db_exec(
        $conn,
        "UPDATE cursos SET docente_id = NULL WHERE docente_id = ? AND id NOT IN ({$placeholders})",
        'i' . str_repeat('i', count($courseIds)),
        array_merge([$teacherId], $courseIds)
    );

    db_exec(
        $conn,
        "UPDATE cursos SET docente_id = ? WHERE id IN ({$placeholders})",
        'i' . str_repeat('i', count($courseIds)),
        array_merge([$teacherId], $courseIds)
    );

    foreach ($courseIds as $courseId) {
        sync_course_enrollments($conn, $courseId);
    }
}

function admin_course_route_label(array $course): string
{
    $career = academic_career_display($course['nivel_escolar'] ?? '', $course['carrera'] ?? '');
    return trim(($course['nivel_escolar'] ?? '') . ' / ' . $career . ' / ' . ($course['grado'] ?? '') . ' ' . ($course['seccion'] ?? ''));
}

admin_ensure_teacher_schema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        $conn->begin_transaction();

        if ($action === 'create' || $action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $nombres = trim($_POST['nombres'] ?? '');
            $apellidos = trim($_POST['apellidos'] ?? '');
            $nombre = trim($nombres . ' ' . $apellidos);
            $dpi = trim($_POST['dpi'] ?? '');
            $correo = trim($_POST['correo'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            $especialidad = trim($_POST['especialidad'] ?? '');
            $usuarioLogin = trim($_POST['usuario'] ?? '');
            $estado = in_array($_POST['estado'] ?? 'activo', ['activo', 'inactivo'], true) ? $_POST['estado'] : 'activo';
            $courseIds = $_POST['curso_ids'] ?? [];

            if (!is_array($courseIds)) {
                $courseIds = [];
            }

            if ($nombres === '' || $apellidos === '' || $correo === '' || $usuarioLogin === '') {
                throw new RuntimeException('Nombres, apellidos, correo y usuario son obligatorios.');
            }

            if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Ingresa un correo electronico valido.');
            }

            if ($dpi !== '' && !preg_match('/^[0-9 -]{4,25}$/', $dpi)) {
                throw new RuntimeException('El DPI solo debe contener numeros, espacios o guiones.');
            }

            if ($action === 'create') {
                admin_validate_teacher_uniques($conn, $correo, $usuarioLogin, $dpi);

                $password = $_POST['password'] ?? '';
                if (strlen($password) < 6) {
                    throw new RuntimeException('La contrasena debe tener al menos 6 caracteres.');
                }

                $hash = password_hash($password, PASSWORD_BCRYPT);
                db_exec(
                    $conn,
                    'INSERT INTO usuarios (nombre_completo, correo, usuario, password, rol, estado) VALUES (?, ?, ?, ?, "docente", ?)',
                    'sssss',
                    [$nombre, $correo, $usuarioLogin, $hash, $estado]
                );
                $usuarioId = $conn->insert_id;

                db_exec(
                    $conn,
                    'INSERT INTO docentes (usuario_id, nombres, apellidos, fotografia, nombre_completo, dpi, direccion, especialidad, telefono, correo, estado)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    'i' . str_repeat('s', 10),
                    [$usuarioId, $nombres, $apellidos, null, $nombre, $dpi, $direccion, $especialidad, $telefono, $correo, $estado]
                );
                $teacherId = $conn->insert_id;
                $photoPath = admin_upload_teacher_photo($teacherId);
                if ($photoPath !== null) {
                    db_exec($conn, 'UPDATE docentes SET fotografia = ? WHERE id = ?', 'si', [$photoPath, $teacherId]);
                }

                admin_sync_teacher_courses($conn, $teacherId, $courseIds);
                set_flash('success', 'Docente creado y cursos asignados correctamente.');
            } else {
                $docente = db_one($conn, 'SELECT usuario_id, fotografia FROM docentes WHERE id = ?', 'i', [$id]);
                if (!$docente) {
                    throw new RuntimeException('Docente no encontrado.');
                }

                $usuarioId = (int) $docente['usuario_id'];
                admin_validate_teacher_uniques($conn, $correo, $usuarioLogin, $dpi, $id, $usuarioId);
                db_exec($conn, 'UPDATE usuarios SET nombre_completo = ?, correo = ?, usuario = ?, estado = ? WHERE id = ?', 'ssssi', [$nombre, $correo, $usuarioLogin, $estado, $usuarioId]);

                if (!empty($_POST['password'])) {
                    if (strlen($_POST['password']) < 6) {
                        throw new RuntimeException('La contrasena debe tener al menos 6 caracteres.');
                    }
                    $hash = password_hash($_POST['password'], PASSWORD_BCRYPT);
                    db_exec($conn, 'UPDATE usuarios SET password = ? WHERE id = ?', 'si', [$hash, $usuarioId]);
                }

                $photoPath = $docente['fotografia'] ?? null;
                if (!empty($_POST['remove_fotografia'])) {
                    admin_delete_teacher_photo($photoPath);
                    $photoPath = null;
                }
                $photoPath = admin_upload_teacher_photo($id, $photoPath);

                db_exec(
                    $conn,
                    'UPDATE docentes
                     SET nombres = ?, apellidos = ?, fotografia = ?, nombre_completo = ?, dpi = ?, direccion = ?, especialidad = ?, telefono = ?, correo = ?, estado = ?
                     WHERE id = ?',
                    str_repeat('s', 10) . 'i',
                    [$nombres, $apellidos, $photoPath, $nombre, $dpi, $direccion, $especialidad, $telefono, $correo, $estado, $id]
                );

                admin_sync_teacher_courses($conn, $id, $courseIds);
                set_flash('success', 'Docente actualizado y asignaciones sincronizadas.');
            }
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $docente = db_one($conn, 'SELECT usuario_id, fotografia FROM docentes WHERE id = ?', 'i', [$id]);
            if ($docente) {
                db_exec($conn, 'UPDATE cursos SET docente_id = NULL WHERE docente_id = ?', 'i', [$id]);
                db_exec($conn, 'DELETE FROM usuarios WHERE id = ?', 'i', [(int) $docente['usuario_id']]);
                admin_delete_teacher_photo($docente['fotografia'] ?? null);
            }
            set_flash('success', 'Docente eliminado correctamente. Sus cursos quedaron sin docente.');
        }

        if ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            $docente = db_one($conn, 'SELECT usuario_id, estado FROM docentes WHERE id = ?', 'i', [$id]);
            if ($docente) {
                $newState = $docente['estado'] === 'activo' ? 'inactivo' : 'activo';
                db_exec($conn, 'UPDATE docentes SET estado = ? WHERE id = ?', 'si', [$newState, $id]);
                db_exec($conn, 'UPDATE usuarios SET estado = ? WHERE id = ?', 'si', [$newState, (int) $docente['usuario_id']]);
            }
            set_flash('success', 'Estado actualizado.');
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        set_flash('danger', 'No se pudo completar la accion: ' . $e->getMessage());
    }

    redirect('admin/docentes.php');
}

$availableCourses = db_all(
    $conn,
    "SELECT c.id, c.docente_id, c.nombre_curso, c.horario, c.nivel_escolar, c.carrera, c.grado, c.seccion, c.ciclo_escolar,
            d.nombre_completo AS docente_actual,
            COALESCE(i.total, 0) AS inscritos
     FROM cursos c
     LEFT JOIN docentes d ON d.id = c.docente_id
     LEFT JOIN (
        SELECT curso_id, COUNT(*) AS total
        FROM inscripciones
        WHERE estado = 'activo'
        GROUP BY curso_id
     ) i ON i.curso_id = c.id
     WHERE c.estado = 'activo'
     ORDER BY c.ciclo_escolar DESC, c.nivel_escolar, c.carrera, c.grado, c.seccion, c.nombre_curso"
);

$teacherAssignedCourseIds = [];
$teacherCourses = [];
foreach ($availableCourses as $course) {
    $teacherId = (int) ($course['docente_id'] ?? 0);
    if ($teacherId > 0) {
        $teacherAssignedCourseIds[$teacherId][] = (int) $course['id'];
        $teacherCourses[$teacherId][] = $course;
    }
}

$docentes = db_all(
    $conn,
    "SELECT d.*, u.usuario, u.id AS usuario_id,
            COALESCE(c.cursos_asignados, 0) AS cursos_asignados,
            COALESCE(c.estudiantes_asignados, 0) AS estudiantes_asignados,
            COALESCE(c.niveles_filter, '') AS niveles_filter,
            COALESCE(c.carreras_filter, '') AS carreras_filter,
            COALESCE(c.grados_filter, '') AS grados_filter,
            COALESCE(c.secciones_filter, '') AS secciones_filter
     FROM docentes d
     INNER JOIN usuarios u ON u.id = d.usuario_id
     LEFT JOIN (
        SELECT c.docente_id,
               COUNT(DISTINCT c.id) AS cursos_asignados,
               COUNT(DISTINCT i.estudiante_id) AS estudiantes_asignados,
               GROUP_CONCAT(DISTINCT c.nivel_escolar ORDER BY c.nivel_escolar SEPARATOR '|') AS niveles_filter,
               GROUP_CONCAT(DISTINCT c.carrera ORDER BY c.carrera SEPARATOR '|') AS carreras_filter,
               GROUP_CONCAT(DISTINCT c.grado ORDER BY c.grado SEPARATOR '|') AS grados_filter,
               GROUP_CONCAT(DISTINCT c.seccion ORDER BY c.seccion SEPARATOR '|') AS secciones_filter
        FROM cursos c
        LEFT JOIN inscripciones i ON i.curso_id = c.id AND i.estado = 'activo'
        WHERE c.docente_id IS NOT NULL AND c.estado = 'activo'
        GROUP BY c.docente_id
     ) c ON c.docente_id = d.id
     ORDER BY d.estado, d.nombre_completo"
);

$totalTeachers = count($docentes);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="teacher-admin-page">
    <section class="panel">
        <div class="panel-title">
            <div>
                <span class="academic-kicker">Gestion academica</span>
                <h2>Docentes</h2>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#teacherCreateModal">
                <i class="fa-solid fa-user-plus me-2"></i>Nuevo docente
            </button>
        </div>

        <div class="academic-filter-panel teacher-filter-panel mb-3">
            <div class="academic-filter-grid teacher-admin-filter-grid">
                <label class="academic-filter-field teacher-search-field">
                    <span>Busqueda</span>
                    <input class="form-control" id="teacherLiveSearch" type="search" placeholder="Buscar por nombre, correo, especialidad o curso">
                </label>
                <label class="academic-filter-field">
                    <span>Nivel</span>
                    <select class="form-select" id="teacherFilterLevel">
                        <option value="">Todos</option>
                    </select>
                </label>
                <label class="academic-filter-field" id="teacherFilterCareerWrap">
                    <span>Carrera</span>
                    <select class="form-select" id="teacherFilterCareer" disabled>
                        <option value="">Todas</option>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Grado</span>
                    <select class="form-select" id="teacherFilterGrade" disabled>
                        <option value="">Todos</option>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Seccion</span>
                    <select class="form-select" id="teacherFilterSection">
                        <option value="">Todas</option>
                        <?php foreach ($academicCatalog['sections'] as $sectionName): ?>
                            <option value="<?= h($sectionName) ?>"><?= h($sectionName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="academic-filter-field">
                    <span>Estado</span>
                    <select class="form-select" id="teacherFilterStatus">
                        <option value="">Todos</option>
                        <option value="activo">Activos</option>
                        <option value="inactivo">Inactivos</option>
                    </select>
                </label>
                <div class="academic-filter-actions">
                    <button class="btn btn-outline-secondary w-100" type="button" id="teacherFilterClear">
                        <i class="fa-solid fa-rotate-left me-2"></i>Limpiar
                    </button>
                </div>
            </div>
            <div class="academic-route" id="teacherRouteLabel">Todos los docentes registrados</div>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
            <span class="academic-counter" id="teacherCounter"><?= $totalTeachers ?> <?= $totalTeachers === 1 ? 'docente' : 'docentes' ?></span>
            <span class="student-sync-note"><i class="fa-solid fa-link"></i> Las asignaciones se conectan automaticamente con cursos, rutas y estudiantes.</span>
        </div>

        <div class="table-responsive teacher-table-wrap">
            <table class="table table-hover align-middle" id="teachersTable">
                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Docente</th>
                        <th>Especialidad</th>
                        <th>Cursos asignados</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($docentes as $docente): ?>
                        <?php
                        $teacherId = (int) $docente['id'];
                        $assignedCourses = $teacherCourses[$teacherId] ?? [];
                        $routeLabels = [];
                        foreach ($assignedCourses as $course) {
                            $routeLabels[admin_course_route_label($course)] = true;
                        }
                        $routeLabels = array_keys($routeLabels);
                        ?>
                        <tr
                            data-levels="<?= h($docente['niveles_filter'] ?? '') ?>"
                            data-careers="<?= h($docente['carreras_filter'] ?? '') ?>"
                            data-grades="<?= h($docente['grados_filter'] ?? '') ?>"
                            data-sections="<?= h($docente['secciones_filter'] ?? '') ?>"
                            data-status="<?= h($docente['estado']) ?>"
                        >
                            <td><?= admin_teacher_avatar($docente) ?></td>
                            <td>
                                <strong><?= h($docente['nombre_completo']) ?></strong>
                                <small class="d-block text-muted"><?= h($docente['correo']) ?></small>
                                <small class="d-block text-muted"><?= h($docente['telefono'] ?: 'Telefono pendiente') ?></small>
                            </td>
                            <td>
                                <strong><?= h($docente['especialidad'] ?: 'Sin especialidad') ?></strong>
                                <small class="d-block text-muted"><?= h($docente['dpi'] ?: 'DPI no registrado') ?></small>
                            </td>
                            <td>
                                <div class="teacher-course-summary">
                                    <strong><?= (int) $docente['cursos_asignados'] ?> <?= (int) $docente['cursos_asignados'] === 1 ? 'curso' : 'cursos' ?></strong>
                                    <small><?= (int) $docente['estudiantes_asignados'] ?> <?= (int) $docente['estudiantes_asignados'] === 1 ? 'estudiante' : 'estudiantes' ?></small>
                                </div>
                                <?php if ($routeLabels): ?>
                                    <div class="teacher-route-chips">
                                        <?php foreach (array_slice($routeLabels, 0, 2) as $routeLabel): ?>
                                            <span><?= h($routeLabel) ?></span>
                                        <?php endforeach; ?>
                                        <?php if (count($routeLabels) > 2): ?>
                                            <span>+<?= count($routeLabels) - 2 ?> rutas</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <small class="text-muted">Sin cursos asignados</small>
                                <?php endif; ?>
                            </td>
                            <td><?= badge_estado($docente['estado']) ?></td>
                            <td>
                                <div class="action-cell">
                                    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#teacherProfileModal<?= $teacherId ?>" title="Ver perfil" aria-label="Ver perfil">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-info" type="button" data-bs-toggle="modal" data-bs-target="#teacherCoursesModal<?= $teacherId ?>" title="Ver cursos asignados" aria-label="Ver cursos asignados">
                                        <i class="fa-solid fa-book-open"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#teacherEditModal<?= $teacherId ?>" title="Editar" aria-label="Editar">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= $teacherId ?>">
                                        <button class="btn btn-sm btn-outline-secondary" type="submit" title="Activar o desactivar" aria-label="Activar o desactivar">
                                            <i class="fa-solid fa-power-off"></i>
                                        </button>
                                    </form>
                                    <form method="post" data-confirm-delete="Se eliminara el docente y su usuario. Los cursos quedaran sin docente.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $teacherId ?>">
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

<div class="modal fade" id="teacherCreateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <form method="post" enctype="multipart/form-data" class="modal-content needs-validation" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Nuevo docente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <?php
                $teacherForm = null;
                $assignedCourseIds = [];
                include __DIR__ . '/partials/teacher_form.php';
                ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar docente</button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($docentes as $teacherForm): ?>
    <?php
    $teacherId = (int) $teacherForm['id'];
    $assignedCourses = $teacherCourses[$teacherId] ?? [];
    $assignedCourseIds = $teacherAssignedCourseIds[$teacherId] ?? [];
    ?>
    <div class="modal fade" id="teacherEditModal<?= $teacherId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <form method="post" enctype="multipart/form-data" class="modal-content needs-validation" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $teacherId ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Editar docente</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?php include __DIR__ . '/partials/teacher_form.php'; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Actualizar docente</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="teacherProfileModal<?= $teacherId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Perfil docente</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="student-profile-head">
                        <?= admin_teacher_avatar($teacherForm, 'student-avatar profile-avatar teacher-avatar') ?>
                        <div>
                            <span class="academic-kicker">Docente PREU</span>
                            <h2><?= h($teacherForm['nombre_completo']) ?></h2>
                            <p><?= h($teacherForm['especialidad'] ?: 'Sin especialidad') ?> &middot; <?= (int) $teacherForm['cursos_asignados'] ?> cursos asignados</p>
                        </div>
                        <?= badge_estado($teacherForm['estado']) ?>
                    </div>

                    <div class="student-profile-grid mb-3">
                        <div class="student-info-card">
                            <span>Cursos</span>
                            <strong><?= (int) $teacherForm['cursos_asignados'] ?></strong>
                        </div>
                        <div class="student-info-card">
                            <span>Estudiantes</span>
                            <strong><?= (int) $teacherForm['estudiantes_asignados'] ?></strong>
                        </div>
                        <div class="student-info-card">
                            <span>Usuario</span>
                            <strong><?= h($teacherForm['usuario']) ?></strong>
                        </div>
                        <div class="student-info-card">
                            <span>Estado</span>
                            <strong><?= h(ucfirst($teacherForm['estado'])) ?></strong>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-lg-5">
                            <section class="student-detail-box">
                                <h3>Informacion personal</h3>
                                <dl class="row">
                                    <dt class="col-sm-4">DPI</dt>
                                    <dd class="col-sm-8"><?= h($teacherForm['dpi'] ?: 'No registrado') ?></dd>
                                    <dt class="col-sm-4">Correo</dt>
                                    <dd class="col-sm-8"><?= h($teacherForm['correo']) ?></dd>
                                    <dt class="col-sm-4">Telefono</dt>
                                    <dd class="col-sm-8"><?= h($teacherForm['telefono'] ?: 'Pendiente') ?></dd>
                                    <dt class="col-sm-4">Direccion</dt>
                                    <dd class="col-sm-8"><?= h($teacherForm['direccion'] ?: 'Pendiente') ?></dd>
                                </dl>
                            </section>
                        </div>
                        <div class="col-12 col-lg-7">
                            <section class="student-detail-box">
                                <h3>Cursos asignados</h3>
                                <?php if ($assignedCourses): ?>
                                    <div class="teacher-course-list compact">
                                        <?php foreach ($assignedCourses as $course): ?>
                                            <article>
                                                <div>
                                                    <strong><?= h($course['nombre_curso']) ?></strong>
                                                    <small><?= h(admin_course_route_label($course)) ?> &middot; Ciclo <?= h($course['ciclo_escolar']) ?></small>
                                                </div>
                                                <span><?= (int) $course['inscritos'] ?></span>
                                            </article>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="empty-state">Este docente aun no tiene cursos asignados.</div>
                                <?php endif; ?>
                            </section>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary" data-bs-target="#teacherEditModal<?= $teacherId ?>" data-bs-toggle="modal">
                        <i class="fa-solid fa-pen me-2"></i>Editar docente
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="teacherCoursesModal<?= $teacherId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Cursos asignados: <?= h($teacherForm['nombre_completo']) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?php if ($assignedCourses): ?>
                        <div class="course-card-grid">
                            <?php foreach ($assignedCourses as $course): ?>
                                <article class="course-card">
                                    <div class="course-card-top">
                                        <span class="course-icon" aria-hidden="true"><i class="fa-solid fa-book-open"></i></span>
                                        <span class="course-cycle">Ciclo <?= h($course['ciclo_escolar']) ?></span>
                                    </div>
                                    <h3><?= h($course['nombre_curso']) ?></h3>
                                    <div class="course-meta-list">
                                        <span><i class="fa-solid fa-graduation-cap"></i><?= h(academic_career_display($course['nivel_escolar'], $course['carrera'])) ?></span>
                                        <span><i class="fa-solid fa-layer-group"></i><?= h($course['grado']) ?> <?= h($course['seccion']) ?></span>
                                        <span><i class="fa-solid fa-users"></i><?= (int) $course['inscritos'] ?> estudiantes</span>
                                        <span><i class="fa-solid fa-clock"></i><?= h($course['horario'] ?: 'Horario pendiente') ?></span>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">No hay cursos asignados a este docente.</div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary" data-bs-target="#teacherEditModal<?= $teacherId ?>" data-bs-toggle="modal">
                        <i class="fa-solid fa-link me-2"></i>Editar asignaciones
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php
$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", () => {
    const tableEl = document.getElementById("teachersTable");
    const searchInput = document.getElementById("teacherLiveSearch");
    const levelSelect = document.getElementById("teacherFilterLevel");
    const careerSelect = document.getElementById("teacherFilterCareer");
    const careerWrap = document.getElementById("teacherFilterCareerWrap");
    const gradeSelect = document.getElementById("teacherFilterGrade");
    const sectionSelect = document.getElementById("teacherFilterSection");
    const statusSelect = document.getElementById("teacherFilterStatus");
    const clearButton = document.getElementById("teacherFilterClear");
    const counter = document.getElementById("teacherCounter");
    const routeLabel = document.getElementById("teacherRouteLabel");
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

    const syncAcademicFilters = () => {
        const levelName = levelSelect?.value || "";
        const level = catalog.levels?.[levelName] || {};
        const careers = Object.keys(level.careers || {});
        const grades = level.grades || [];

        if (careerSelect) {
            const selectedCareer = careerSelect.value;
            const hasCareers = careers.length > 0;
            careerWrap?.classList.toggle("d-none", !hasCareers);
            careerSelect.disabled = !hasCareers;
            fillSelect(careerSelect, hasCareers ? careers : [], hasCareers ? selectedCareer : "", "Todas");
        }

        if (gradeSelect) {
            const selectedGrade = gradeSelect.value;
            gradeSelect.disabled = !levelName || grades.length === 0;
            fillSelect(gradeSelect, grades, selectedGrade, "Todos");
        }
    };

    fillSelect(levelSelect, levels, "", "Todos");
    syncAcademicFilters();

    if (tableEl && window.DataTable) {
        const table = new DataTable(tableEl, {
            language: {
                search: "Buscar:",
                lengthMenu: "Mostrar _MENU_ registros",
                info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
                infoEmpty: "Sin registros",
                zeroRecords: "No se encontraron docentes",
                emptyTable: "No hay docentes registrados",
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
                { orderable: false, targets: [0, 5] }
            ]
        });

        const containsValue = (datasetValue, selectedValue) => {
            if (!selectedValue) return true;
            return (datasetValue || "").split("|").filter(Boolean).includes(selectedValue);
        };

        const teacherFilter = (settings, data, dataIndex) => {
            if (settings.nTable !== tableEl) return true;
            const row = settings.aoData[dataIndex]?.nTr;
            if (!row) return true;

            return containsValue(row.dataset.levels, levelSelect?.value || "")
                && containsValue(row.dataset.careers, careerSelect && !careerSelect.disabled ? careerSelect.value : "")
                && containsValue(row.dataset.grades, gradeSelect && !gradeSelect.disabled ? gradeSelect.value : "")
                && containsValue(row.dataset.sections, sectionSelect?.value || "")
                && (!statusSelect?.value || row.dataset.status === statusSelect.value);
        };

        DataTable.ext.search.push(teacherFilter);

        const updateSummary = () => {
            const visible = table.rows({ filter: "applied" }).count();
            if (counter) {
                counter.textContent = `${visible} ${visible === 1 ? "docente" : "docentes"}`;
            }
            if (routeLabel) {
                const parts = [
                    levelSelect?.value || "",
                    careerSelect && !careerSelect.disabled ? careerSelect.value : "",
                    gradeSelect && !gradeSelect.disabled ? gradeSelect.value : "",
                    sectionSelect?.value ? "Seccion " + sectionSelect.value : ""
                ].filter(Boolean);
                routeLabel.textContent = parts.length ? parts.join(" / ") : "Todos los docentes registrados";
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

        levelSelect?.addEventListener("change", () => {
            if (careerSelect) careerSelect.value = "";
            if (gradeSelect) gradeSelect.value = "";
            syncAcademicFilters();
            redraw();
        });

        [careerSelect, gradeSelect, sectionSelect, statusSelect].forEach((select) => select?.addEventListener("change", redraw));

        clearButton?.addEventListener("click", () => {
            if (searchInput) searchInput.value = "";
            [levelSelect, careerSelect, gradeSelect, sectionSelect, statusSelect].forEach((select) => {
                if (select) select.value = "";
            });
            table.search("");
            syncAcademicFilters();
            redraw();
        });

        updateSummary();
    }

    document.querySelectorAll("[data-teacher-assignment-box]").forEach((box) => {
        const input = box.querySelector("[data-teacher-course-search]");
        const options = Array.from(box.querySelectorAll("[data-teacher-course-option]"));
        const empty = box.querySelector("[data-teacher-course-empty]");

        const applyCourseSearch = () => {
            const query = (input?.value || "").toLowerCase().trim();
            let visible = 0;
            options.forEach((option) => {
                const matches = query === "" || option.innerText.toLowerCase().includes(query);
                option.hidden = !matches;
                if (matches) visible++;
            });
            if (empty) {
                empty.hidden = visible > 0;
            }
        };

        input?.addEventListener("input", applyCourseSearch);
        applyCourseSearch();
    });
});
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
