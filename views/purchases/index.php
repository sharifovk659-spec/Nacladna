<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
$search = $search ?? '';
$statusLabels = ['draft' => 'Черновик', 'confirmed' => 'Подтверждена', 'cancelled' => 'Отменена'];
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/suppliers" class="btn btn-secondary btn-sm">Поставщики</a>
  <a href="/purchases/create" class="btn btn-primary btn-sm">+ Закупка</a>
</div>

<form method="GET" action="/purchases" class="search-bar" style="margin-bottom:12px;">
  <span class="search-icon">
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
  </span>
  <input type="text" name="q" placeholder="Поставщик или номер" value="<?= htmlspecialchars($search) ?>" autocomplete="off">
</form>

<?php if (empty($purchases)): ?>
<div class="empty-state">
  <div class="empty-icon"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 12h6M9 16h6"/></svg></div>
  <div class="empty-text">Закупок пока нет</div>
  <div class="empty-sub">Создайте первую закупку у поставщика</div>
  <a href="/purchases/create" class="btn btn-primary mt-16">Новая закупка</a>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($purchases as $p): ?>
<a href="/purchases/<?= (int)$p['id'] ?>" class="list-item">
  <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 12h6M9 16h6"/></svg>
  </div>
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars($p['purchase_number']) ?> · <?= htmlspecialchars($p['supplier_name']) ?></div>
    <div class="list-item-sub"><?= htmlspecialchars($statusLabels[$p['status']] ?? $p['status']) ?></div>
  </div>
  <div class="list-item-right"><strong><?= number_format((float)$p['total_amount'], 2, '.', ' ') ?> с.</strong></div>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>
