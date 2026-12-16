<?php
$sessions = $sessions ?? [];
$statusLabels = ['draft' => 'Черновик', 'confirmed' => 'Проведена', 'cancelled' => 'Отменена'];
$canCreate = \App\Middleware\PermissionMiddleware::can('inventory.create');
?>
<div class="module-toolbar">
  <?php if ($canCreate): ?><a href="/inventory/create" class="btn btn-primary btn-sm">+ Инвентаризация</a><?php endif; ?>
</div>

<?php if (empty($sessions)): ?>
<div class="empty-state">
  <div class="empty-icon"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></div>
  <div class="empty-text">Инвентаризаций пока нет</div>
  <div class="empty-sub">Создайте инвентаризацию, чтобы сверить остатки склада</div>
  <?php if ($canCreate): ?><a href="/inventory/create" class="btn btn-primary mt-16">Новая инвентаризация</a><?php endif; ?>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($sessions as $s): ?>
<a href="/inventory/<?= (int)$s['id'] ?>" class="list-item">
  <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
  </div>
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars($s['session_number']) ?> · <?= htmlspecialchars($statusLabels[$s['status']] ?? $s['status']) ?></div>
    <div class="list-item-sub"><?= htmlspecialchars($s['warehouse_name']) ?> · <?= (int)$s['items_count'] ?> позиция</div>
  </div>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>
