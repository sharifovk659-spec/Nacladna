<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <form method="POST" action="/warehouses/<?= (int)$warehouse['id'] ?>">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Название *</label>
      <input type="text" name="name" class="form-control" required
             value="<?= htmlspecialchars($warehouse['name']) ?>" maxlength="150">
    </div>
    <div class="form-group">
      <label class="form-label">Адрес</label>
      <input type="text" name="address" class="form-control" maxlength="255"
             value="<?= htmlspecialchars($warehouse['address'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-group">
      <label class="form-label">Ответственный</label>
      <input type="text" name="responsible_name" class="form-control" maxlength="150"
             value="<?= htmlspecialchars($warehouse['responsible_name'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-group">
      <label class="form-label">Статус</label>
      <select name="status" aria-label="Статус" class="form-control">
        <option value="active"   <?= $warehouse['status'] === 'active'   ? 'selected' : '' ?>>Активен</option>
        <option value="inactive" <?= $warehouse['status'] === 'inactive' ? 'selected' : '' ?>>Неактивен</option>
      </select>
    </div>
    <div class="form-actions">
      <a href="/warehouses" class="btn btn-secondary">Отмена</a>
      <button type="submit" class="btn btn-primary">Сохранить</button>
    </div>
  </form>
</div>

<style>
.form-card { max-width: 480px; margin: 0 auto; }
.form-actions { display:flex; gap:10px; margin-top:8px; }
.form-actions .btn { flex:1; min-height:48px; }
</style>
