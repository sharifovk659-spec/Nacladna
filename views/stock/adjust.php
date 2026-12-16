<?php
$direction  = $direction ?? 'in';
$warehouses = $warehouses ?? [];
$reasonsOut = ['Повреждение', 'Списание', 'Инвентаризация', 'Другое'];
?>
<div class="adjust-create">
  <?php if ($direction === 'out'): ?>
  <div class="notice-box">Списание не является продажей. Требуется право на расход.</div>
  <?php else: ?>
  <div class="notice-box">Приход и остаток будут проведены атомарно.</div>
  <?php endif; ?>

  <div class="card">
    <div class="form-group">
      <label class="form-label">Склад</label>
      <select id="warehouseSel" class="form-control" onchange="renderPreview()">
        <option value="">Выберите склад</option>
        <?php foreach ($warehouses as $w): ?>
          <option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label class="form-label">Товар</label>
      <div class="search-bar" style="margin-bottom:8px;">
        <span class="search-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
        </span>
        <input type="text" id="productSearch" placeholder="Название товара" autocomplete="off">
      </div>
      <div id="productResults"></div>
      <div id="selectedProduct" class="selected-box" style="display:none;">
        <div>
          <div id="selectedProductName" class="fw-700"></div>
          <div id="selectedProductStock" class="muted"></div>
        </div>
        <button type="button" class="btn btn-sm btn-secondary" onclick="clearProduct()">Сбросить</button>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Количество</label>
      <input type="text" id="quantity" class="form-control num-dot" inputmode="decimal" placeholder="0" oninput="renderPreview()">
    </div>

    <?php if ($direction === 'out'): ?>
    <div class="form-group">
      <label class="form-label">Причина</label>
      <select id="reason" class="form-control">
        <?php foreach ($reasonsOut as $r): ?>
          <option value="<?= htmlspecialchars($r) ?>"><?= htmlspecialchars($r) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Комментарий</label>
      <textarea id="notes" class="form-control" rows="2" placeholder="Необязательно"></textarea>
    </div>
    <?php else: ?>
    <div class="form-group">
      <label class="form-label">Комментарий</label>
      <textarea id="notes" class="form-control" rows="2" placeholder="Необязательно"></textarea>
      <input type="hidden" id="reason" value="Приход">
    </div>
    <?php endif; ?>
  </div>

  <div class="card" id="previewCard" style="display:none;">
    <div class="preview-row"><span>Текущий остаток</span><strong id="previewCurrent"></strong></div>
    <div class="preview-row preview-total"><span>Новый остаток</span><strong id="previewNew"></strong></div>
  </div>

  <div class="actions-row">
    <a href="/stock" class="btn btn-secondary">Отмена</a>
    <button type="button" class="btn btn-primary" id="submitBtn" onclick="submitAdjust()"><?= $direction === 'out' ? 'Списать' : 'Оприходовать' ?></button>
  </div>
</div>

<style>
.adjust-create .card { padding:14px; margin-bottom:12px; }
.notice-box { background:#fff7e6; color:#8a5a00; border-radius:12px; padding:12px; font-size:13px; margin-bottom:12px; }
.selected-box { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:12px; background:#f0fdf4; border-radius:12px; margin-top:8px; }
.product-result { display:block; width:100%; text-align:left; border:0; cursor:pointer; padding:12px; background:#fff; border-radius:12px; margin-bottom:8px; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.preview-row { display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid #eee; font-size:14px; }
.preview-row:last-child { border-bottom:0; }
.preview-total { color:#16845B; font-size:15px; }
.actions-row { display:grid; grid-template-columns:1fr 1.4fr; gap:10px; }
.actions-row .btn { min-height:48px; font-size:16px; font-weight:700; }
</style>

<script>
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
const direction = <?= json_encode($direction) ?>;
let selectedProduct = null;

function debounce(fn, ms = 300) {
  let t;
  return function (...args) { clearTimeout(t); t = setTimeout(() => fn.apply(this, args), ms); };
}
function parseNum(v) {
  let s = String(v ?? '').trim().replace(/\s/g, '').replace(',', '.');
  const n = Number(s);
  return Number.isFinite(n) ? n : 0;
}
function fmt(n) {
  return (Math.round(Number(n || 0) * 1000) / 1000).toString();
}
function html(s) {
  return String(s ?? '').replace(/[&<>"']/g, (ch) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
}
async function apiSearch(url, q) {
  const res = await fetch(`${url}?q=${encodeURIComponent(q)}`, {
    credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  });
  const data = await res.json().catch(() => []);
  if (!res.ok) throw new Error(data.error || 'Ошибка поиска');
  return Array.isArray(data) ? data : [];
}

function renderProductResults(list) {
  const target = document.getElementById('productResults');
  if (!list.length) { target.innerHTML = '<div class="muted" style="padding:8px;">Не найдено</div>'; return; }
  target.innerHTML = list.map((p) => `
    <button type="button" class="product-result" data-id="${p.id}">
      <strong>${html(p.name)}</strong><br><small class="muted">${html(p.unit || 'шт')}</small>
    </button>`).join('');
  target.querySelectorAll('[data-id]').forEach((node) => {
    node.addEventListener('click', () => {
      const p = list.find((x) => Number(x.id) === Number(node.dataset.id));
      if (p) selectProduct(p);
    });
  });
}
document.getElementById('productSearch').addEventListener('input', debounce(async function (e) {
  const q = e.target.value.trim();
  if (q.length < 1) { document.getElementById('productResults').innerHTML = ''; return; }
  try { renderProductResults(await apiSearch('/api/products/search', q)); } catch (err) {}
}, 300));

async function selectProduct(p) {
  selectedProduct = { id: Number(p.id), name: p.name, unit: p.unit || 'шт', stockByWarehouse: {} };
  document.getElementById('productSearch').value = '';
  document.getElementById('productResults').innerHTML = '';
  try {
    const res = await fetch(`/api/stock/products/${p.id}/balances`, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
    if (res.ok) {
      const data = await res.json();
      (data.balances || []).forEach((b) => { selectedProduct.stockByWarehouse[b.warehouse_id] = Number(b.quantity); });
    }
  } catch (err) {}
  renderProduct();
  renderPreview();
}
function clearProduct() {
  selectedProduct = null;
  renderProduct();
  renderPreview();
}
function renderProduct() {
  const box = document.getElementById('selectedProduct');
  if (!selectedProduct) { box.style.display = 'none'; return; }
  document.getElementById('selectedProductName').textContent = selectedProduct.name;
  document.getElementById('selectedProductStock').textContent = selectedProduct.unit;
  box.style.display = 'flex';
}

function currentStock() {
  if (!selectedProduct) return 0;
  const whId = document.getElementById('warehouseSel').value;
  return whId ? (selectedProduct.stockByWarehouse[whId] || 0) : 0;
}
function renderPreview() {
  const card = document.getElementById('previewCard');
  const qty = parseNum(document.getElementById('quantity').value);
  if (!selectedProduct || !document.getElementById('warehouseSel').value || qty <= 0) { card.style.display = 'none'; return; }
  const current = currentStock();
  const next = direction === 'out' ? current - qty : current + qty;
  document.getElementById('previewCurrent').textContent = fmt(current) + ' ' + selectedProduct.unit;
  document.getElementById('previewNew').textContent = fmt(next) + ' ' + selectedProduct.unit;
  card.style.display = 'block';
}

async function submitAdjust() {
  const warehouseId = Number(document.getElementById('warehouseSel').value);
  const qty = parseNum(document.getElementById('quantity').value);
  const reason = (document.getElementById('reason').value || '').trim();
  if (!selectedProduct) { alert('Выберите товар.'); return; }
  if (!warehouseId) { alert('Выберите склад.'); return; }
  if (qty <= 0) { alert('Укажите количество больше 0.'); return; }
  if (!reason) { alert('Укажите причину.'); return; }

  const payload = {
    direction,
    warehouse_id: warehouseId,
    product_id: selectedProduct.id,
    quantity: qty,
    reason,
    notes: (document.getElementById('notes')?.value || '').trim(),
  };

  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  btn.textContent = 'Сохранение...';
  try {
    const res = await fetch('/api/stock/adjust', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(payload),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка сохранения');
    window.location.href = '/stock/products/' + selectedProduct.id + '/movements';
  } catch (e) {
    alert(e.message || 'Ошибка сохранения');
    btn.disabled = false;
    btn.textContent = direction === 'out' ? 'Списать' : 'Оприходовать';
  }
}
</script>
