<?php
$product  = $product ?? [];
$balances = $balances ?? [];
$history  = $history ?? [];
$totalQty = 0;
foreach ($balances as $b) { $totalQty += (float)$b['quantity']; }

$typeMeta = [
  'purchase_receipt' => ['label' => 'Приход (закупка)',  'sign' => '+'],
  'sale'              => ['label' => 'Продажа',           'sign' => '-'],
  'sale_cancel'       => ['label' => 'Отмена продажи',    'sign' => '+'],
  'return_intact'     => ['label' => 'Возврат (исправный)', 'sign' => '+'],
  'return_damaged'    => ['label' => 'Возврат (повреждён)', 'sign' => '0'],
  'transfer_out'      => ['label' => 'Перемещение (откуда)', 'sign' => '-'],
  'transfer_in'       => ['label' => 'Перемещение (куда)',   'sign' => '+'],
  'adjustment_in'     => ['label' => 'Приход (корректировка)', 'sign' => '+'],
  'adjustment_out'    => ['label' => 'Расход (корректировка)', 'sign' => '-'],
];

function stockFmt($v) { return rtrim(rtrim(number_format((float)$v, 3, '.', ' '), '0'), '.'); }
?>
<div class="muted" style="margin-bottom:10px;"><?= htmlspecialchars($product['name'] ?? '') ?> · <?= htmlspecialchars($product['sku'] ?? '') ?></div>

<div class="balance-banner">
  <div class="balance-label">Текущий остаток</div>
  <div class="balance-value"><?= stockFmt($totalQty) ?> <span><?= htmlspecialchars($product['unit'] ?? 'шт') ?></span></div>
  <div class="balance-breakdown">
    <?php foreach ($balances as $b): ?>
      <div><?= htmlspecialchars($b['warehouse_name']) ?>: <strong><?= stockFmt($b['quantity']) ?></strong><?php if ((float)$b['damaged_quantity'] > 0): ?> <span class="damaged-note">(повреждено: <?= stockFmt($b['damaged_quantity']) ?>)</span><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
</div>

<?php if (empty($history)): ?>
<div class="empty-state">
  <div class="empty-text">Движений пока нет</div>
</div>
<?php else: ?>
<div class="movement-list">
<?php foreach ($history as $m):
  $meta = $typeMeta[$m['movement_type']] ?? ['label' => $m['movement_type'], 'sign' => '0'];
  $signed = (float)$m['qty_signed'];
  $cls = $signed > 0 ? 'mv-plus' : ($signed < 0 ? 'mv-minus' : 'mv-neutral');
?>
<div class="movement-row">
  <div class="mv-icon <?= $cls ?>">
    <?php if ($signed > 0): ?>+<?php elseif ($signed < 0): ?>&minus;<?php else: ?>↩<?php endif; ?>
  </div>
  <div class="mv-body">
    <div class="mv-title"><?= htmlspecialchars($meta['label']) ?></div>
    <div class="mv-sub"><?= htmlspecialchars($m['warehouse_name']) ?> · <?= htmlspecialchars(date('d.m.Y H:i', strtotime($m['created_at']))) ?><?php if (!empty($m['reason'])): ?> · <?= htmlspecialchars($m['reason']) ?><?php endif; ?></div>
  </div>
  <div class="mv-right">
    <div class="mv-delta <?= $cls ?>"><?= $signed > 0 ? '+' : '' ?><?= stockFmt($signed) ?></div>
    <div class="mv-balance">остаток <?= stockFmt($m['balance_after']) ?></div>
  </div>
</div>
<?php endforeach; ?>
</div>
<div class="mv-start">Начальный остаток</div>
<?php endif; ?>

<style>
.balance-banner { background:#16845B; color:#fff; border-radius:14px; padding:16px; margin-bottom:14px; }
.balance-label { font-size:13px; opacity:.85; }
.balance-value { font-size:26px; font-weight:800; margin:4px 0 8px; }
.balance-value span { font-size:14px; font-weight:600; opacity:.85; }
.balance-breakdown { font-size:13px; opacity:.9; display:flex; flex-direction:column; gap:2px; }
.damaged-note { opacity:.8; }
.movement-list { display:flex; flex-direction:column; gap:8px; }
.movement-row { display:flex; align-items:center; gap:10px; background:#fff; border-radius:12px; padding:12px; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.mv-icon { width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; flex-shrink:0; }
.mv-icon.mv-plus { background:#e4f3ec; color:#16845B; }
.mv-icon.mv-minus { background:#fde8e8; color:#c0392b; }
.mv-icon.mv-neutral { background:#f1f2f4; color:#61746A; }
.mv-body { flex:1; min-width:0; }
.mv-title { font-weight:700; font-size:14px; color:#142B25; }
.mv-sub { font-size:12px; color:#61746A; margin-top:2px; }
.mv-right { text-align:right; flex-shrink:0; }
.mv-delta { font-weight:800; font-size:14px; }
.mv-delta.mv-plus { color:#16845B; }
.mv-delta.mv-minus { color:#c0392b; }
.mv-balance { font-size:11px; color:#9ca3af; margin-top:2px; }
.mv-start { text-align:center; color:#9ca3af; font-size:12px; padding:14px 0; }
</style>
