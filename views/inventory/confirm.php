<?php
$session = $session ?? [];
$items = $session['items'] ?? [];
$canConfirm = $canConfirm ?? false;
$isDraft = $session['status'] === 'draft';

$lines = [];
$totalShortfallQty = '0';
$totalSurplusQty = '0';
$totalShortfallValue = '0.00';
$totalSurplusValue = '0.00';
$notCounted = 0;
foreach ($items as $it) {
    if ($it['actual_quantity'] === null) { $notCounted++; continue; }
    $diff = bcsub((string)$it['actual_quantity'], (string)$it['book_quantity'], 3);
    if (bccomp($diff, '0', 3) === 0) { continue; }
    $wac = $it['wac'] !== null ? (string)$it['wac'] : null;
    $value = $wac !== null ? bcmul(bcmul($diff, '-1', 3), $wac, 2) : null; // shortfall -> positive cost; surplus -> negative (credit)
    $lines[] = ['item' => $it, 'diff' => $diff, 'wac' => $wac, 'value' => $value];
    if (bccomp($diff, '0', 3) < 0) {
        $totalShortfallQty = bcadd($totalShortfallQty, bcmul($diff, '-1', 3), 3);
        if ($wac !== null) { $totalShortfallValue = bcadd($totalShortfallValue, bcmul(bcmul($diff, '-1', 3), $wac, 2), 2); }
    } else {
        $totalSurplusQty = bcadd($totalSurplusQty, $diff, 3);
        if ($wac !== null) { $totalSurplusValue = bcadd($totalSurplusValue, bcmul($diff, $wac, 2), 2); }
    }
}
$hasUnknownWac = false;
foreach ($lines as $l) { if ($l['wac'] === null) { $hasUnknownWac = true; break; } }
?>
<div id="jsError" class="alert alert-error" style="display:none;"></div>

<?php if ($session['status'] === 'confirmed'): ?>
<div class="module-toolbar">
  <a href="/inventory/<?= (int)$session['id'] ?>" class="btn btn-secondary btn-sm">← Инвентаризация <?= htmlspecialchars($session['session_number']) ?></a>
</div>
<div class="done-badge"><svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 6 9 17l-5-5"/></svg></div>
<div class="total-banner">
  <div class="total-banner-label">Инвентаризация завершена</div>
  <div class="total-banner-value"><?= htmlspecialchars($session['session_number']) ?></div>
</div>
<div class="card">
  <div class="card-row"><span>Излишек</span><strong class="text-green">+<?= rtrim(rtrim(number_format((float)$totalSurplusQty, 3, '.', ''), '0'), '.') ?> шт.</strong></div>
  <div class="card-row"><span>Недостача</span><strong class="text-red">−<?= rtrim(rtrim(number_format((float)$totalShortfallQty, 3, '.', ''), '0'), '.') ?> шт.</strong></div>
  <?php if ((float)$totalShortfallValue > 0 || (float)$totalSurplusValue > 0): ?>
  <div class="card-row"><span>Недостача по WAC</span><strong class="text-red">−<?= number_format((float)$totalShortfallValue, 2, '.', ' ') ?> с.</strong></div>
  <div class="card-row"><span>Излишек по WAC</span><strong class="text-green">+<?= number_format((float)$totalSurplusValue, 2, '.', ' ') ?> с.</strong></div>
  <?php endif; ?>
</div>
<?php if ($hasUnknownWac): ?>
<div class="notice-box">Часть товаров имеет неизвестную себестоимость — их стоимостная оценка не включена. Количество скорректировано полностью.</div>
<?php endif; ?>
<a href="/stock" class="btn btn-primary" style="display:block;text-align:center;">Открыть движения</a>

<?php else: ?>
<div class="module-toolbar">
  <a href="/inventory/<?= (int)$session['id'] ?>" class="btn btn-secondary btn-sm">← <?= htmlspecialchars($session['session_number']) ?></a>
  <?php if (!$canConfirm): ?><span class="badge badge-warning">требуется право проведения</span><?php endif; ?>
</div>

<?php if ($notCounted > 0): ?>
<div class="notice-box">Не пересчитано позиций: <?= $notCounted ?>. Проведение будет отклонено, пока все позиции не пересчитаны.</div>
<?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:10px;">Корректировка</h3>
  <?php if (empty($lines)): ?>
    <div class="muted">Расхождений не обнаружено — остатки совпадают с учётными.</div>
  <?php else: ?>
  <div class="mobile-list">
  <?php foreach ($lines as $l): $it = $l['item']; $diff = $l['diff']; ?>
    <div class="list-item" style="cursor:default;">
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($it['product_name']) ?></div>
        <div class="list-item-sub">Было <?= rtrim(rtrim(number_format((float)$it['book_quantity'], 3, '.', ''), '0'), '.') ?> → Факт <?= rtrim(rtrim(number_format((float)$it['actual_quantity'], 3, '.', ''), '0'), '.') ?></div>
      </div>
      <div class="list-item-right">
        <strong class="<?= bccomp($diff, '0', 3) < 0 ? 'text-red' : 'text-green' ?>"><?= bccomp($diff, '0', 3) > 0 ? '+' : '' ?><?= rtrim(rtrim(number_format((float)$diff, 3, '.', ''), '0'), '.') ?></strong>
        <?php if ($l['value'] === null): ?><div class="muted" style="font-size:11px;">себестоимость неизвестна</div><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<div class="notice-box">Документ записывает движение и расход, не удаляет историю.</div>

<?php if ($canConfirm): ?>
<button type="button" class="btn btn-primary" id="confirmBtn" onclick="confirmSession()" style="display:block;width:100%;">Провести</button>
<?php endif; ?>
<?php endif; ?>

<style>
.done-badge { width:72px; height:72px; border-radius:50%; background:#e8f7ef; color:#16845B; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; }
.total-banner { background:#16845B; color:#fff; border-radius:14px; padding:16px; margin-bottom:12px; text-align:center; }
.total-banner-label { font-size:13px; opacity:.85; margin-bottom:4px; }
.total-banner-value { font-size:24px; font-weight:800; }
.notice-box { background:#e8f7ef; color:#1f5f45; border-radius:12px; padding:12px; font-size:13px; margin-bottom:12px; }
.badge-warning { background:#FFF3DE; color:#835B18; }
.text-red { color:#C0392B; }
.text-green { color:#16845B; }
</style>

<script>
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
const sessionId = <?= (int)$session['id'] ?>;

function showError(msg) {
  const box = document.getElementById('jsError');
  box.textContent = msg;
  box.style.display = 'block';
}

async function confirmSession() {
  if (!confirm('Провести инвентаризацию и скорректировать остатки?')) return;
  const btn = document.getElementById('confirmBtn');
  btn.disabled = true;
  try {
    const res = await fetch('/api/inventory/' + sessionId + '/confirm', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json' },
    });
    const data = await res.json().catch(() => ({}));
    if (res.status === 409 && data.conflicts) {
      showError('Остатки изменились с момента подсчёта. Позиции сброшены для повторной проверки.');
      setTimeout(() => window.location.href = '/inventory/' + sessionId, 1500);
      return;
    }
    if (!res.ok) throw new Error(data.error || 'Ошибка проведения');
    window.location.reload();
  } catch (e) {
    showError(e.message || 'Ошибка проведения');
    btn.disabled = false;
  }
}
</script>
