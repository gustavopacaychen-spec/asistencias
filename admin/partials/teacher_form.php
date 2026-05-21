<?php
$teacherForm = $teacherForm ?? null;
$isEdit = !empty($teacherForm['id']);
$availableCourses = $availableCourses ?? [];
$assignedCourseIds = $assignedCourseIds ?? [];
$teacherName = trim((string) ($teacherForm['nombre_completo'] ?? ''));
$teacherNombres = trim((string) ($teacherForm['nombres'] ?? ''));
$teacherApellidos = trim((string) ($teacherForm['apellidos'] ?? ''));
if (($teacherNombres === '' && $teacherApellidos === '' && $teacherName !== '') || ($teacherApellidos === '' && $teacherNombres === $teacherName)) {
    $parts = preg_split('/\s+/', $teacherName);
    $teacherNombres = $parts[0] ?? $teacherName;
    $teacherApellidos = trim(implode(' ', array_slice($parts ?: [], 1)));
}
$photoUrl = function_exists('admin_teacher_photo_url') ? admin_teacher_photo_url($teacherForm['fotografia'] ?? null) : null;
?>
<div class="student-form-layout teacher-form-layout">
    <aside class="student-photo-panel">
        <div class="student-photo-preview">
            <?php if ($photoUrl): ?>
                <img src="<?= h($photoUrl) ?>" alt="Fotografia actual">
            <?php else: ?>
                <i class="fa-solid fa-chalkboard-user"></i>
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
                <h3>Identidad del docente</h3>
            </div>
            <div class="row g-3">
                <div class="col-12 col-lg-6">
                    <label class="form-label">Nombres</label>
                    <input type="text" name="nombres" class="form-control" value="<?= h($teacherNombres) ?>" required>
                    <div class="invalid-feedback">Campo obligatorio.</div>
                </div>
                <div class="col-12 col-lg-6">
                    <label class="form-label">Apellidos</label>
                    <input type="text" name="apellidos" class="form-control" value="<?= h($teacherApellidos) ?>" required>
                    <div class="invalid-feedback">Campo obligatorio.</div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">DPI</label>
                    <input type="text" name="dpi" class="form-control" value="<?= h($teacherForm['dpi'] ?? '') ?>" inputmode="numeric">
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Correo electronico</label>
                    <input type="email" name="correo" class="form-control" value="<?= h($teacherForm['correo'] ?? '') ?>" required>
                    <div class="invalid-feedback">Correo obligatorio.</div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label">Telefono</label>
                    <input type="text" name="telefono" class="form-control" value="<?= h($teacherForm['telefono'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Direccion</label>
                    <input type="text" name="direccion" class="form-control" value="<?= h($teacherForm['direccion'] ?? '') ?>">
                </div>
            </div>
        </section>

        <section class="form-section">
            <div class="form-section-title">
                <i class="fa-solid fa-briefcase"></i>
                <h3>Perfil profesional</h3>
            </div>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">Especialidad</label>
                    <input type="text" name="especialidad" class="form-control" value="<?= h($teacherForm['especialidad'] ?? '') ?>" placeholder="Ej. Matematica, fisica, comunicacion, contabilidad">
                </div>
            </div>
        </section>

        <section class="form-section">
            <div class="form-section-title">
                <i class="fa-solid fa-book-open-reader"></i>
                <h3>Asignaciones academicas</h3>
            </div>
            <div class="teacher-assignment-box" data-teacher-assignment-box>
                <div class="teacher-assignment-head">
                    <div>
                        <strong>Cursos disponibles</strong>
                        <small>Selecciona los cursos. Cada curso ya incluye nivel, carrera, grado y seccion.</small>
                    </div>
                    <input class="form-control" type="search" placeholder="Filtrar cursos" data-teacher-course-search>
                </div>

                <?php if ($availableCourses): ?>
                    <div class="teacher-course-options">
                        <?php foreach ($availableCourses as $course): ?>
                            <?php
                            $courseId = (int) $course['id'];
                            $isAssigned = in_array($courseId, $assignedCourseIds, true);
                            $assignedTeacher = trim((string) ($course['docente_actual'] ?? ''));
                            ?>
                            <label class="teacher-course-option" data-teacher-course-option>
                                <input class="form-check-input" type="checkbox" name="curso_ids[]" value="<?= $courseId ?>" <?= $isAssigned ? 'checked' : '' ?>>
                                <span class="teacher-course-option-main">
                                    <strong><?= h($course['nombre_curso']) ?></strong>
                                    <small>
                                        <?= h($course['nivel_escolar']) ?> /
                                        <?= h(academic_career_display($course['nivel_escolar'], $course['carrera'])) ?> /
                                        <?= h($course['grado']) ?> <?= h($course['seccion']) ?> /
                                        Ciclo <?= h($course['ciclo_escolar']) ?>
                                    </small>
                                    <?php if ($assignedTeacher !== '' && !$isAssigned): ?>
                                        <em>Asignado a <?= h($assignedTeacher) ?>. Al marcarlo se transferira a este docente.</em>
                                    <?php endif; ?>
                                </span>
                                <span class="teacher-course-option-meta">
                                    <i class="fa-solid fa-users"></i><?= (int) $course['inscritos'] ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="empty-state" data-teacher-course-empty hidden>No hay cursos que coincidan con la busqueda.</div>
                <?php else: ?>
                    <div class="empty-state">Primero registra cursos activos para poder asignarlos.</div>
                <?php endif; ?>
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
                    <input type="text" name="usuario" class="form-control" value="<?= h($teacherForm['usuario'] ?? '') ?>" required>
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
                        <option value="activo" <?= ($teacherForm['estado'] ?? 'activo') === 'activo' ? 'selected' : '' ?>>Activo</option>
                        <option value="inactivo" <?= ($teacherForm['estado'] ?? '') === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                    </select>
                </div>
            </div>
        </section>
    </div>
</div>
