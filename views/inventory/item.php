<?php
$item = $item ?? [];
$isDraft = $item['session_status'] === 'draft';
$bookQty = rtrim(rtrim(number_format((float)$item['book_quantity'], 3, '.', ''), '0'), '.');
$actualVal = $item['actual_quantity'] !== null ? rtrim(rtrim(number_format((float)$item['actual_quantity'], 3, '.', ''), '0'), '.') : '';
?>
<div id="jsError" class="alert alert-error" style="display:none;"></div>

<div class="card">
  <div class="card-row"><span>Товар</span><strong><?= htmlspecialchars($item['product_name']) ?></strong></div>
</div>

<div class="card">
  <div class="form-group">
    <label class="form-label">Учётный остаток</label>
    <input type="text" class="form-control" value="<?= $bookQty ?> <?= htmlspecialchars($item['unit']) ?>" readonly disabled>
  </div>
  <div class="form-group">
    <label class="form-label">Фактически</label>
    <input type="text" id="actualQty" class="form-control num-dot" inputmode="decimal" value="<?= $actualVal ?>" <?= $isDraft ? '' : 'disabled' ?> oninput="renderDiff()">
  </div>
  <div class="form-group">
    <label class="form-label">Причина расхождения</label>
    <input type="text" id="reason" class="form-control" value="<?= htmlspecialchars((string)($item['discrepancy_reason'] ?? '')) ?>" <?= $isDraft ? '' : 'disabled' ?> placeholder="Недостача, пересорт, повреждение...">
  </div>
</div>

<div class="card diff-card" id="diffCard" style="display:none;">
  <div class="diff-label">Разница</div>
  <div class="diff-value" id="diffValue">0</div>
</div>

<?php if ($isDraft): ?>
<div class="actions-row">
  <a href="/inventory/<?= (int)$item['session_id'] ?>" class="btn btn-secondary">Назад</a>
  <button type="button" class="btn btn-primary" id="saveBtn" onclick="saveItem()">Сохранить</button>
</div>
<?php else: ?>
<a href="/inventory/<?= (int)$item['session_id'] ?>" class="btn btn-secondary" style="display:block;text-align:center;">Назад</a>
<?php endif; ?>

<style>
.diff-card { background:#e8f7ef; text-align:center; padding:16px; }
.diff-label { font-size:13px; color:#61746A; margin-bottom:4px; }
.diff-value { font-size:26px; font-weight:800; color:#16845B; }
.diff-value.negative { color:#C0392B; }
.actions-row { display:grid; grid-template-columns:1fr 1.4fr; gap:10px; }
.actions-row .btn { min-height:48px; font-size:16px; font-weight:700; }
</style>

<script>
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
const sessionId = <?= (int)$item['session_id'] ?>;
const itemId = <?= (int)$item['id'] ?>;
const bookQty = <?= json_encode((string)$item['book_quantity']) ?>;
const unit = <?= json_encode($item['unit']) ?>;

function parseNum(v) {
  let s = String(v ?? '').trim().replace(/\s/g, '').replace(',', '.');
  const n = Number(s);
  return Number.isFinite(n) ? n : null;
}
function fmt(n) { return (Math.round(Number(n || 0) * 1000) / 1000).toString(); }

function renderDiff() {
  const card = document.getElementById('diffCard');
  const val = document.getElementById('actualQty').value;
  const actual = parseNum(val);
  if (actual === null || val === '') { card.style.display = 'none'; return; }
  const diff = actual - parseFloat(bookQty);
  const box = document.getElementById('diffValue');
  box.textContent = (diff > 0 ? '+' : '') + fmt(diff) + ' ' + unit;
  box.classList.toggle('negative', diff < 0);
  card.style.display = 'block';
}
renderDiff();

function showError(msg) {
  const box = document.getElementById('jsError');
  box.textContent = msg;
  box.style.display = 'block';
}

async function saveItem() {
  const actual = document.getElementById('actualQty').value.trim();
  const reason = document.getElementById('reason').value.trim();
  const btn = document.getElementById('saveBtn');
  btn.disabled = true;
  btn.textContent = 'Сохранение...';
  try {
    const res = await fetch('/api/inventory/' + sessionId + '/items/' + itemId, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ actual_quantity: actual === '' ? null : actual, discrepancy_reason: reason }),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка сохранения');
    window.location.href = '/inventory/' + sessionId;
  } catch (e) {
    showError(e.message || 'Ошибка сохранения');
    btn.disabled = false;
    btn.textContent = 'Сохранить';
  }
}
</script>
