<?php $old = $old ?? []; ?>
<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <form method="POST" action="/suppliers">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Название *</label>
      <input type="text" name="name" class="form-control" required maxlength="200"
             value="<?= htmlspecialchars($old['name'] ?? '') ?>" placeholder="Например: Сомон Поставка">
    </div>
    <div class="form-group">
      <label class="form-label">Телефон</label>
      <input type="text" name="phone" class="form-control" inputmode="tel"
             value="<?= htmlspecialchars($old['phone'] ?? '') ?>" placeholder="+992 XX XXX XX XX">
    </div>
    <div class="form-group">
      <label class="form-label">Адрес</label>
      <input type="text" name="address" class="form-control" maxlength="255"
             value="<?= htmlspecialchars($old['address'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-group">
      <label class="form-label">ИНН</label>
      <input type="text" name="tax_id" class="form-control" maxlength="50"
             value="<?= htmlspecialchars($old['tax_id'] ?? '') ?>" placeholder="Не указан">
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
