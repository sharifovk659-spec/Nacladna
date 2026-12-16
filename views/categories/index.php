<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/products" class="btn btn-secondary btn-sm">← Товары</a>
  <a href="/categories/create" class="btn btn-primary btn-sm">+ Категория</a>
</div>

<?php if (empty($categories)): ?>
<div class="empty-state">
  <div class="empty-icon"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 7h18M3 12h18M3 17h18"/></svg></div>
  <div class="empty-text">Категорий пока нет</div>
  <div class="empty-sub">Создайте первую категорию товаров</div>
  <a href="/categories/create" class="btn btn-primary mt-16">Добавить категорию</a>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($categories as $cat): ?>
<a href="/categories/<?= (int)$cat['id'] ?>/edit" class="list-item">
  <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7h18M3 12h18M3 17h18"/></svg>
  </div>
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars($cat['name']) ?></div>
    <div class="list-item-sub">
      <?php if (!empty($cat['parent_name'])): ?><?= htmlspecialchars($cat['parent_name']) ?> · <?php endif; ?>
      <?= (int)$cat['product_count'] ?> товар(ов)
    </div>
  </div>
  <div class="list-item-right">
    <span class="badge badge-<?= $cat['status'] === 'active' ? 'active' : 'inactive' ?>">
      <?= $cat['status'] === 'active' ? 'Актив.' : 'Неакт.' ?>
    </span>
  </div>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>
