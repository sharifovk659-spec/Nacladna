<?php
$warehouses = $warehouses ?? [];
?>
<div class="transfer-create">
  <div class="card">
    <div class="form-group">
      <label class="form-label">Откуда</label>
      <select id="fromWarehouse" class="form-control" onchange="onWarehouseChange()">
        <option value="">Выберите склад</option>
        <?php foreach ($warehouses as $w): ?>
          <option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Куда</label>
      <select id="toWarehouse" class="form-control" onchange="onWarehouseChange()">
        <option value="">Выберите склад</option>
        <?php foreach ($warehouses as $w): ?>
          <option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <div class="card">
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
  </div>

  <div class="card" id="previewCard" style="display:none;">
    <div class="section-heading"><h3>После операции</h3></div>
    <div class="preview-row"><span id="previewFromName"></span><strong id="previewFromValue"></strong></div>
    <div class="preview-row"><span id="previewToName"></span><strong id="previewToValue"></strong></div>
    <div class="preview-row preview-total"><span>Всего</span><strong id="previewTotal"></strong></div>
  </div>

  <div class="actions-row">
    <a href="/stock" class="btn btn-secondary">Отмена</a>
    <button type="button" class="btn btn-primary" id="submitBtn" onclick="submitTransfer()">Провести</button>
  </div>
</div>

<style>
.transfer-create .card { padding:14px; margin-bottom:12px; }
.transfer-create .section-heading { margin-bottom:10px; }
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
  const fromId = document.getElementById('fromWarehouse').value;
  const stock = fromId ? (selectedProduct.stockByWarehouse[fromId] || 0) : null;
  document.getElementById('selectedProductStock').textContent = stock !== null ? `Остаток: ${fmt(stock)} ${selectedProduct.unit}` : selectedProduct.unit;
  box.style.display = 'flex';
}
function onWarehouseChange() { renderProduct(); renderPreview(); }

function renderPreview() {
  const fromSel = document.getElementById('fromWarehouse');
  const toSel = document.getElementById('toWarehouse');
  const qty = parseNum(document.getElementById('quantity').value);
  const card = document.getElementById('previewCard');
  if (!selectedProduct || !fromSel.value || !toSel.value || qty <= 0) { card.style.display = 'none'; return; }
  const fromStock = selectedProduct.stockByWarehouse[fromSel.value] || 0;
  const toStock = selectedProduct.stockByWarehouse[toSel.value] || 0;
  document.getElementById('previewFromName').textContent = fromSel.options[fromSel.selectedIndex].text;
  document.getElementById('previewFromValue').textContent = fmt(fromStock - qty) + ' ' + selectedProduct.unit;
  document.getElementById('previewToName').textContent = toSel.options[toSel.selectedIndex].text;
  document.getElementById('previewToValue').textContent = fmt(toStock + qty) + ' ' + selectedProduct.unit;
  document.getElementById('previewTotal').textContent = fmt(fromStock + toStock) + ' ' + selectedProduct.unit;
  card.style.display = 'block';
}

async function submitTransfer() {
  const fromId = Number(document.getElementById('fromWarehouse').value);
  const toId = Number(document.getElementById('toWarehouse').value);
  const qty = parseNum(document.getElementById('quantity').value);
  if (!selectedProduct) { alert('Выберите товар.'); return; }
  if (!fromId || !toId) { alert('Выберите оба склада.'); return; }
  if (fromId === toId) { alert('Склады должны отличаться.'); return; }
  if (qty <= 0) { alert('Укажите количество больше 0.'); return; }

  const payload = {
    from_warehouse_id: fromId,
    to_warehouse_id: toId,
    product_id: selectedProduct.id,
    quantity: qty,
    idempotency_key: window.crypto?.randomUUID ? window.crypto.randomUUID() : String(Date.now()),
  };

  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  btn.textContent = 'Проведение...';
  try {
    const res = await fetch('/api/stock/transfers', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(payload),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка проведения');
    window.location.href = '/stock';
  } catch (e) {
    alert(e.message || 'Ошибка проведения');
    btn.disabled = false;
    btn.textContent = 'Провести';
  }
}
</script>
