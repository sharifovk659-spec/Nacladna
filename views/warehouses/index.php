<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/products" class="btn btn-secondary btn-sm">← Товары</a>
  <?php if (\App\Middleware\PermissionMiddleware::can('warehouses.create')): ?>
  <a href="/warehouses/create" class="btn btn-primary btn-sm">+ Склад</a>
  <?php endif; ?>
</div>

<?php if (empty($warehouses)): ?>
<div class="empty-state">
  <div class="empty-icon"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 10.5 12 3l9 7.5M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/></svg></div>
  <div class="empty-text">Складов пока нет</div>
  <?php if (\App\Middleware\PermissionMiddleware::can('warehouses.create')): ?>
  <a href="/warehouses/create" class="btn btn-primary mt-16">Добавить склад</a>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($warehouses as $w): ?>
<?php $isDefault = (int)$w['is_default'] === 1; $tag = $isDefault ? 'div' : 'a'; ?>
<<?= $tag ?> <?= $isDefault ? '' : 'href="/warehouses/' . (int)$w['id'] . '/edit"' ?> class="list-item">
  <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10.5 12 3l9 7.5M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/></svg>
  </div>
  <div class="list-item-body">
    <div class="list-item-title">
      <?= htmlspecialchars($w['name']) ?>
      <?php if ($isDefault): ?><span class="badge badge-active">Основной</span><?php endif; ?>
    </div>
    <div class="list-item-sub">
      <?php if (!empty($w['address'])): ?><?= htmlspecialchars($w['address']) ?> · <?php endif; ?>
      <?= (int)$w['stocked_products'] ?> товар(ов) в наличии · остаток: <?= number_format((float)$w['total_quantity'], 3, '.', ' ') ?>
    </div>
  </div>
  <div class="list-item-right">
    <span class="badge badge-<?= $w['status'] === 'active' ? 'active' : 'inactive' ?>">
      <?= $w['status'] === 'active' ? 'Актив.' : 'Неакт.' ?>
    </span>
  </div>
</<?= $tag ?>>
<?php endforeach; ?>
</div>
<div class="note">Остаток пока учитывается на основном складе и синхронизируется при создании/редактировании товара. Основной склад переименовать нельзя.</div>
<?php endif; ?>

<style>
.note { padding:10px 12px; background:var(--green-light, #E9F3EE); border:1px solid #DDEBE2; border-radius:9px; color:var(--green-dark, #325C47); font-size:12px; line-height:1.45; margin-top:10px; }
</style>
