<?php
$search     = $search ?? '';
$rows       = $rows ?? [];
$warehouses = $warehouses ?? [];
$defaultWarehouse = null;
foreach ($warehouses as $w) { if (!empty($w['is_default'])) { $defaultWarehouse = $w; break; } }
$defaultWarehouse = $defaultWarehouse ?? ($warehouses[0] ?? null);
$canTransfer = \App\Middleware\PermissionMiddleware::can('stock.transfer');
$canAdjust   = \App\Middleware\PermissionMiddleware::can('stock.adjust');
$positions = count($rows);
?>
<div class="module-toolbar">
  <?php if ($canTransfer): ?><a href="/stock/transfer/create" class="btn btn-secondary btn-sm">Переместить</a><?php endif; ?>
  <?php if ($canAdjust): ?><a href="/stock/adjust/create?direction=in" class="btn btn-primary btn-sm">+ Приход</a><?php endif; ?>
</div>

<form method="GET" action="/stock" class="search-bar" style="margin-bottom:12px;">
  <span class="search-icon">
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
  </span>
  <input type="text" name="q" placeholder="Название или артикул" value="<?= htmlspecialchars($search) ?>" autocomplete="off">
</form>

<div class="stat-row">
  <div class="stat-card">
    <div class="stat-value"><?= $positions ?></div>
    <div class="stat-label">Позиций</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= htmlspecialchars($defaultWarehouse['name'] ?? '—') ?></div>
    <div class="stat-label">Склад</div>
  </div>
</div>

<?php if (empty($rows)): ?>
<div class="empty-state">
  <div class="empty-icon"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="7" width="18" height="13" rx="1"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></div>
  <div class="empty-text">Остатков пока нет</div>
  <div class="empty-sub">Оформите первую закупку, чтобы увидеть остатки</div>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($rows as $r): ?>
<a href="/stock/products/<?= (int)$r['product_id'] ?>/movements" class="list-item">
  <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="7" width="18" height="13" rx="1"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
  </div>
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars($r['product_name']) ?></div>
    <div class="list-item-sub"><?= htmlspecialchars($r['sku'] ?: '—') ?> · <?= htmlspecialchars($r['warehouse_name']) ?></div>
  </div>
  <div class="list-item-right"><strong><?= rtrim(rtrim(number_format((float)$r['quantity'], 3, '.', ''), '0'), '.') ?></strong> <span class="muted"><?= htmlspecialchars($r['unit'] ?: 'шт') ?></span></div>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<style>
.stat-row { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px; }
.stat-card { background:#fff; border-radius:14px; padding:14px; box-shadow:0 1px 4px rgba(0,0,0,.06); text-align:center; }
.stat-value { font-size:20px; font-weight:800; color:#142B25; }
.stat-label { font-size:12px; color:#61746A; margin-top:2px; }
</style>
