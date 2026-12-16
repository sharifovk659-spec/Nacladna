<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
$search = $search ?? '';
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/purchases" class="btn btn-secondary btn-sm">Закупки</a>
  <a href="/suppliers/create" class="btn btn-primary btn-sm">+ Поставщик</a>
</div>

<form method="GET" action="/suppliers" class="search-bar" style="margin-bottom:12px;">
  <span class="search-icon">
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
  </span>
  <input type="text" name="q" placeholder="Название поставщика" value="<?= htmlspecialchars($search) ?>" autocomplete="off">
</form>

<?php if (empty($suppliers)): ?>
<div class="empty-state">
  <div class="empty-icon"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7"/></svg></div>
  <div class="empty-text">Поставщиков пока нет</div>
  <div class="empty-sub">Добавьте первого поставщика</div>
  <a href="/suppliers/create" class="btn btn-primary mt-16">Добавить поставщика</a>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($suppliers as $s): ?>
<a href="/suppliers/<?= (int)$s['id'] ?>" class="list-item">
  <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 21h14a1 1 0 0 0 1-1V7l-5-5H6a1 1 0 0 0-1 1v17z"/></svg>
  </div>
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars($s['name']) ?></div>
    <div class="list-item-sub"><?= htmlspecialchars($s['phone'] ?: 'Без телефона') ?></div>
  </div>
  <div class="list-item-right">
    <strong><?= number_format((float)$s['payable'], 2, '.', ' ') ?> с.</strong>
  </div>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>
