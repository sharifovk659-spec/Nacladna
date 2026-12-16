<?php $warehouses = $warehouses ?? []; ?>
<div id="jsError" class="alert alert-error" style="display:none;"></div>

<div class="card">
  <div class="form-group">
    <label class="form-label">Склад</label>
    <select id="warehouseSel" class="form-control">
      <option value="">Выберите склад</option>
      <?php foreach ($warehouses as $w): ?>
        <option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="form-group">
    <label class="form-label">Охват</label>
    <div class="scope-toggle">
      <button type="button" class="scope-btn active" data-scope="partial" onclick="setScope('partial')">Частичная</button>
      <button type="button" class="scope-btn" data-scope="full" onclick="setScope('full')">Полная (весь склад)</button>
    </div>
  </div>

  <div class="form-group" id="productPicker">
    <label class="form-label">Товары для пересчёта</label>
    <div class="search-bar" style="margin-bottom:8px;">
      <span class="search-icon">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
      </span>
      <input type="text" id="productSearch" placeholder="Название товара" autocomplete="off">
    </div>
    <div id="productResults"></div>
    <div id="selectedList"></div>
  </div>
  <div class="notice-box" id="fullNotice" style="display:none;">Будут пересчитаны все товары с остатком на выбранном складе.</div>

  <div class="form-group">
    <label class="form-label">Комментарий</label>
    <textarea id="notes" class="form-control" rows="2" placeholder="Необязательно"></textarea>
  </div>
</div>

<div class="actions-row">
  <a href="/inventory" class="btn btn-secondary">Отмена</a>
  <button type="button" class="btn btn-primary" id="submitBtn" onclick="submitInventory()">Создать</button>
</div>

<style>
.scope-toggle { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
.scope-btn { padding:10px; border-radius:10px; border:1px solid #DCE4E0; background:#fff; font-size:13px; font-weight:600; color:#61746A; cursor:pointer; }
.scope-btn.active { background:#16845B; border-color:#16845B; color:#fff; }
.notice-box { background:#fff7e6; color:#8a5a00; border-radius:12px; padding:12px; font-size:13px; margin-bottom:12px; }
.product-result { display:block; width:100%; text-align:left; border:0; cursor:pointer; padding:12px; background:#fff; border-radius:12px; margin-bottom:8px; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.picked-item { display:flex; justify-content:space-between; align-items:center; padding:10px 12px; background:#f0fdf4; border-radius:10px; margin-bottom:6px; }
.actions-row { display:grid; grid-template-columns:1fr 1.4fr; gap:10px; }
.actions-row .btn { min-height:48px; font-size:16px; font-weight:700; }
</style>

<script>
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
let scope = 'partial';
let picked = new Map();

function html(s) { return String(s ?? '').replace(/[&<>"']/g, (ch) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch])); }
function debounce(fn, ms = 300) { let t; return function (...args) { clearTimeout(t); t = setTimeout(() => fn.apply(this, args), ms); }; }

function setScope(s) {
  scope = s;
  document.querySelectorAll('.scope-btn').forEach((b) => b.classList.toggle('active', b.dataset.scope === s));
  document.getElementById('productPicker').style.display = s === 'full' ? 'none' : 'block';
  document.getElementById('fullNotice').style.display = s === 'full' ? 'block' : 'none';
}

document.getElementById('productSearch').addEventListener('input', debounce(async function (e) {
  const q = e.target.value.trim();
  const target = document.getElementById('productResults');
  if (q.length < 1) { target.innerHTML = ''; return; }
  const res = await fetch(`/api/products/search?q=${encodeURIComponent(q)}`, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
  const list = await res.json().catch(() => []);
  if (!Array.isArray(list) || !list.length) { target.innerHTML = '<div class="muted" style="padding:8px;">Не найдено</div>'; return; }
  target.innerHTML = list.map((p) => `<button type="button" class="product-result" data-id="${p.id}" data-name="${html(p.name)}"><strong>${html(p.name)}</strong></button>`).join('');
  target.querySelectorAll('[data-id]').forEach((node) => {
    node.addEventListener('click', () => {
      picked.set(Number(node.dataset.id), node.dataset.name);
      document.getElementById('productSearch').value = '';
      target.innerHTML = '';
      renderPicked();
    });
  });
}, 300));

function renderPicked() {
  const box = document.getElementById('selectedList');
  box.innerHTML = Array.from(picked.entries()).map(([id, name]) => `
    <div class="picked-item"><span>${html(name)}</span>
      <button type="button" class="btn btn-sm btn-secondary" onclick="removePicked(${id})">×</button>
    </div>`).join('');
}
function removePicked(id) { picked.delete(id); renderPicked(); }

function showError(msg) {
  const box = document.getElementById('jsError');
  box.textContent = msg;
  box.style.display = 'block';
}

async function submitInventory() {
  const warehouseId = Number(document.getElementById('warehouseSel').value);
  if (!warehouseId) { showError('Выберите склад.'); return; }
  if (scope === 'partial' && picked.size === 0) { showError('Добавьте хотя бы один товар.'); return; }

  const payload = {
    warehouse_id: warehouseId,
    scope,
    product_ids: Array.from(picked.keys()),
    notes: document.getElementById('notes').value.trim(),
  };

  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  btn.textContent = 'Создание...';
  try {
    const res = await fetch('/api/inventory', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(payload),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка создания');
    window.location.href = '/inventory/' + data.id;
  } catch (e) {
    showError(e.message || 'Ошибка создания');
    btn.disabled = false;
    btn.textContent = 'Создать';
  }
}
</script>
