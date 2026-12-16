<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <form method="POST" action="/categories">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Название *</label>
      <input type="text" name="name" class="form-control" required
             value="<?= htmlspecialchars($old['name'] ?? '') ?>" maxlength="150" placeholder="Например: Отопление">
    </div>
    <div class="form-group">
      <label class="form-label">Родительская категория</label>
      <select name="parent_id" class="form-control">
        <option value="0">— Без категории —</option>
        <?php foreach (($categories ?? []) as $cat): ?>
        <option value="<?= (int)$cat['id'] ?>" <?= (int)($old['parent_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($cat['name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Описание</label>
      <input type="text" name="description" class="form-control" maxlength="500"
             value="<?= htmlspecialchars($old['description'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-actions">
      <a href="/categories" class="btn btn-secondary">Отмена</a>
      <button type="submit" class="btn btn-primary">Добавить</button>
    </div>
  </form>
</div>

<style>
.form-card { max-width: 480px; margin: 0 auto; }
.form-actions { display:flex; gap:10px; margin-top:8px; }
.form-actions .btn { flex:1; min-height:48px; }
</style>
