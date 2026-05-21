<?php
$studentForm = $studentForm ?? null;
$isEdit = !empty($studentForm['id']);
$catalog = $academicCatalog ?? academic_catalog_from_db(isset($conn) && $conn instanceof mysqli ? $conn : null);
$selectedLevel = $studentForm['nivel_escolar'] ?? 'Basico';
if (!isset($catalog['levels'][$selectedLevel])) {
    $selectedLevel = 'Basico';
}
$selectedCareer = $studentForm['carrera'] ?? '';
$selectedGrade = $studentForm['grado'] ?? '';
$selectedLevelData = $catalog['levels'][$selectedLevel];
$hasCareers = !empty($selectedLevelData['careers']);
$gradeOptions = $selectedLevelData['grades'] ?? [];
$careerOptions = $hasCareers ? array_keys($selectedLevelData['careers'] ?? []) : [];
$studentName = trim((string) ($studentForm['nombre_completo'] ?? ''));
$studentNombres = trim((string) ($studentForm['nombres'] ?? ''));
$studentApellidos = trim((string) ($studentForm['apellidos'] ?? ''));
if ($studentNombres === '' && $studentApellidos === '' && $studentName !== '') {
    $studentNombres = $studentName;
}
$studentCarne = $studentForm['carne'] ?? ($isEdit ? student_code((int) $studentForm['id']) : '');
$photoUrl = function_exists('admin_student_photo_url') ? admin_student_photo_url($studentForm['fotografia'] ?? null) : null;
?>
<div
    class="student-form-layout"
    data-academic-form
    data-academic-context="student"
    data-selected-level="<?= h($selectedLevel) ?>"
    data-selected-career="<?= h($selectedCareer) ?>"
    data-selected-grade="<?= h($selectedGrade) ?>"
>
    <aside class="student-photo-panel">
        <div class="student-photo-preview">
            <?php if ($photoUrl): ?>
                <img src="<?= h($photoUrl) ?>" alt="Fotografia actual">
            <?php else: ?>
                <i class="fa-solid fa-user-graduate"></i>
            <?php endif; ?>
        </div>
        <label class="form-label">Fotografia opcional</label>
        <input class="form-control" type="file" name="fotografia" accept="image/jpeg,image/png,image/webp">
        <small>JPG, PNG o WEBP. Maximo 2 MB.</small>
        <?php if ($isEdit && $photoUrl): ?>
            <label class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="remove_fotografia" value="1">
                <span class="form-check-label">Quitar fotografia actual</span>
            </label>
        <?php endif; ?>
    </aside>

    <div class="student-form-sections">
        <section class="form-section">
            <div class="form-section-title">
                <i class="fa-solid fa-id-card"></i>
                <h3>Identidad</h3>
            </div>
            <div class="row g-3">
                <div class="col-12 col-lg-6">
                    <label class="form-label">Nombres</label>
                    <input type="text" name="nombres" class="form-control" value="<?= h($studentNombres) ?>" required>
                    <div class="invalid-feedback">Campo obligatorio.</div>
                </div>
                <div class="col-12 col-lg-6">
                    <label class="form-label">Apellidos</label>
                    <input type="text" name="apellidos" class="form-control" value="<?= h($studentApellidos) ?>" required>
                    <div class="invalid-feedback">Campo obligatorio.</div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Carne</label>
                    <input type="text" name="carne" class="form-control" value="<?= h($studentCarne) ?>" required>
                    <div class="invalid-feedback">Carne obligatorio.</div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">DPI opcional</label>
                    <input type="text" name="dpi" class="form-control" value="<?= h($studentForm['dpi'] ?? '') ?>" inputmode="numeric">
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Fecha de nacimiento</label>
                    <input type="date" name="fecha_nacimiento" class="form-control" value="<?= h($studentForm['fecha_nacimiento'] ?? '') ?>">
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Genero</label>
                    <select name="genero" class="form-select">
                        <?php foreach (['Masculino', 'Femenino', 'Otro'] as $gender): ?>
                            <option value="<?= h($gender) ?>" <?= ($studentForm['genero'] ?? 'Otro') === $gender ? 'selected' : '' ?>><?= h($gender) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Correo electronico</label>
                    <input type="email" name="correo" class="form-control" value="<?= h($studentForm['correo'] ?? '') ?>" required>
                    <div class="invalid-feedback">Correo obligatorio.</div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Telefono</label>
                    <input type="text" name="telefono" class="form-control" value="<?= h($studentForm['telefono'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Direccion</label>
                    <input type="text" name="direccion" class="form-control" value="<?= h($studentForm['direccion'] ?? '') ?>">
                </div>
            </div>
        </section>

        <section class="form-section">
            <div class="form-section-title">
                <i class="fa-solid fa-layer-group"></i>
                <h3>Ruta academica</h3>
            </div>
            <div class="row g-3">
                <div class="col-12 col-lg-4">
                    <label class="form-label">Nivel escolar</label>
                    <select name="nivel_escolar" class="form-select" data-academic-level required>
                        <?php foreach (array_keys($catalog['levels']) as $nivel): ?>
                            <option value="<?= h($nivel) ?>" <?= $selectedLevel === $nivel ? 'selected' : '' ?>>
                                <?= h($nivel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-lg-4 <?= $hasCareers ? '' : 'd-none' ?>" data-academic-career-wrap>
                    <label class="form-label">Carrera</label>
                    <select name="carrera" class="form-select" data-academic-career <?= $hasCareers ? 'required' : 'disabled' ?>>
                        <option value="">Seleccione carrera</option>
                        <?php foreach ($careerOptions as $careerName): ?>
                            <option value="<?= h($careerName) ?>" <?= $selectedCareer === $careerName ? 'selected' : '' ?>>
                                <?= h($careerName) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback">Selecciona una carrera.</div>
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
                    <div class="invalid-feedback">Selecciona un grado.</div>
                </div>
                <div class="col-12 col-lg-6">
                    <label class="form-label">Seccion</label>
                    <select name="seccion" class="form-select">
                        <?php foreach ($catalog['sections'] as $seccion): ?>
                            <option value="<?= h($seccion) ?>" <?= ($studentForm['seccion'] ?? 'A') === $seccion ? 'selected' : '' ?>>
                                <?= h($seccion) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-lg-6">
                    <label class="form-label">Ciclo escolar</label>
                    <input type="text" name="ciclo_escolar" class="form-control" value="<?= h($studentForm['ciclo_escolar'] ?? date('Y')) ?>" required pattern="\d{4}">
                    <div class="invalid-feedback">Usa un ciclo de 4 digitos.</div>
                </div>
            </div>
        </section>

        <section class="form-section">
            <div class="form-section-title">
                <i class="fa-solid fa-user-lock"></i>
                <h3>Acceso al portal</h3>
            </div>
            <div class="row g-3">
                <div class="col-12 col-lg-4">
                    <label class="form-label">Usuario</label>
                    <input type="text" name="usuario" class="form-control" value="<?= h($studentForm['usuario'] ?? '') ?>" required>
                    <div class="invalid-feedback">Usuario obligatorio.</div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Contrasena <?= $isEdit ? '(opcional)' : '' ?></label>
                    <input type="password" name="password" class="form-control" minlength="6" <?= $isEdit ? '' : 'required' ?>>
                    <div class="invalid-feedback">Minimo 6 caracteres.</div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Estado</label>
                    <select name="estado" class="form-select">
                        <option value="activo" <?= ($studentForm['estado'] ?? 'activo') === 'activo' ? 'selected' : '' ?>>Activo</option>
                        <option value="inactivo" <?= ($studentForm['estado'] ?? '') === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                    </select>
                </div>
            </div>
        </section>
    </div>
</div>
