<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
$statusLabels = ['draft' => 'Черновик', 'confirmed' => 'Подтверждена', 'cancelled' => 'Отменена'];
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/suppliers" class="btn btn-secondary btn-sm">← Поставщики</a>
  <a href="/suppliers/<?= (int)$supplier['id'] ?>/edit" class="btn btn-secondary btn-sm">Изменить</a>
</div>

<div class="stat-banner">
  <div class="stat-banner-label">К оплате</div>
  <div class="stat-banner-value"><?= number_format((float)$supplier['payable'], 2, '.', ' ') ?> с.</div>
</div>

<div class="card">
  <div class="section-heading">
    <h3>Документы</h3>
    <a href="/purchases/create?supplier_id=<?= (int)$supplier['id'] ?>" class="link-btn">+ Новая закупка</a>
  </div>
  <?php if (empty($purchases)): ?>
  <div class="empty-sub" style="padding:8px 0;">Закупок пока нет.</div>
  <?php else: ?>
  <div class="mobile-list">
    <?php foreach ($purchases as $p): ?>
    <a href="/purchases/<?= (int)$p['id'] ?>" class="list-item">
      <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 12h6M9 16h6"/></svg>
      </div>
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($p['purchase_number']) ?> · Закупка</div>
        <div class="list-item-sub"><?= htmlspecialchars($statusLabels[$p['status']] ?? $p['status']) ?></div>
      </div>
      <div class="list-item-right"><strong><?= number_format((float)$p['total_amount'], 2, '.', ' ') ?> с.</strong></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<style>
.stat-banner { background:var(--green, #16845B); color:#fff; border-radius:14px; padding:18px 16px; margin-bottom:14px; }
.stat-banner-label { font-size:13px; opacity:.85; margin-bottom:6px; }
.stat-banner-value { font-size:28px; font-weight:800; }
.link-btn { background:none; border:0; color:#16845B; font-weight:700; font-size:14px; cursor:pointer; padding:0; text-decoration:none; }
</style>
