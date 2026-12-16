<?php
$defaultWarehouseName = $warehouse['name'] ?? 'Основной склад';
$preSupplier = $preSupplier ?? null;
?>
<div class="purchase-create">
  <div class="card">
    <div class="form-group">
      <label class="form-label">Поставщик</label>
      <div class="search-bar" style="margin-bottom:8px;">
        <span class="search-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
        </span>
        <input type="text" id="supplierSearch" placeholder="Название поставщика" autocomplete="off">
      </div>
      <div id="supplierResults"></div>
      <div id="selectedSupplier" class="selected-box" style="display:none;">
        <div>
          <div id="selectedSupplierName" class="fw-700"></div>
          <div id="selectedSupplierPhone" class="muted"></div>
        </div>
        <button type="button" class="btn btn-sm btn-secondary" onclick="clearSupplier()">Сбросить</button>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Склад</label>
      <input type="text" class="form-control" value="<?= htmlspecialchars($defaultWarehouseName) ?>" disabled>
    </div>

    <div class="form-group">
      <label class="form-label">Условия</label>
      <select id="paymentTerms" class="form-control">
        <option value="credit">В долг</option>
        <option value="paid">Оплачено сразу</option>
      </select>
    </div>
  </div>

  <div class="card">
    <div class="section-heading">
      <h3>Товары</h3>
      <button type="button" class="link-btn" onclick="toggleProductPicker()">+ Добавить товар</button>
    </div>
    <div id="productPicker" class="card" style="display:none; box-shadow:none; padding:0;">
      <div class="search-bar" style="margin-bottom:8px;">
        <span class="search-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
        </span>
        <input type="text" id="productSearch" placeholder="Название товара" autocomplete="off">
      </div>
      <div id="productResults"></div>
    </div>
    <div id="cartItems" class="cart-list"></div>
    <div id="cartEmpty" class="empty-state compact-empty">
      <div class="empty-text">Товары пока не добавлены</div>
    </div>
  </div>

  <div class="card">
    <div class="form-group">
      <label class="form-label">Скидка (сумма)</label>
      <input type="text" id="discountAmount" class="form-control num-dot" inputmode="decimal" value="0.00" oninput="renderTotals()">
    </div>
    <div class="form-group">
      <label class="form-label">Примечание</label>
      <textarea id="notes" class="form-control" rows="2" placeholder="Необязательно"></textarea>
    </div>
  </div>

  <div class="total-banner">
    <div class="total-banner-label">Всего</div>
    <div class="total-banner-value" id="totalLabel">0.00 с.</div>
  </div>

  <div class="actions-row">
    <a href="/purchases" class="btn btn-secondary">Отмена</a>
    <button type="button" class="btn btn-primary" id="submitBtn" onclick="submitPurchase()">Создать закупку</button>
  </div>
</div>

<style>
.purchase-create .card { padding:14px; margin-bottom:12px; }
.purchase-create .section-heading { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; }
.link-btn { background:none; border:0; color:#16845B; font-weight:700; font-size:14px; cursor:pointer; padding:0; }
.selected-box { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:12px; background:#f0fdf4; border-radius:12px; margin-top:8px; }
.supplier-result, .product-result { display:block; width:100%; text-align:left; border:0; cursor:pointer; padding:12px; background:#fff; border-radius:12px; margin-bottom:8px; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.product-result { display:flex; justify-content:space-between; gap:10px; align-items:flex-start; }
.cart-list { display:flex; flex-direction:column; gap:10px; }
.cart-row { background:#fff; border-radius:14px; padding:12px; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.cart-name { font-weight:700; font-size:15px; color:#111827; }
.cart-unit { font-size:13px; color:#9ca3af; margin-top:2px; }
.cart-fields { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-top:10px; }
.cart-fields label { font-size:12px; color:#61746A; display:block; margin-bottom:4px; }
.cart-fields input { width:100%; min-height:40px; border:1.5px solid #e5e7eb; border-radius:10px; padding:0 10px; font-size:15px; }
.cart-line { font-weight:800; font-size:14px; margin-top:8px; text-align:right; }
.cart-remove { border:0; background:none; color:#9ca3af; font-size:12px; cursor:pointer; margin-top:6px; padding:0; }
.compact-empty { padding:24px 12px; }
.total-banner { background:#16845B; color:#fff; border-radius:14px; padding:16px; margin-bottom:12px; }
.total-banner-label { font-size:13px; opacity:.85; margin-bottom:4px; }
.total-banner-value { font-size:24px; font-weight:800; }
.actions-row { display:grid; grid-template-columns:1fr 1.4fr; gap:10px; }
.actions-row .btn { min-height:48px; font-size:16px; font-weight:700; }
</style>

<script>
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
const preSupplier = <?= json_encode($preSupplier ? ['id' => (int)$preSupplier['id'], 'name' => $preSupplier['name'], 'phone' => $preSupplier['phone']] : null, JSON_UNESCAPED_UNICODE) ?>;
const cart = {};
let selectedSupplierId = null;
let selectedSupplierData = null;
let pickerOpen = false;

function debounce(fn, ms = 300) {
  let t;
  return function (...args) { clearTimeout(t); t = setTimeout(() => fn.apply(this, args), ms); };
}
function parseNum(v) {
  let s = String(v ?? '').trim().replace(/\s/g, '').replace(',', '.');
  const n = Number(s);
  return Number.isFinite(n) ? n : 0;
}
function money(v) {
  const n = Number(v || 0);
  const parts = n.toFixed(2).split('.');
  parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return parts.join('.') + ' с.';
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

function renderSupplier() {
  const box = document.getElementById('selectedSupplier');
  if (!selectedSupplierData) { box.style.display = 'none'; return; }
  document.getElementById('selectedSupplierName').textContent = selectedSupplierData.name;
  document.getElementById('selectedSupplierPhone').textContent = selectedSupplierData.phone || 'Без телефона';
  box.style.display = 'flex';
}
function selectSupplier(s) {
  selectedSupplierId = Number(s.id);
  selectedSupplierData = s;
  document.getElementById('supplierResults').innerHTML = '';
  document.getElementById('supplierSearch').value = s.name || '';
  renderSupplier();
}
function clearSupplier() {
  selectedSupplierId = null;
  selectedSupplierData = null;
  document.getElementById('supplierSearch').value = '';
  renderSupplier();
}
function renderSupplierResults(list) {
  const target = document.getElementById('supplierResults');
  if (!list.length) { target.innerHTML = '<div class="muted" style="padding:8px;">Не найдено</div>'; return; }
  target.innerHTML = list.map((s) => `
    <button type="button" class="supplier-result" data-id="${s.id}">
      <strong>${html(s.name)}</strong><br><small class="muted">${html(s.phone || '—')}</small>
    </button>`).join('');
  target.querySelectorAll('[data-id]').forEach((node) => {
    node.addEventListener('click', () => {
      const s = list.find((x) => Number(x.id) === Number(node.dataset.id));
      if (s) selectSupplier(s);
    });
  });
}
document.getElementById('supplierSearch').addEventListener('input', debounce(async function (e) {
  const q = e.target.value.trim();
  if (q.length < 1) { document.getElementById('supplierResults').innerHTML = ''; return; }
  try { renderSupplierResults(await apiSearch('/api/suppliers/search', q)); } catch (err) {}
}, 300));

function toggleProductPicker(force) {
  pickerOpen = typeof force === 'boolean' ? force : !pickerOpen;
  document.getElementById('productPicker').style.display = pickerOpen ? 'block' : 'none';
  if (pickerOpen) document.getElementById('productSearch').focus();
}
function renderProductResults(list) {
  const target = document.getElementById('productResults');
  if (!list.length) { target.innerHTML = '<div class="muted" style="padding:8px;">Не найдено</div>'; return; }
  target.innerHTML = list.map((p) => `
    <button type="button" class="product-result" data-id="${p.id}">
      <div><strong>${html(p.name)}</strong><br><small class="muted">${html(p.unit || 'шт')}</small></div>
    </button>`).join('');
  target.querySelectorAll('[data-id]').forEach((node) => {
    node.addEventListener('click', () => {
      const p = list.find((x) => Number(x.id) === Number(node.dataset.id));
      if (p) addToCart(p);
    });
  });
}
document.getElementById('productSearch').addEventListener('input', debounce(async function (e) {
  const q = e.target.value.trim();
  if (q.length < 1) { document.getElementById('productResults').innerHTML = ''; return; }
  try { renderProductResults(await apiSearch('/api/products/search', q)); } catch (err) {}
}, 300));

function addToCart(product) {
  const id = Number(product.id);
  if (!cart[id]) {
    cart[id] = { id, name: product.name, unit: product.unit || 'шт', qty: 1, cost: 0 };
  }
  document.getElementById('productSearch').value = '';
  document.getElementById('productResults').innerHTML = '';
  toggleProductPicker(false);
  renderAll();
}
function removeItem(id) { delete cart[id]; renderAll(); }
function updateQty(id, v) { if (cart[id]) { cart[id].qty = Math.max(0.001, parseNum(v)); renderAll(); } }
function updateCost(id, v) { if (cart[id]) { cart[id].cost = Math.max(0, parseNum(v)); renderAll(); } }

function lineTotal(item) { return Number(item.qty || 0) * Number(item.cost || 0); }
function cartSubtotal() { return Object.values(cart).reduce((sum, i) => sum + lineTotal(i), 0); }
function renderItems() {
  const items = Object.values(cart);
  document.getElementById('cartEmpty').style.display = items.length ? 'none' : 'block';
  document.getElementById('cartItems').innerHTML = items.map((item) => `
    <div class="cart-row">
      <div class="cart-name">${html(item.name)}</div>
      <div class="cart-unit">${html(item.unit)}</div>
      <div class="cart-fields">
        <div><label>Количество</label><input type="text" inputmode="decimal" value="${item.qty}" onchange="updateQty(${item.id}, this.value)"></div>
        <div><label>Цена закупки</label><input type="text" inputmode="decimal" value="${item.cost}" onchange="updateCost(${item.id}, this.value)"></div>
      </div>
      <div class="cart-line">${money(lineTotal(item))}</div>
      <button type="button" class="cart-remove" onclick="removeItem(${item.id})">Удалить</button>
    </div>`).join('');
}
function renderTotals() {
  const discount = Math.max(0, parseNum(document.getElementById('discountAmount').value));
  const total = Math.max(0, cartSubtotal() - discount);
  document.getElementById('totalLabel').textContent = money(total);
}
function renderAll() { renderSupplier(); renderItems(); renderTotals(); }

async function submitPurchase() {
  if (!selectedSupplierId) { alert('Выберите поставщика.'); return; }
  const items = Object.values(cart);
  if (!items.length) { alert('Добавьте хотя бы один товар.'); return; }
  if (items.some((i) => Number(i.qty) <= 0 || Number(i.cost) < 0)) { alert('Проверьте количество и цену закупки.'); return; }

  const payload = {
    supplier_id: selectedSupplierId,
    items: items.map((i) => ({ product_id: i.id, product_name: i.name, unit: i.unit, quantity: Number(i.qty), unit_cost: Number(i.cost) })),
    discount_amount: Math.max(0, parseNum(document.getElementById('discountAmount').value)),
    payment_terms: document.getElementById('paymentTerms').value,
    notes: document.getElementById('notes').value.trim(),
    idempotency_key: window.crypto?.randomUUID ? window.crypto.randomUUID() : String(Date.now()),
  };

  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  btn.textContent = 'Сохранение...';
  try {
    const res = await fetch('/api/purchases', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(payload),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка сохранения');
    window.location.href = '/purchases/' + data.id;
  } catch (e) {
    alert(e.message || 'Ошибка сохранения');
    btn.disabled = false;
    btn.textContent = 'Создать закупку';
  }
}

if (preSupplier) {
  selectSupplier(preSupplier);
}
renderAll();
</script>
