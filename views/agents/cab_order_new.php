<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent/orders" class="btn btn-secondary btn-sm">← Заказы</a>
  </div>

  <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <?php if (empty($clients)): ?>
  <div class="card agent-cab-card"><div class="empty-text">Вам не назначены клиенты. Обратитесь к владельцу.</div></div>
  <?php else: ?>
  <form method="POST" action="/agent/orders" id="orderForm">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= htmlspecialchars(bin2hex(random_bytes(16))) ?>">
    <div class="card agent-cab-card">
      <div class="form-group">
        <label class="form-label">Клиент</label>
        <select name="client_id" class="form-control" required>
          <option value="">Выберите клиента</option>
          <?php foreach ($clients as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="card agent-cab-card">
      <div class="form-group">
        <label class="form-label">Товар (поиск)</label>
        <div class="search-bar" style="margin-bottom:8px;">
          <span class="search-icon">🔍</span>
          <input type="text" id="opProductSearch" placeholder="Начните вводить название..." autocomplete="off">
        </div>
        <div id="opProductResults"></div>
      </div>
      <div id="opCartList" class="mobile-list"></div>
      <input type="hidden" name="items_json" id="opItemsJson" value="[]">
    </div>

    <button type="submit" class="btn btn-primary btn-full" id="opSubmit" disabled>Создать заказ</button>
  </form>
  <?php endif; ?>
</div>

<script>
(function () {
  var cart = [];
  var searchInput = document.getElementById('opProductSearch');
  var resultsBox = document.getElementById('opProductResults');
  var cartList = document.getElementById('opCartList');
  var itemsJson = document.getElementById('opItemsJson');
  var submitBtn = document.getElementById('opSubmit');
  if (!searchInput) { return; }

  function escHtml(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

  function renderCart() {
    cartList.innerHTML = cart.map(function (it, idx) {
      return '<div class="list-item"><div class="list-item-body"><div class="list-item-title">' + escHtml(it.name) + '</div></div>' +
        '<input type="number" step="0.001" min="0.001" value="' + it.quantity + '" style="width:70px" data-idx="' + idx + '" data-field="quantity">' +
        '<input type="number" step="0.01" min="0" value="' + it.unit_price + '" style="width:80px" data-idx="' + idx + '" data-field="unit_price">' +
        '<button type="button" class="btn btn-secondary btn-sm" data-remove="' + idx + '">✕</button></div>';
    }).join('');
    cartList.querySelectorAll('input[data-idx]').forEach(function (inp) {
      inp.addEventListener('change', function () {
        var idx = parseInt(inp.getAttribute('data-idx'), 10);
        cart[idx][inp.getAttribute('data-field')] = parseFloat(inp.value) || 0;
        syncJson();
      });
    });
    cartList.querySelectorAll('button[data-remove]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        cart.splice(parseInt(btn.getAttribute('data-remove'), 10), 1);
        renderCart();
      });
    });
    syncJson();
  }

  function syncJson() {
    itemsJson.value = JSON.stringify(cart.map(function (it) {
      return { product_id: it.id, quantity: it.quantity, unit_price: it.unit_price };
    }));
    submitBtn.disabled = cart.length === 0;
  }

  var debounceTimer = null;
  searchInput.addEventListener('input', function () {
    clearTimeout(debounceTimer);
    var q = searchInput.value.trim();
    debounceTimer = setTimeout(function () {
      fetch('/agent/orders/search-products?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (list) {
          if (!Array.isArray(list) || !list.length) { resultsBox.innerHTML = '<div class="muted" style="padding:8px;">Ничего не найдено</div>'; return; }
          resultsBox.innerHTML = list.map(function (p) {
            return '<div data-id="' + p.id + '" data-name="' + escHtml(p.name) + '" data-price="' + p.sale_price + '" style="display:flex; justify-content:space-between; align-items:center; padding:8px; border-radius:10px; background:#fff; margin-bottom:6px; box-shadow:0 1px 4px rgba(0,0,0,.06); cursor:pointer;">' +
              '<span>' + escHtml(p.name) + '</span><span class="muted">' + (p.sale_price ?? '0') + '</span></div>';
          }).join('');
          resultsBox.querySelectorAll('[data-id]').forEach(function (el) {
            el.addEventListener('click', function () {
              cart.push({
                id: parseInt(el.getAttribute('data-id'), 10),
                name: el.getAttribute('data-name'),
                quantity: 1,
                unit_price: parseFloat(el.getAttribute('data-price')) || 0,
              });
              renderCart();
              resultsBox.innerHTML = '';
              searchInput.value = '';
            });
          });
        });
    }, 250);
  });
})();
</script>
