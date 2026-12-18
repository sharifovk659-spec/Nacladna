<div class="module-toolbar">
  <a href="/agents/<?= (int)$agent['id'] ?>" class="btn btn-secondary btn-sm">← Агент</a>
</div>

<?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Остаток у агента: <?= htmlspecialchars($agent['display_name'] ?? '') ?></h3>
  <?php if (empty($balances)): ?>
  <div class="empty-state"><div class="empty-text">У агента пока нет товара</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Товар</th><th>Количество</th><th>Ед.</th><th>Себест.</th></tr></thead>
    <tbody>
    <?php foreach ($balances as $b): ?>
      <tr>
        <td><?= htmlspecialchars($b['product_name']) ?></td>
        <td><?= rtrim(rtrim(number_format((float)$b['quantity'], 3, '.', ''), '0'), '.') ?></td>
        <td><?= htmlspecialchars($b['unit']) ?></td>
        <td><?= $b['avg_cost'] !== null ? number_format((float)$b['avg_cost'], 2) : '—' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php if ($canManage): ?>
<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Передать товар агенту</h3>
  <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/stock/handover" id="handoverForm">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= htmlspecialchars(bin2hex(random_bytes(16))) ?>">
    <div class="form-group">
      <label class="form-label">Склад</label>
      <select name="warehouse_id" class="form-control" required>
        <?php foreach ($warehouses as $w): ?>
        <option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Товар (поиск)</label>
      <div class="search-bar" style="margin-bottom:8px;">
        <span class="search-icon">🔍</span>
        <input type="text" id="hoProductSearch" placeholder="Начните вводить название..." autocomplete="off">
      </div>
      <div id="hoProductResults"></div>
    </div>
    <div id="hoCartList" class="mobile-list"></div>
    <input type="hidden" name="items_json" id="hoItemsJson" value="[]">
    <button type="submit" class="btn btn-primary" style="width:100%;" id="hoSubmit" disabled>Создать документ передачи</button>
  </form>
</div>

<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Вернуть товар от агента на склад</h3>
  <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/stock/return" id="returnForm">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= htmlspecialchars(bin2hex(random_bytes(16))) ?>">
    <div class="form-group">
      <label class="form-label">Склад</label>
      <select name="warehouse_id" class="form-control" required>
        <?php foreach ($warehouses as $w): ?>
        <option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if (empty($balances)): ?>
    <p class="muted">Нет товара для возврата.</p>
    <?php else: ?>
    <div id="retCartList">
      <?php foreach ($balances as $b): ?>
      <div class="form-group">
        <label class="form-label"><?= htmlspecialchars($b['product_name']) ?> (есть: <?= rtrim(rtrim(number_format((float)$b['quantity'], 3, '.', ''), '0'), '.') ?>)</label>
        <input type="number" step="0.001" min="0" max="<?= htmlspecialchars((string)$b['quantity']) ?>" class="form-control ret-qty" data-product-id="<?= (int)$b['product_id'] ?>" value="0">
      </div>
      <?php endforeach; ?>
    </div>
    <input type="hidden" name="items_json" id="retItemsJson" value="[]">
    <button type="submit" class="btn btn-secondary" style="width:100%;" id="retSubmit">Оформить возврат</button>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>

<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Документы передачи</h3>
  <?php if (empty($transfers)): ?>
  <div class="empty-state"><div class="empty-text">Пока нет документов</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>№</th><th>Склад</th><th>Направление</th><th>Статус</th><th>Создан</th></tr></thead>
    <tbody>
    <?php foreach ($transfers as $t): ?>
      <tr>
        <td><?= htmlspecialchars($t['doc_number']) ?></td>
        <td><?= htmlspecialchars($t['warehouse_name']) ?></td>
        <td><?= $t['direction'] === 'handover' ? 'Передача' : 'Возврат' ?></td>
        <td><span class="badge badge-<?= $t['status'] === 'confirmed' ? 'active' : ($t['status'] === 'cancelled' ? 'inactive' : 'partial') ?>"><?= htmlspecialchars($t['status']) ?></span></td>
        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$t['created_at']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="margin-bottom:8px;">История движения товара</h3>
  <?php if (empty($movements)): ?>
  <div class="empty-state"><div class="empty-text">Движений пока нет</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Товар</th><th>Тип</th><th>Кол-во</th><th>Остаток после</th><th>Дата</th></tr></thead>
    <tbody>
    <?php foreach ($movements as $m):
      $typeLabel = ['handover_in' => 'Получено', 'return_out' => 'Возврат', 'sale_out' => 'Продано'][$m['movement_type']] ?? $m['movement_type'];
    ?>
      <tr>
        <td><?= htmlspecialchars($m['product_name']) ?></td>
        <td><?= htmlspecialchars($typeLabel) ?></td>
        <td><?= htmlspecialchars((string)$m['qty_signed']) ?></td>
        <td><?= htmlspecialchars((string)$m['balance_after']) ?></td>
        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$m['created_at']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php if ($canManage): ?>
<script>
(function () {
  var cart = [];
  var searchInput = document.getElementById('hoProductSearch');
  var resultsBox = document.getElementById('hoProductResults');
  var cartList = document.getElementById('hoCartList');
  var itemsJson = document.getElementById('hoItemsJson');
  var submitBtn = document.getElementById('hoSubmit');

  function escHtml(s) { return String(s).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); }

  function renderCart() {
    cartList.innerHTML = cart.map(function (it, idx) {
      return '<div class="list-item"><div class="list-item-body"><div class="list-item-title">' + escHtml(it.name) + '</div></div>' +
        '<input type="number" step="0.001" min="0.001" value="' + it.quantity + '" style="width:90px" data-idx="' + idx + '">' +
        '<button type="button" class="btn btn-sm btn-secondary" data-remove="' + idx + '">✕</button></div>';
    }).join('');
    cartList.querySelectorAll('input[data-idx]').forEach(function (inp) {
      inp.addEventListener('change', function () {
        cart[parseInt(inp.getAttribute('data-idx'), 10)].quantity = parseFloat(inp.value) || 0;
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
    itemsJson.value = JSON.stringify(cart.map(function (it) { return { product_id: it.id, quantity: it.quantity }; }));
    submitBtn.disabled = cart.length === 0;
  }

  var debounceTimer = null;
  searchInput.addEventListener('input', function () {
    clearTimeout(debounceTimer);
    var q = searchInput.value.trim();
    debounceTimer = setTimeout(function () {
      fetch('/api/products/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (list) {
          if (!Array.isArray(list) || !list.length) { resultsBox.innerHTML = '<div class="muted" style="padding:8px;">Ничего не найдено</div>'; return; }
          resultsBox.innerHTML = list.map(function (p) {
            return '<div data-id="' + p.id + '" data-name="' + escHtml(p.name) + '" style="display:flex; justify-content:space-between; align-items:center; padding:8px; border-radius:10px; background:#fff; margin-bottom:6px; box-shadow:0 1px 4px rgba(0,0,0,.06); cursor:pointer;">' +
              '<span>' + escHtml(p.name) + '</span><span class="muted">' + (p.stock_quantity ?? '0') + ' ' + escHtml(p.unit || '') + '</span></div>';
          }).join('');
          resultsBox.querySelectorAll('[data-id]').forEach(function (el) {
            el.addEventListener('click', function () {
              cart.push({ id: parseInt(el.getAttribute('data-id'), 10), name: el.getAttribute('data-name'), quantity: 1 });
              renderCart();
              resultsBox.innerHTML = '';
              searchInput.value = '';
            });
          });
        });
    }, 300);
  });

  var retInputs = document.querySelectorAll('.ret-qty');
  var retForm = document.getElementById('returnForm');
  if (retForm) {
    retForm.addEventListener('submit', function () {
      var items = [];
      retInputs.forEach(function (inp) {
        var qty = parseFloat(inp.value) || 0;
        if (qty > 0) {
          items.push({ product_id: parseInt(inp.getAttribute('data-product-id'), 10), quantity: qty });
        }
      });
      document.getElementById('retItemsJson').value = JSON.stringify(items);
    });
  }
})();
</script>
<?php endif; ?>
