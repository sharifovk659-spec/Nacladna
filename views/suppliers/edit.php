<?php $supplier = $supplier ?? []; ?>
<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <form method="POST" action="/suppliers/<?= (int)$supplier['id'] ?>">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Название *</label>
      <input type="text" name="name" class="form-control" required maxlength="200"
             value="<?= htmlspecialchars($supplier['name']) ?>">
    </div>
    <div class="form-group">
      <label class="form-label">Телефон</label>
      <input type="text" name="phone" class="form-control" inputmode="tel"
             value="<?= htmlspecialchars($supplier['phone'] ?? '') ?>" placeholder="+992 XX XXX XX XX">
    </div>
    <div class="form-group">
      <label class="form-label">Адрес</label>
      <input type="text" name="address" class="form-control" maxlength="255"
             value="<?= htmlspecialchars($supplier['address'] ?? '') ?>">
    </div>
    <div class="form-group">
      <label class="form-label">ИНН</label>
      <input type="text" name="tax_id" class="form-control" maxlength="50"
             value="<?= htmlspecialchars($supplier['tax_id'] ?? '') ?>" placeholder="Не указан">
    </div>
    <div class="form-group">
      <label class="form-label">Статус</label>
      <select name="status" aria-label="Статус" class="form-control">
        <option value="active" <?= $supplier['status'] === 'active' ? 'selected' : '' ?>>Активный</option>
        <option value="inactive" <?= $supplier['status'] === 'inactive' ? 'selected' : '' ?>>Неактивный</option>
      </select>
    </div>
    <div class="form-actions">
      <a href="/suppliers" class="btn btn-secondary">Отмена</a>
      <button type="submit" class="btn btn-primary">Сохранить</button>
    </div>
  </form>
</div>

<style>
.form-card { max-width: 480px; margin: 0 auto; }
.form-actions { display:flex; gap:10px; margin-top:8px; }
.form-actions .btn { flex:1; min-height:48px; }
</style>
