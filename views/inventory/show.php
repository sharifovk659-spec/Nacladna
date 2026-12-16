<?php
$session = $session ?? [];
$items = $session['items'] ?? [];
$statusLabels = ['draft' => 'Черновик', 'confirmed' => 'Проведена', 'cancelled' => 'Отменена'];
$scopeLabels = ['full' => 'Полная', 'partial' => 'Частичная'];
$canConfirm = $canConfirm ?? false;
$canCancel  = $canCancel ?? false;
$isDraft = $session['status'] === 'draft';
$countedCount = 0;
foreach ($items as $it) { if ($it['actual_quantity'] !== null) { $countedCount++; } }
?>
<div class="module-toolbar">
  <a href="/inventory" class="btn btn-secondary btn-sm">← Инвентаризация</a>
  <span class="badge badge-<?= $session['status'] === 'confirmed' ? 'active' : ($session['status'] === 'cancelled' ? 'inactive' : 'warning') ?>">
    <?= htmlspecialchars($statusLabels[$session['status']] ?? $session['status']) ?>
  </span>
</div>

<div class="card">
  <div class="card-row"><span>Номер</span><strong><?= htmlspecialchars($session['session_number']) ?></strong></div>
  <div class="card-row"><span>Склад</span><strong><?= htmlspecialchars($session['warehouse_name']) ?></strong></div>
  <div class="card-row"><span>Охват</span><strong><?= htmlspecialchars($scopeLabels[$session['scope']] ?? $session['scope']) ?></strong></div>
  <div class="card-row"><span>Пересчитано</span><strong><?= $countedCount ?> из <?= count($items) ?></strong></div>
</div>

<?php if ($isDraft): ?><div class="notice-box">Черновик не влияет на остатки склада, пока не будет проведён.</div><?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:10px;">Товары</h3>
  <div class="mobile-list">
  <?php foreach ($items as $it):
    $diff = $it['actual_quantity'] === null ? null : rtrim(rtrim(number_format((float)$it['actual_quantity'] - (float)$it['book_quantity'], 3, '.', ''), '0'), '.');
  ?>
    <a href="/inventory/<?= (int)$session['id'] ?>/items/<?= (int)$it['id'] ?>" class="list-item" <?= $isDraft ? '' : 'style="pointer-events:none;"' ?>>
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($it['product_name']) ?></div>
        <div class="list-item-sub">Учёт: <?= rtrim(rtrim(number_format((float)$it['book_quantity'], 3, '.', ''), '0'), '.') ?> <?= htmlspecialchars($it['unit']) ?>
          <?php if ($it['actual_quantity'] !== null): ?> · Факт: <?= rtrim(rtrim(number_format((float)$it['actual_quantity'], 3, '.', ''), '0'), '.') ?><?php endif; ?>
        </div>
      </div>
      <?php if ($diff !== null): ?>
        <div class="list-item-right"><strong class="<?= (float)$diff < 0 ? 'text-red' : ((float)$diff > 0 ? 'text-green' : '') ?>"><?= (float)$diff > 0 ? '+' : '' ?><?= $diff ?></strong></div>
      <?php else: ?>
        <div class="list-item-right muted">не пересчитано</div>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
  </div>
</div>

<?php if ($isDraft): ?>
<div class="actions-row">
  <?php if ($canCancel): ?><button type="button" class="btn btn-secondary" onclick="cancelSession()">Отменить</button><?php endif; ?>
  <a href="/inventory/<?= (int)$session['id'] ?>/confirm" class="btn btn-primary">К подтверждению</a>
</div>
<?php endif; ?>

<style>
.total-banner { background:#16845B; color:#fff; border-radius:14px; padding:16px; margin-bottom:12px; }
.total-banner-label { font-size:13px; opacity:.85; margin-bottom:4px; }
.total-banner-value { font-size:24px; font-weight:800; }
.actions-row { display:grid; grid-template-columns:1fr 1.4fr; gap:10px; }
.actions-row .btn { min-height:48px; font-size:16px; font-weight:700; }
.badge-warning { background:#FFF3DE; color:#835B18; }
.notice-box { background:#fff7e6; color:#8a5a00; border-radius:12px; padding:12px; font-size:13px; margin-bottom:12px; }
.text-red { color:#C0392B; }
.text-green { color:#16845B; }
</style>

<script>
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
const sessionId = <?= (int)$session['id'] ?>;
async function cancelSession() {
  if (!confirm('Отменить инвентаризацию?')) return;
  try {
    const res = await fetch('/api/inventory/' + sessionId + '/cancel', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json' },
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка отмены');
    window.location.reload();
  } catch (e) { alert(e.message || 'Ошибка отмены'); }
}
</script>
