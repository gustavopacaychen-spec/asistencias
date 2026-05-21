<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/conexion.php';
require_login(['admin']);
ensure_academic_schema($conn);

$pageTitle = 'Catalogo academico';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';

    try {
        $conn->begin_transaction();

        if ($action === 'create_level') {
            $nombre = trim($_POST['nombre'] ?? '');
            $orden = max(0, (int) ($_POST['orden'] ?? 0));

            if ($nombre === '') {
                throw new RuntimeException('Nombre de nivel es obligatorio.');
            }

            db_exec(
                $conn,
                'INSERT INTO niveles_escolares (nombre, orden, estado) VALUES (?, ?, "activo") ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
                'si',
                [$nombre, $orden]
            );
            set_flash('success', 'Nivel escolar guardado correctamente.');
        }

        if ($action === 'create_grade') {
            $nivelId = (int) ($_POST['nivel_id'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $orden = max(0, (int) ($_POST['orden'] ?? 0));

            if ($nivelId <= 0 || $nombre === '') {
                throw new RuntimeException('Nivel y grado son obligatorios.');
            }

            db_exec(
                $conn,
                'INSERT INTO grados (nivel_id, nombre, orden, estado)
                 VALUES (?, ?, ?, "activo")
                 ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
                'isi',
                [$nivelId, $nombre, $orden]
            );
            set_flash('success', 'Grado guardado correctamente.');
        }

        if ($action === 'create_career') {
            $nivelId = (int) ($_POST['nivel_id'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $orden = max(0, (int) ($_POST['orden'] ?? 0));

            if ($nivelId <= 0 || $nombre === '') {
                throw new RuntimeException('Nivel y carrera son obligatorios.');
            }

            $level = db_one($conn, 'SELECT nombre FROM niveles_escolares WHERE id = ?', 'i', [$nivelId]);
            if (($level['nombre'] ?? '') === 'Basico') {
                throw new RuntimeException('Basico no usa carreras. Usa grados y secciones.');
            }

            db_exec(
                $conn,
                'INSERT INTO carreras (nivel_id, nombre, orden, estado)
                 VALUES (?, ?, ?, "activo")
                 ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
                'isi',
                [$nivelId, $nombre, $orden]
            );
            set_flash('success', 'Carrera guardada correctamente.');
        }

        if ($action === 'create_section') {
            $nombre = trim($_POST['nombre'] ?? '');
            $orden = max(0, (int) ($_POST['orden'] ?? 0));

            if ($nombre === '') {
                throw new RuntimeException('La seccion es obligatoria.');
            }

            db_exec(
                $conn,
                'INSERT INTO secciones (nombre, orden, estado)
                 VALUES (?, ?, "activo")
                 ON DUPLICATE KEY UPDATE orden = VALUES(orden), estado = "activo"',
                'si',
                [$nombre, $orden]
            );
            set_flash('success', 'Seccion guardada correctamente.');
        }

        if ($action === 'create_subject') {
            $nivelId = (int) ($_POST['nivel_id'] ?? 0);
            $carreraId = $_POST['carrera_id'] !== '' ? (int) $_POST['carrera_id'] : null;
            $nombre = trim($_POST['nombre'] ?? '');
            $orden = max(0, (int) ($_POST['orden'] ?? 0));

            if ($nivelId <= 0 || $nombre === '') {
                throw new RuntimeException('Nivel y curso base son obligatorios.');
            }

            if ($carreraId !== null) {
                $career = db_one($conn, 'SELECT id FROM carreras WHERE id = ? AND nivel_id = ?', 'ii', [$carreraId, $nivelId]);
                if (!$career) {
                    throw new RuntimeException('La carrera seleccionada no pertenece al nivel.');
                }
            }

            if ($carreraId === null) {
                db_exec(
                    $conn,
                    'INSERT INTO materias (nivel_id, carrera_id, nombre, orden, estado)
                     VALUES (?, NULL, ?, ?, "activo")',
                    'isi',
                    [$nivelId, $nombre, $orden]
                );
            } else {
                db_exec(
                    $conn,
                    'INSERT INTO materias (nivel_id, carrera_id, nombre, orden, estado)
                     VALUES (?, ?, ?, ?, "activo")',
                    'iisi',
                    [$nivelId, $carreraId, $nombre, $orden]
                );
            }
            set_flash('success', 'Curso base guardado correctamente.');
        }

        if ($action === 'toggle') {
            $tableMap = [
                'nivel' => 'niveles_escolares',
                'grado' => 'grados',
                'carrera' => 'carreras',
                'seccion' => 'secciones',
                'materia' => 'materias',
            ];
            $type = $_POST['type'] ?? '';
            $table = $tableMap[$type] ?? '';
            $id = (int) ($_POST['id'] ?? 0);

            if (!$table || $id <= 0) {
                throw new RuntimeException('Elemento no valido.');
            }

            $row = db_one($conn, "SELECT estado FROM {$table} WHERE id = ?", 'i', [$id]);
            if ($row) {
                $newState = $row['estado'] === 'activo' ? 'inactivo' : 'activo';
                db_exec($conn, "UPDATE {$table} SET estado = ? WHERE id = ?", 'si', [$newState, $id]);
            }
            set_flash('success', 'Estado actualizado.');
        }

        sync_academic_catalog_relations($conn);
        sync_all_academic_enrollments($conn);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        set_flash('danger', 'No se pudo guardar: ' . $e->getMessage());
    }

    redirect('admin/academico.php');
}

$niveles = db_all($conn, 'SELECT id, nombre FROM niveles_escolares WHERE estado = "activo" ORDER BY orden, nombre');
$nivelesConCarrera = array_values(array_filter($niveles, static fn($nivel): bool => $nivel['nombre'] !== 'Basico'));
$carreras = db_all(
    $conn,
    'SELECT ca.*, n.nombre AS nivel
     FROM carreras ca
     INNER JOIN niveles_escolares n ON n.id = ca.nivel_id
     ORDER BY n.orden, ca.orden, ca.nombre'
);
$grados = db_all(
    $conn,
    'SELECT g.*, n.nombre AS nivel
     FROM grados g
     INNER JOIN niveles_escolares n ON n.id = g.nivel_id
     ORDER BY n.orden, g.orden, g.nombre'
);
$secciones = db_all($conn, 'SELECT * FROM secciones ORDER BY orden, nombre');
$materias = db_all(
    $conn,
    'SELECT m.*, n.nombre AS nivel, ca.nombre AS carrera
     FROM materias m
     INNER JOIN niveles_escolares n ON n.id = m.nivel_id
     LEFT JOIN carreras ca ON ca.id = m.carrera_id
     ORDER BY n.orden, ca.orden, m.orden, m.nombre'
);

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/assets/css/academic_catalog.css">
<div class="academic-page">
    <section class="panel">
        <div class="panel-title d-flex justify-content-between align-items-center">
            <div>
                <span class="academic-kicker">Administracion academica</span>
                <h2>Catálogo académico — Organización</h2>
            </div>
            <nav>
                <ul class="nav nav-pills" id="academicTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-niveles" data-bs-toggle="pill" data-bs-target="#pane-niveles" type="button" role="tab">Niveles</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-grados" data-bs-toggle="pill" data-bs-target="#pane-grados" type="button" role="tab">Grados</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-carreras" data-bs-toggle="pill" data-bs-target="#pane-carreras" type="button" role="tab">Carreras</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-secciones" data-bs-toggle="pill" data-bs-target="#pane-secciones" type="button" role="tab">Secciones</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-cursos" data-bs-toggle="pill" data-bs-target="#pane-cursos" type="button" role="tab">Cursos base</button>
                    </li>
                </ul>
            </nav>
        </div>

        <div class="tab-content mt-4" id="academicTabsContent">
            <div class="tab-pane fade show active" id="pane-niveles" role="tabpanel" aria-labelledby="tab-niveles">
                <?php require __DIR__ . '/partials/catalog_levels_tab.php'; ?>
            </div>
            <div class="tab-pane fade" id="pane-grados" role="tabpanel" aria-labelledby="tab-grados">
                <?php require __DIR__ . '/partials/catalog_grades_tab.php'; ?>
            </div>
            <div class="tab-pane fade" id="pane-carreras" role="tabpanel" aria-labelledby="tab-carreras">
                <?php require __DIR__ . '/partials/catalog_careers_tab.php'; ?>
            </div>
            <div class="tab-pane fade" id="pane-secciones" role="tabpanel" aria-labelledby="tab-secciones">
                <?php require __DIR__ . '/partials/catalog_sections_tab.php'; ?>
            </div>
            <div class="tab-pane fade" id="pane-cursos" role="tabpanel" aria-labelledby="tab-cursos">
                <?php require __DIR__ . '/partials/catalog_subjects_tab.php'; ?>
            </div>
        </div>
    </section>
</div>
<script src="/assets/js/academic_catalog.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
