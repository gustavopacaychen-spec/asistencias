<?php
// Tab: Secciones
?>
<div class="academic-tab-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h5 class="mb-0">Secciones/Grupos de aula</h5>
        <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#sectionCreateForm" aria-expanded="false">
            <i class="fa-solid fa-plus"></i> Agregar sección
        </button>
    </div>

    <div class="collapse mb-4" id="sectionCreateForm">
        <div class="card card-body bg-light">
            <form method="post" class="row g-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_section">
                <div class="col-12 col-md-8">
                    <label class="form-label small text-muted">Nombre de la sección (Ej. A, B, C)</label>
                    <input class="form-control" name="nombre" placeholder="Ej. A" required>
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
        <table class="table table-striped align-middle" id="sectionsTable" style="width:100%">
            <thead class="table-light">
                <tr>
                    <th>Sección</th>
                    <th style="width: 100px;">Orden</th>
                    <th style="width: 100px;">Estado</th>
                    <th style="width: 80px;" class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($secciones)): ?>
                    <tr>
                        <td colspan="4" class="text-center text-muted py-4">
                            <i class="fa-solid fa-inbox"></i> Sin secciones registradas
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($secciones as $row): ?>
                        <tr>
                            <td><strong><?= h($row['nombre']) ?></strong></td>
                            <td><?= (int) ($row['orden'] ?? 0) ?></td>
                            <td><?= badge_estado($row['estado']) ?></td>
                            <td class="text-end"><?php $type = 'seccion'; $id = (int) $row['id']; include __DIR__ . '/catalog_toggle_form.php'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
