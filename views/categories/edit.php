<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <form method="POST" action="/categories/<?= (int)$category['id'] ?>">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Название *</label>
      <input type="text" name="name" class="form-control" required
             value="<?= htmlspecialchars($category['name']) ?>" maxlength="150">
    </div>
    <div class="form-group">
      <label class="form-label">Родительская категория</label>
      <select name="parent_id" class="form-control">
        <option value="0">— Без категории —</option>
        <?php foreach (($otherCategories ?? []) as $cat): ?>
        <option value="<?= (int)$cat['id'] ?>" <?= (int)($category['parent_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($cat['name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Описание</label>
      <input type="text" name="description" class="form-control" maxlength="500"
             value="<?= htmlspecialchars($category['description'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-group">
      <label class="form-label">Статус</label>
      <select name="status" aria-label="Статус" class="form-control">
        <option value="active"   <?= $category['status'] === 'active'   ? 'selected' : '' ?>>Активна</option>
        <option value="inactive" <?= $category['status'] === 'inactive' ? 'selected' : '' ?>>Неактивна</option>
      </select>
    </div>
    <div class="form-actions">
      <a href="/categories" class="btn btn-secondary">Отмена</a>
      <button type="submit" class="btn btn-primary">Сохранить</button>
    </div>
  </form>
</div>

<style>
.form-card { max-width: 480px; margin: 0 auto; }
.form-actions { display:flex; gap:10px; margin-top:8px; }
.form-actions .btn { flex:1; min-height:48px; }
</style>
