<?php
// Tab: Grados
?>
<div class="academic-tab-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h5 class="mb-0">Grados por nivel</h5>
        <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#gradeCreateForm" aria-expanded="false">
            <i class="fa-solid fa-plus"></i> Agregar grado
        </button>
    </div>

    <div class="collapse mb-4" id="gradeCreateForm">
        <div class="card card-body bg-light">
            <form method="post" class="row g-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_grade">
                <div class="col-12 col-md-3">
                    <label class="form-label small text-muted">Nivel</label>
                    <select class="form-select" name="nivel_id" required>
                        <option value="">Seleccionar nivel</option>
                        <?php foreach ($niveles as $nivel): ?>
                            <option value="<?= (int) $nivel['id'] ?>"><?= h($nivel['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label small text-muted">Nombre del grado</label>
                    <input class="form-control" name="nombre" placeholder="Ej. Primero Básico" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted">Orden</label>
                    <input class="form-control" type="number" name="orden" min="0" placeholder="0">
                </div>
                <div class="col-6 col-md-2 d-flex align-items-end">
                    <button class="btn btn-success w-100" type="submit">Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-striped align-middle" id="gradesTable" style="width:100%">
            <thead class="table-light">
                <tr>
                    <th>Grado</th>
                    <th>Nivel</th>
                    <th style="width: 100px;">Orden</th>
                    <th style="width: 100px;">Estado</th>
                    <th style="width: 80px;" class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($grados)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">
                            <i class="fa-solid fa-inbox"></i> Sin grados registrados
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($grados as $row): ?>
                        <tr>
                            <td><strong><?= h($row['nombre']) ?></strong></td>
                            <td><?= h($row['nivel']) ?></td>
                            <td><?= (int) ($row['orden'] ?? 0) ?></td>
                            <td><?= badge_estado($row['estado']) ?></td>
                            <td class="text-end"><?php $type = 'grado'; $id = (int) $row['id']; include __DIR__ . '/catalog_toggle_form.php'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
