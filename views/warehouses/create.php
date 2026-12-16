<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <form method="POST" action="/warehouses">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Название *</label>
      <input type="text" name="name" class="form-control" required
             value="<?= htmlspecialchars($old['name'] ?? '') ?>" maxlength="150" placeholder="Например: Склад №2">
    </div>
    <div class="form-group">
      <label class="form-label">Адрес</label>
      <input type="text" name="address" class="form-control" maxlength="255"
             value="<?= htmlspecialchars($old['address'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-group">
      <label class="form-label">Ответственный</label>
      <input type="text" name="responsible_name" class="form-control" maxlength="150"
             value="<?= htmlspecialchars($old['responsible_name'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-actions">
      <a href="/warehouses" class="btn btn-secondary">Отмена</a>
      <button type="submit" class="btn btn-primary">Добавить</button>
    </div>
  </form>
</div>

<style>
.form-card { max-width: 480px; margin: 0 auto; }
.form-actions { display:flex; gap:10px; margin-top:8px; }
.form-actions .btn { flex:1; min-height:48px; }
</style>
