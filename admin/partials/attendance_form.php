<?php
$attendanceForm = $attendanceForm ?? [];
?>
<div class="row g-3">
    <div class="col-12 col-lg-6">
        <label class="form-label">Estudiante</label>
        <select name="estudiante_id" class="form-select" required>
            <option value="">Seleccionar</option>
            <?php foreach ($estudiantes as $estudiante): ?>
                <option value="<?= (int) $estudiante['id'] ?>" <?= (int) ($attendanceForm['estudiante_id'] ?? 0) === (int) $estudiante['id'] ? 'selected' : '' ?>>
                    <?= h($estudiante['nombre_completo']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Selecciona un estudiante.</div>
    </div>
    <div class="col-12 col-lg-6">
        <label class="form-label">Curso</label>
        <select name="curso_id" class="form-select" required>
            <option value="">Seleccionar</option>
            <?php foreach ($cursos as $curso): ?>
                <option value="<?= (int) $curso['id'] ?>" <?= (int) ($attendanceForm['curso_id'] ?? 0) === (int) $curso['id'] ? 'selected' : '' ?>>
                    <?= h($curso['nombre_curso']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Selecciona un curso.</div>
    </div>
    <div class="col-12 col-lg-6">
        <label class="form-label">Fecha</label>
        <input type="date" name="fecha" class="form-control" value="<?= h($attendanceForm['fecha'] ?? date('Y-m-d')) ?>" required>
        <div class="invalid-feedback">Selecciona la fecha.</div>
    </div>
    <div class="col-12 col-lg-6">
        <label class="form-label">Estado asistencia</label>
        <select name="estado_asistencia" class="form-select" required>
            <?php foreach ($attendanceStates as $state): ?>
                <option value="<?= h($state) ?>" <?= ($attendanceForm['estado_asistencia'] ?? '') === $state ? 'selected' : '' ?>>
                    <?= h($state) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-12">
        <label class="form-label">Observaciones</label>
        <textarea name="observaciones" class="form-control" rows="3"><?= h($attendanceForm['observaciones'] ?? '') ?></textarea>
    </div>
</div>
