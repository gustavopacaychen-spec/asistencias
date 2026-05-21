<form method="post" class="d-inline">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="toggle">
    <input type="hidden" name="type" value="<?= h($type) ?>">
    <input type="hidden" name="id" value="<?= (int) $id ?>">
    <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Activar o desactivar">
        <i class="fa-solid fa-power-off"></i>
    </button>
</form>
