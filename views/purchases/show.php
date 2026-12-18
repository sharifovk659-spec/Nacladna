<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
$statusLabels = ['draft' => 'Черновик', 'confirmed' => 'Подтверждена', 'cancelled' => 'Отменена'];
$canConfirm = $canConfirm ?? false;
$canCancel  = $canCancel ?? false;
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<div id="jsError" class="alert alert-error" style="display:none;"></div>

<div class="module-toolbar">
  <a href="/purchases" class="btn btn-secondary btn-sm">← Закупки</a>
  <span class="badge badge-<?= $purchase['status'] === 'confirmed' ? 'active' : ($purchase['status'] === 'cancelled' ? 'inactive' : 'warning') ?>">
    <?= htmlspecialchars($statusLabels[$purchase['status']] ?? $purchase['status']) ?>
  </span>
</div>

<div class="card">
  <div class="card-row"><span>Номер</span><strong><?= htmlspecialchars($purchase['purchase_number']) ?></strong></div>
  <div class="card-row"><span>Поставщик</span><strong><a href="/suppliers/<?= (int)$purchase['supplier_id'] ?>"><?= htmlspecialchars($purchase['supplier_name']) ?></a></strong></div>
  <div class="card-row"><span>Склад</span><strong><?= htmlspecialchars($purchase['warehouse_name']) ?></strong></div>
  <div class="card-row"><span>Условия</span><strong><?= $purchase['payment_terms'] === 'credit' ? 'В долг' : 'Оплачено сразу' ?></strong></div>
</div>

<div class="card">
  <h3 style="margin-bottom:10px;">Товары</h3>
  <div class="mobile-list">
  <?php foreach ($purchase['items'] as $it): ?>
    <div class="list-item" style="cursor:default;">
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($it['product_name']) ?></div>
        <div class="list-item-sub"><?= rtrim(rtrim(number_format((float)$it['quantity'], 3, '.', ''), '0'), '.') ?> <?= htmlspecialchars($it['unit']) ?> × <?= number_format((float)$it['unit_cost'], 2, '.', ' ') ?> с.</div>
      </div>
      <div class="list-item-right"><strong><?= number_format((float)$it['line_total'], 2, '.', ' ') ?> с.</strong></div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="card-row"><span>Сумма</span><strong><?= number_format((float)$purchase['subtotal'], 2, '.', ' ') ?> с.</strong></div>
  <?php if ((float)$purchase['discount_amount'] > 0): ?>
  <div class="card-row"><span>Скидка</span><strong>−<?= number_format((float)$purchase['discount_amount'], 2, '.', ' ') ?> с.</strong></div>
  <?php endif; ?>
  <div class="card-row"><span>Долг поставщику</span><strong><?= $purchase['payment_terms'] === 'credit' ? number_format((float)$purchase['total_amount'], 2, '.', ' ') . ' с.' : '0.00 с.' ?></strong></div>
</div>

<div class="total-banner">
  <div class="total-banner-label">Всего</div>
  <div class="total-banner-value"><?= number_format((float)$purchase['total_amount'], 2, '.', ' ') ?> с.</div>
</div>

<?php if ($canConfirm || $canCancel): ?>
<div class="actions-row">
  <?php if ($canCancel): ?><button type="button" class="btn btn-secondary" onclick="cancelPurchase()">Отменить</button><?php endif; ?>
  <?php if ($canConfirm): ?><button type="button" class="btn btn-primary" id="confirmBtn" onclick="confirmPurchase()">Принять товар</button><?php endif; ?>
</div>
<?php endif; ?>

<div class="actions-row">
  <a href="/purchases/<?= (int)$purchase['id'] ?>/pdf" target="_blank" class="btn btn-secondary">📄 Скачать PDF</a>
  <a href="/purchases/<?= (int)$purchase['id'] ?>/pdf" target="_blank" class="btn btn-secondary">🖨 Печать</a>
  <button type="button" class="btn btn-secondary" onclick="sendPurchaseTelegram(<?= (int)$purchase['id'] ?>, this)">✈ Telegram</button>
  <span id="purchaseTelegramStatus" style="font-size:13px;color:#374151;"></span>
</div>

<script>
async function sendPurchaseTelegram(id, btn) {
  const statusEl = document.getElementById('purchaseTelegramStatus');
  const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
  btn.disabled = true;
  if (statusEl) statusEl.textContent = 'Отправка…';
  try {
    const resp = await fetch('/purchases/' + id + '/send-telegram', {
      method: 'POST',
      headers: { 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' },
    });
    const data = await resp.json().catch(() => ({}));
    if (statusEl) statusEl.textContent = (resp.ok && data.ok) ? 'Отправлено в Telegram' : 'Не удалось отправить.';
  } catch (e) {
    if (statusEl) statusEl.textContent = 'Ошибка сети.';
  } finally {
    btn.disabled = false;
  }
}
</script>

<style>
.total-banner { background:#16845B; color:#fff; border-radius:14px; padding:16px; margin-bottom:12px; }
.total-banner-label { font-size:13px; opacity:.85; margin-bottom:4px; }
.total-banner-value { font-size:24px; font-weight:800; }
.actions-row { display:grid; grid-template-columns:1fr 1.4fr; gap:10px; }
.actions-row .btn { min-height:48px; font-size:16px; font-weight:700; }
.badge-warning { background:#FFF3DE; color:#835B18; }
</style>

<script>
const csrfToken = <?= json_encode(\App\Helpers\Csrf::token()) ?>;
const purchaseId = <?= (int)$purchase['id'] ?>;

function showError(msg) {
  const box = document.getElementById('jsError');
  box.textContent = msg;
  box.style.display = 'block';
}

async function confirmPurchase() {
  if (!confirm('Подтвердить закупку и оприходовать товар на склад?')) return;
  const btn = document.getElementById('confirmBtn');
  btn.disabled = true;
  try {
    const res = await fetch('/api/purchases/' + purchaseId + '/confirm', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json' },
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка подтверждения');
    window.location.reload();
  } catch (e) {
    showError(e.message || 'Ошибка подтверждения');
    btn.disabled = false;
  }
}

async function cancelPurchase() {
  if (!confirm('Отменить закупку?')) return;
  try {
    const res = await fetch('/api/purchases/' + purchaseId + '/cancel', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json' },
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Ошибка отмены');
    window.location.reload();
  } catch (e) {
    showError(e.message || 'Ошибка отмены');
  }
}
</script>
