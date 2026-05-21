<?php
$courseForm = $courseForm ?? null;
$catalog = $academicCatalog ?? academic_catalog_from_db(isset($conn) && $conn instanceof mysqli ? $conn : null);
$selectedLevel = $courseForm['nivel_escolar'] ?? 'Basico';
if (!isset($catalog['levels'][$selectedLevel])) {
    $selectedLevel = 'Basico';
}
$selectedCareer = $courseForm['carrera'] ?? '';
$selectedGrade = $courseForm['grado'] ?? '';
$selectedCourse = $courseForm['nombre_curso'] ?? '';
$selectedLevelData = $catalog['levels'][$selectedLevel];
$hasCareers = !empty($selectedLevelData['careers']);
$gradeOptions = $selectedLevelData['grades'] ?? [];
$careerOptions = $hasCareers ? array_keys($selectedLevelData['careers'] ?? []) : [];
$courseOptions = $hasCareers
    ? (($selectedLevelData['careers'][$selectedCareer] ?? []) ?: reset($selectedLevelData['careers']))
    : ($selectedLevelData['courses'] ?? []);
?>
<div
    class="course-form-layout"
    data-academic-form
    data-academic-context="course"
    data-selected-level="<?= h($selectedLevel) ?>"
    data-selected-career="<?= h($selectedCareer) ?>"
    data-selected-grade="<?= h($selectedGrade) ?>"
    data-selected-course="<?= h($selectedCourse) ?>"
>
    <div class="form-section">
        <div class="form-section-title">
            <i class="fa-solid fa-layer-group"></i>
            <h3>Ruta academica</h3>
        </div>
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <label class="form-label">Nivel escolar</label>
                <select name="nivel_escolar" class="form-select" data-academic-level required>
                    <?php foreach (array_keys($catalog['levels']) as $nivel): ?>
                        <option value="<?= h($nivel) ?>" <?= $selectedLevel === $nivel ? 'selected' : '' ?>>
                            <?= h($nivel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-lg-6 <?= $hasCareers ? '' : 'd-none' ?>" data-academic-career-wrap>
                <label class="form-label">Carrera</label>
                <select name="carrera" class="form-select" data-academic-career <?= $hasCareers ? 'required' : 'disabled' ?>>
                    <option value="">Seleccione carrera</option>
                    <?php foreach ($careerOptions as $careerName): ?>
                        <option value="<?= h($careerName) ?>" <?= $selectedCareer === $careerName ? 'selected' : '' ?>>
                            <?= h($careerName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-lg-4" data-academic-grade-wrap>
                <label class="form-label">Grado</label>
                <select name="grado" class="form-select" data-academic-grade required>
                    <option value="">Seleccione grado</option>
                    <?php foreach ($gradeOptions as $gradeName): ?>
                        <option value="<?= h($gradeName) ?>" <?= $selectedGrade === $gradeName ? 'selected' : '' ?>>
                            <?= h($gradeName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-lg-4">
                <label class="form-label">Seccion</label>
                <select name="seccion" class="form-select">
                    <?php foreach ($catalog['sections'] as $seccion): ?>
                        <option value="<?= h($seccion) ?>" <?= ($courseForm['seccion'] ?? 'A') === $seccion ? 'selected' : '' ?>>
                            <?= h($seccion) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-lg-4">
                <label class="form-label">Ciclo escolar</label>
                <input type="text" name="ciclo_escolar" class="form-control" value="<?= h($courseForm['ciclo_escolar'] ?? date('Y')) ?>" required>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title">
            <i class="fa-solid fa-book-open-reader"></i>
            <h3>Informacion del curso</h3>
        </div>
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <label class="form-label">Nombre curso</label>
                <select name="nombre_curso" class="form-select" data-academic-course required>
                    <option value="">Seleccione curso</option>
                    <?php foreach ($courseOptions as $courseName): ?>
                        <option value="<?= h($courseName) ?>" <?= $selectedCourse === $courseName ? 'selected' : '' ?>>
                            <?= h($courseName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Campo obligatorio.</div>
            </div>
            <div class="col-12 col-lg-6">
                <label class="form-label">Docente asignado</label>
                <select name="docente_id" class="form-select">
                    <option value="">Sin asignar</option>
                    <?php foreach ($docentes as $docente): ?>
                        <option value="<?= (int) $docente['id'] ?>" <?= (int) ($courseForm['docente_id'] ?? 0) === (int) $docente['id'] ? 'selected' : '' ?>>
                            <?= h($docente['nombre_completo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-lg-8">
                <label class="form-label">Horario</label>
                <input type="text" name="horario" class="form-control" value="<?= h($courseForm['horario'] ?? '') ?>" placeholder="Lunes y miercoles 08:00 - 10:00">
            </div>
            <div class="col-12 col-lg-4">
                <label class="form-label">Estado</label>
                <select name="estado" class="form-select">
                    <option value="activo" <?= ($courseForm['estado'] ?? 'activo') === 'activo' ? 'selected' : '' ?>>Activo</option>
                    <option value="inactivo" <?= ($courseForm['estado'] ?? '') === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label">Descripcion</label>
                <textarea name="descripcion" class="form-control" rows="2"><?= h($courseForm['descripcion'] ?? '') ?></textarea>
            </div>
        </div>
    </div>
</div>
