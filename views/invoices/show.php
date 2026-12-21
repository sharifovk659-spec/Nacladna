<?php
$flash = $_SESSION['flash_success'] ?? null;
$error = $_SESSION['invoice_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['invoice_error']);
[$badge, $label] = match ($invoice['status']) {
    'paid' => ['badge-paid', 'Оплачено'],
    'partial' => ['badge-partial', 'Частично'],
    'returned' => ['badge-secondary', 'Возвращено'],
    'cancelled' => ['badge-secondary', 'Отменено'],
    'draft' => ['badge-secondary', 'Черновик'],
    default => ['badge-debt', 'Не оплачено'],
};
$qtySum = 0.0;
foreach ($items as $it) {
    $qtySum += (float)($it['quantity'] ?? 0);
}
$qtyIsInt = abs($qtySum - round($qtySum)) < 0.0005;
$qtyLabel = $qtyIsInt ? (string)(int)round($qtySum) : rtrim(rtrim(number_format($qtySum, 3, '.', ''), '0'), '.');
$dateTs = strtotime((string)($invoice['created_at'] ?? $invoice['invoice_date'] ?? 'now'));
$dateText = date('d.m.Y H:i', $dateTs ?: time());
$clientName = trim((string)($invoice['client_name'] ?? '')) ?: 'Без клиента';
$clientPhone = trim((string)($invoice['client_phone'] ?? '')) ?: '—';
$total = (float)$invoice['total'];
$paid = (float)$invoice['paid_amount'];
$debt = (float)$invoice['debt_amount'];
$id = (int)$invoice['id'];
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" data-autohide><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="inv-show">
  <?php if (!empty($companyLogoUrl)): ?>
  <div class="inv-show-logo">
    <img src="<?= htmlspecialchars($companyLogoUrl) ?>" alt="" class="inv-company-logo">
  </div>
  <?php endif; ?>
  <div class="inv-show-head">
    <div class="inv-show-title-row">
      <a href="/invoices" class="inv-back" aria-label="Назад">←</a>
      <div class="inv-show-title">
        <span class="inv-show-kicker">Накладная</span>
        <strong>№ <?= htmlspecialchars($invoice['invoice_number']) ?></strong>
      </div>
      <span class="badge <?= $badge ?> inv-status"><?= htmlspecialchars($label) ?></span>
    </div>

    <div class="inv-meta">
      <div>
        <div class="inv-meta-label">Клиент</div>
        <div class="inv-meta-value"><?= htmlspecialchars($clientName) ?></div>
        <div class="inv-meta-sub"><?= htmlspecialchars($clientPhone) ?></div>
      </div>
      <div class="inv-meta-right">
        <div class="inv-meta-label">Дата</div>
        <div class="inv-meta-value"><?= htmlspecialchars($dateText) ?></div>
      </div>
    </div>
  </div>

  <div class="inv-items">
    <?php foreach ($items as $item):
      $q = (float)$item['quantity'];
      $qTxt = abs($q - round($q)) < 0.0005 ? (string)(int)round($q) : rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.');
      ?>
      <div class="inv-item">
        <div class="inv-item-ico">📦</div>
        <div class="inv-item-body">
          <div class="inv-item-top">
            <div class="inv-item-name"><?= htmlspecialchars($item['product_name']) ?></div>
            <div class="inv-item-sum"><?= number_format((float)$item['line_total'], 2, '.', ' ') ?> с.</div>
          </div>
          <div class="inv-item-sub"><?= htmlspecialchars($item['unit']) ?></div>
          <div class="inv-item-calc"><?= htmlspecialchars($qTxt) ?> × <?= number_format((float)$item['unit_price'], 2, '.', ' ') ?> с.</div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="inv-summary">
    <div class="inv-sum-row"><span>Товаров</span><strong><?= htmlspecialchars($qtyLabel) ?> шт.</strong></div>
    <div class="inv-sum-row"><span>Сумма</span><strong><?= number_format($total, 2, '.', ' ') ?> с.</strong></div>
    <div class="inv-sum-row"><span>Оплачено</span><strong><?= number_format($paid, 2, '.', ' ') ?> с.</strong></div>
    <div class="inv-sum-row"><span>Долг</span><strong class="text-red"><?= number_format($debt, 2, '.', ' ') ?> с.</strong></div>
  </div>

  <?php if (!empty($invoice['notes'])): ?>
    <div class="inv-notes">
      <div class="inv-meta-label">Примечание</div>
      <div><?= htmlspecialchars($invoice['notes']) ?></div>
    </div>
  <?php endif; ?>

  <?php if (!empty($qrImageDataUri) && !empty($publicShareUrl) && ($invoice['status'] ?? '') !== 'draft' && ($invoice['status'] ?? '') !== 'cancelled'): ?>
  <div class="inv-qr">
    <div class="inv-meta-label">Публичная ссылка (QR)</div>
    <div class="inv-qr-body">
      <img src="<?= htmlspecialchars($qrImageDataUri) ?>" alt="QR код накладной" class="inv-qr-img" width="160" height="160">
      <div class="inv-qr-meta">
        <p class="inv-qr-hint">Клиент может отсканировать код и открыть накладную без входа в систему.</p>
        <input type="text" class="inv-qr-url" readonly value="<?= htmlspecialchars($publicShareUrl) ?>" id="publicShareUrl">
        <button type="button" class="btn btn-secondary btn-full inv-qr-copy" onclick="copyPublicUrl()">Копировать ссылку</button>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="inv-actions">
    <a href="/invoices/<?= $id ?>/pdf/download" class="btn btn-primary inv-pdf-btn">📄 Скачать PDF</a>
    <button type="button" class="inv-icon-btn" onclick="shareInvoice()" title="Поделиться">↗</button>
    <a href="/invoices/<?= $id ?>/print" target="_blank" class="inv-icon-btn" title="Печать">🖨</a>
    <button type="button" class="inv-icon-btn" onclick="sendInvoiceTelegram(<?= $id ?>, this)" title="Отправить в Telegram">✈</button>
  </div>
  <div id="telegramSendStatus" class="inv-returns-status" aria-live="polite"></div>

  <?php
    $returnsHistory = $returnsHistory ?? [];
    $itemsReturned  = $itemsReturned ?? [];
    $canReturn = in_array($invoice['status'] ?? '', ['unpaid','partial','paid'], true) && empty($invoice['deleted_at']);
  ?>
  <?php if ($canReturn && !empty($items)): ?>
    <div class="inv-returns" data-returns-section>
      <div class="inv-returns-head">
        <h3>Возврат товара</h3>
        <?php if ($returnsHistory): ?>
          <span class="inv-returns-count"><?= count($returnsHistory) ?> возврат(а)</span>
        <?php endif; ?>
      </div>
      <form id="returnForm" class="inv-returns-form" onsubmit="return submitReturn(event)" data-invoice-id="<?= $id ?>">
        <?= \App\Helpers\Csrf::field() ?>
        <div class="ret-cards">
          <?php foreach ($items as $it): $iid=(int)$it['id']; $sold=(float)$it['quantity']; $ret=(float)($itemsReturned[$iid] ?? 0); $remaining=max(0.0, $sold - $ret);
            $soldTxt = rtrim(rtrim(number_format($sold, 3, '.', ''), '0'), '.');
            $retTxt  = rtrim(rtrim(number_format($ret, 3, '.', ''), '0'), '.');
          ?>
            <div class="ret-card <?= $remaining <= 0 ? 'ret-card-disabled' : '' ?>" data-row-item-id="<?= $iid ?>" data-remaining="<?= htmlspecialchars((string)$remaining) ?>" data-unit-price="<?= htmlspecialchars((string)$it['unit_price']) ?>">
              <div class="ret-card-head">
                <div class="ret-card-ico">📦</div>
                <div class="ret-card-name"><?= htmlspecialchars((string)$it['product_name']) ?></div>
              </div>
              <div class="ret-card-stats">
                <div><span>Продано</span><strong><?= htmlspecialchars($soldTxt) ?> шт</strong></div>
                <div><span>Уже возвращено</span><strong><?= htmlspecialchars($retTxt) ?> шт</strong></div>
                <div><span>Цена</span><strong><?= number_format((float)$it['unit_price'], 2, '.', ' ') ?> с.</strong></div>
              </div>
              <?php if ($remaining > 0): ?>
              <div class="ret-card-qty">
                <div class="ret-qty-label">Количество к возврату</div>
                <div class="ret-stepper">
                  <button type="button" class="ret-step-btn ret-step-minus" aria-label="Уменьшить">−</button>
                  <input type="number" step="1" min="0" max="<?= htmlspecialchars((string)$remaining) ?>" value="0" class="ret-qty" data-item-id="<?= $iid ?>" inputmode="numeric">
                  <button type="button" class="ret-step-btn ret-step-plus" aria-label="Увеличить">+</button>
                </div>
              </div>
              <div class="ret-cond-toggle" role="group">
                <button type="button" class="ret-cond-btn ret-cond-intact active" data-item-id="<?= $iid ?>">✓ Исправный</button>
                <button type="button" class="ret-cond-btn ret-cond-damaged" data-item-id="<?= $iid ?>">🔧 Повреждённый</button>
                <input type="hidden" class="ret-cond" data-item-id="<?= $iid ?>" value="intact">
              </div>
              <?php else: ?>
                <div class="ret-card-done">Товар полностью возвращён</div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="inv-overflow" id="overflowBlock" data-debt="<?= htmlspecialchars((string)$debt) ?>">
          <div class="inv-overflow-label">Если сумма возврата больше долга (<?= number_format($debt, 2) ?> с.):</div>
          <label class="inv-overflow-opt"><input type="radio" name="overflow_strategy" value="refuse" checked> Запретить возврат</label>
          <label class="inv-overflow-opt"><input type="radio" name="overflow_strategy" value="advance"> Зачислить разницу в аванс клиента (баланс: <?= number_format((float)($clientAdvanceBalance ?? 0), 2) ?> с.)</label>
          <label class="inv-overflow-opt"><input type="radio" name="overflow_strategy" value="cash_refund"> Оформить денежный возврат клиенту</label>
          <div id="cashRefundFields" class="inv-cashrefund-fields" style="display:none;">
            <div class="inv-kassa-note">⚠ Наличные из кассы пока недоступны — остаток кассы нельзя проверить (нет учёта cash_accounts, R-075). Возврат только через проверяемый канал:</div>
            <select id="refundConfirmedBy" class="form-control">
              <option value="">— подтверждающий сотрудник —</option>
              <?php foreach (($confirmerCandidates ?? []) as $cc): ?>
                <option value="<?= $cc['user_id'] ?>"><?= htmlspecialchars($cc['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <textarea id="refundReason" class="form-control" placeholder="Причина возврата (мин. 3 символа)" rows="2"></textarea>
            <select id="refundMethod" class="form-control">
              <option value="">— способ возврата —</option>
              <option value="card">Карта</option>
              <option value="bank">Банк</option>
              <option value="transfer">Перевод</option>
              <option value="other">Другое (проверяемое)</option>
            </select>
          </div>
        </div>
        <div class="inv-returns-actions">
          <button type="submit" id="returnSubmit" class="btn btn-primary btn-full">↩ Оформить возврат</button>
          <span id="returnStatus" class="inv-returns-status" aria-live="polite"></span>
        </div>
      </form>
      <?php if ($returnsHistory): ?>
        <div class="inv-returns-history">
          <div class="inv-returns-history-head">История возвратов</div>
          <?php foreach ($returnsHistory as $r): ?>
            <div class="inv-returns-history-row">
              <span class="inv-returns-no"><?= htmlspecialchars((string)$r['return_number']) ?></span>
              <span class="inv-returns-date"><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$r['created_at']))) ?></span>
              <span class="inv-returns-credit"><?= number_format((float)$r['total_credit'], 2, '.', ' ') ?> с.</span>
              <span class="inv-returns-lines"><?= (int)$r['lines_count'] ?> позиц.</span>
              <a class="inv-returns-pdf" href="/returns/<?= (int)$r['id'] ?>/pdf" target="_blank" title="PDF возврата">📄</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="inv-more">
    <?php $hasReturns = !empty($returnsHistory); // edit/cancel/delete would restock returned goods twice ?>
    <?php if ($invoice['status'] !== 'cancelled' && !$hasReturns): ?>
      <?php if (\App\Middleware\PermissionMiddleware::can('invoices.edit')): ?>
      <a href="/invoices/<?= $id ?>/edit" class="btn btn-secondary btn-full">Редактировать</a>
      <?php endif; ?>
      <?php if (\App\Middleware\PermissionMiddleware::can('invoices.create')): ?>
      <form method="POST" action="/invoices/<?= $id ?>/duplicate">
        <?= \App\Helpers\Csrf::field() ?>
        <button type="submit" class="btn btn-secondary btn-full">Дублировать</button>
      </form>
      <?php endif; ?>
      <?php if (\App\Middleware\PermissionMiddleware::can('invoices.cancel')): ?>
      <form method="POST" action="/invoices/<?= $id ?>/cancel" onsubmit="return confirm('Отменить накладную и вернуть остатки?')">
        <?= \App\Helpers\Csrf::field() ?>
        <button type="submit" class="btn btn-secondary btn-full">Отменить</button>
      </form>
      <?php endif; ?>
    <?php else: ?>
      <?php if ($hasReturns): ?><p class="muted" data-testid="has-returns">Оформлен возврат — изменить, отменить и удалить накладную нельзя.</p><?php endif; ?>
      <?php if (\App\Middleware\PermissionMiddleware::can('invoices.create')): ?>
      <form method="POST" action="/invoices/<?= $id ?>/duplicate">
        <?= \App\Helpers\Csrf::field() ?>
        <button type="submit" class="btn btn-secondary btn-full">Дублировать</button>
      </form>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($debt > 0 && !empty($invoice['client_id']) && $invoice['status'] !== 'cancelled'): ?>
      <a href="/debts/<?= (int)$invoice['client_id'] ?>" class="btn btn-secondary btn-full">Управление долгом</a>
    <?php endif; ?>
    <?php if (!$hasReturns): ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('invoices.delete')): ?>
    <form method="POST" action="/invoices/<?= $id ?>/delete" onsubmit="return confirm('Удалить накладную?')">
      <?= \App\Helpers\Csrf::field() ?>
      <button type="submit" class="btn btn-secondary btn-full">Удалить</button>
    </form>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<style>
.inv-show { max-width:720px; margin:0 auto; }
.inv-show-logo { padding:12px 14px 0; text-align:center; }
.inv-company-logo { max-height:56px; max-width:200px; object-fit:contain; }
.inv-show-head { background:#fff; border-radius:16px; padding:14px 14px 16px; box-shadow:0 1px 4px rgba(0,0,0,.05); margin-bottom:12px; }
.inv-show-title-row { display:flex; align-items:flex-start; gap:10px; margin-bottom:16px; }
.inv-back {
  width:36px; height:36px; border-radius:10px; border:1px solid #e5e7eb; background:#fff;
  display:flex; align-items:center; justify-content:center; text-decoration:none; color:#374151; font-size:18px; flex-shrink:0;
}
.inv-show-title { flex:1; min-width:0; }
.inv-show-kicker { display:block; font-size:13px; color:#6b7280; font-weight:600; }
.inv-show-title strong { font-size:17px; word-break:break-word; }
.inv-status { flex-shrink:0; margin-top:2px; }
.inv-meta { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.inv-meta-label { font-size:12px; color:#9ca3af; font-weight:600; margin-bottom:4px; }
.inv-meta-value { font-size:15px; font-weight:700; color:#111827; word-break:break-word; }
.inv-meta-sub { font-size:13px; color:#6b7280; margin-top:2px; }
.inv-meta-right { text-align:right; }
.inv-items { background:#fff; border-radius:16px; padding:4px 0; box-shadow:0 1px 4px rgba(0,0,0,.05); margin-bottom:12px; }
.inv-item { display:grid; grid-template-columns:44px 1fr; gap:10px; padding:12px 14px; border-bottom:1px solid #f3f4f6; }
.inv-item:last-child { border-bottom:0; }
.inv-item-ico {
  width:44px; height:44px; border-radius:10px; background:#f3f4f6;
  display:flex; align-items:center; justify-content:center; font-size:20px;
}
.inv-item-top { display:flex; justify-content:space-between; gap:10px; align-items:flex-start; }
.inv-item-name { font-weight:700; font-size:15px; color:#111827; word-break:break-word; }
.inv-item-sum { font-weight:800; font-size:15px; white-space:nowrap; }
.inv-item-sub, .inv-item-calc { font-size:13px; color:#9ca3af; margin-top:2px; }
.inv-summary {
  background:#fff; border-radius:16px; padding:14px; box-shadow:0 1px 4px rgba(0,0,0,.05); margin-bottom:12px;
}
.inv-sum-row {
  display:flex; justify-content:space-between; align-items:center; gap:12px;
  padding:8px 0; font-size:15px; color:#4b5563;
}
.inv-sum-row strong { color:#111827; font-size:15px; }
.inv-notes {
  background:#fff; border-radius:16px; padding:14px; margin-bottom:12px;
  box-shadow:0 1px 4px rgba(0,0,0,.05); font-size:14px; color:#374151;
}
.inv-actions { display:grid; grid-template-columns:1fr 48px 48px; gap:10px; margin-bottom:12px; }
.inv-pdf-btn { min-height:48px; font-weight:700; display:flex; align-items:center; justify-content:center; gap:8px; }
.inv-icon-btn {
  width:48px; height:48px; border-radius:12px; border:1px solid #e5e7eb; background:#fff;
  display:flex; align-items:center; justify-content:center; text-decoration:none; color:#16a34a;
  font-size:18px; cursor:pointer;
}
.inv-more { display:grid; gap:8px; }
.inv-qr {
  background:#fff; border-radius:16px; padding:14px; margin-bottom:12px;
  box-shadow:0 1px 4px rgba(0,0,0,.05);
}
.inv-qr-body { display:flex; flex-direction:column; align-items:center; gap:12px; margin-top:10px; }
.inv-qr-img { border-radius:12px; border:1px solid #e5e7eb; background:#fff; }
.inv-qr-meta { width:100%; }
.inv-qr-hint { font-size:13px; color:#6b7280; margin:0 0 10px; line-height:1.4; }
.inv-qr-url {
  width:100%; font-size:12px; padding:10px 12px; border-radius:10px; border:1px solid #e5e7eb;
  background:#f9fafb; color:#374151; margin-bottom:8px;
}
.inv-returns { background:#fff; border-radius:16px; padding:14px; box-shadow:0 1px 4px rgba(0,0,0,.05); margin-bottom:12px; }
.inv-returns-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; }
.inv-returns-head h3 { margin:0; font-size:16px; }
.inv-returns-count { font-size:12px; color:#6b7280; }
.ret-cards { display:grid; gap:10px; }
.ret-card { border:1px solid #e5e7eb; border-radius:14px; padding:12px; background:#fafbfc; }
.ret-card-disabled { opacity:.6; }
.ret-card-head { display:flex; align-items:center; gap:10px; margin-bottom:10px; }
.ret-card-ico { width:40px; height:40px; border-radius:10px; background:var(--green-light); display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0; }
.ret-card-name { font-weight:700; font-size:15px; color:#111827; word-break:break-word; }
.ret-card-stats { display:flex; flex-direction:column; gap:4px; font-size:13px; color:#6b7280; margin-bottom:10px; border-top:1px solid #f0f1f3; border-bottom:1px solid #f0f1f3; padding:8px 0; }
.ret-card-stats > div { display:flex; justify-content:space-between; }
.ret-card-stats strong { color:#111827; font-weight:700; }
.ret-qty-label { font-size:13px; color:#374151; font-weight:600; margin-bottom:6px; }
.ret-card-qty { margin-bottom:10px; }
.ret-stepper { display:flex; align-items:center; gap:8px; }
.ret-step-btn {
  width:44px; height:44px; border-radius:12px; border:1px solid #e5e7eb; background:#fff;
  font-size:20px; font-weight:700; color:#374151; cursor:pointer; flex-shrink:0;
  display:flex; align-items:center; justify-content:center;
}
.ret-step-btn:active { background:var(--green-light); }
.ret-stepper input.ret-qty {
  flex:1; min-width:0; text-align:center; font-size:17px; font-weight:700; height:44px;
  border:1px solid #e5e7eb; border-radius:12px; -moz-appearance:textfield;
}
.ret-stepper input.ret-qty::-webkit-outer-spin-button,
.ret-stepper input.ret-qty::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
.ret-cond-toggle { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
.ret-cond-btn {
  min-height:44px; border-radius:12px; border:1px solid #e5e7eb; background:#fff; color:#374151;
  font-size:14px; font-weight:600; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px;
}
.ret-cond-btn.active.ret-cond-intact { background:var(--green); border-color:var(--green); color:#fff; }
.ret-cond-btn.active.ret-cond-damaged { background:#fff7ed; border-color:#fb923c; color:#c2410c; }
.ret-card-done { font-size:13px; color:#9ca3af; text-align:center; padding:6px 0; }
.inv-overflow { display:none; margin-top:12px; padding:10px; background:#f9fafb; border-radius:10px; font-size:13px; }
.inv-overflow-label { font-weight:600; color:#374151; margin-bottom:6px; }
.inv-overflow-opt { display:block; margin:4px 0; cursor:pointer; color:#374151; }
.inv-cashrefund-fields { margin-top:8px; display:grid; gap:6px; }
.inv-kassa-note { font-size:12px; color:#92400e; background:#fef3c7; border-radius:8px; padding:6px 8px; }
.inv-returns-actions { display:flex; align-items:center; gap:12px; margin-top:10px; }
.inv-returns-status { font-size:13px; color:#374151; min-height:1em; }
.inv-returns-history { margin-top:12px; border-top:1px solid #f3f4f6; padding-top:10px; }
.inv-returns-history-head { font-size:13px; color:#6b7280; margin-bottom:6px; font-weight:600; }
.inv-returns-history-row { display:grid; grid-template-columns:1fr 1fr 1fr 1fr; gap:10px; padding:6px 0; font-size:13px; color:#374151; }
.inv-returns-no { font-weight:700; color:#111827; }
.inv-returns-credit { text-align:right; font-weight:700; color:#16a34a; }
@media (min-width:768px) {
  .inv-qr-body { flex-direction:row; align-items:flex-start; }
  .inv-qr-meta { flex:1; }
}
@media (min-width:768px) {
  .inv-show { padding:8px 0 24px; }
  .inv-show-head, .inv-items, .inv-summary, .inv-notes { padding-left:18px; padding-right:18px; }
  .inv-show-title strong { font-size:20px; }
  .inv-item { grid-template-columns:52px 1fr; padding:14px 18px; }
  .inv-item-ico { width:52px; height:52px; }
  .inv-actions { max-width:420px; }
}
</style>

<script>
function copyPublicUrl() {
  const el = document.getElementById('publicShareUrl');
  if (!el) return;
  el.select();
  el.setSelectionRange(0, 99999);
  navigator.clipboard.writeText(el.value).then(() => alert('Ссылка скопирована')).catch(() => {});
}
async function sendInvoiceTelegram(invoiceId, btn) {
  const statusEl = document.getElementById('telegramSendStatus');
  const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
  btn.disabled = true;
  if (statusEl) statusEl.textContent = 'Отправка…';
  try {
    const resp = await fetch('/invoices/' + invoiceId + '/send-telegram', {
      method: 'POST',
      headers: { 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' },
    });
    const data = await resp.json().catch(() => ({}));
    if (statusEl) statusEl.textContent = (resp.ok && data.ok) ? 'Отправлено в Telegram' : 'Не удалось отправить. Откройте бота в Telegram и повторите.';
  } catch (e) {
    if (statusEl) statusEl.textContent = 'Ошибка сети.';
  } finally {
    btn.disabled = false;
  }
}
async function submitReturn(ev) {
  ev.preventDefault();
  const form = ev.target;
  const btn  = document.getElementById('returnSubmit');
  const statusEl = document.getElementById('returnStatus');
  if (btn.disabled) return false;
  const invoiceId = Number(form.dataset.invoiceId || 0);
  const rows = Array.from(form.querySelectorAll('.ret-card[data-row-item-id]'));
  const items = [];
  for (const row of rows) {
    const qInp = row.querySelector('.ret-qty');
    const cInp = row.querySelector('input.ret-cond');
    const q = Number((qInp && qInp.value) || 0);
    if (q > 0) {
      items.push({ source_invoice_item_id: Number(row.dataset.rowItemId), quantity: q, condition: (cInp && cInp.value === 'damaged') ? 'damaged' : 'intact' });
    }
  }
  if (!items.length) { statusEl.textContent = 'Укажите количество хотя бы в одной строке.'; return false; }
  const csrfInput = form.querySelector('input[name="_csrf_token"]');
  const token = csrfInput ? csrfInput.value : '';
  const strategyInput = form.querySelector('input[name="overflow_strategy"]:checked');
  const strategy = strategyInput ? strategyInput.value : 'refuse';
  const payload = { source_invoice_id: invoiceId, items, overflow_strategy: strategy, idempotency_key: (window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : String(Date.now())) };
  if (strategy === 'cash_refund') {
    const confirmSel = document.getElementById('refundConfirmedBy');
    const reasonEl = document.getElementById('refundReason');
    const methodSel = document.getElementById('refundMethod');
    payload.refund_confirmed_by = Number(confirmSel.value || 0);
    payload.refund_reason = (reasonEl.value || '').trim();
    payload.refund_method = methodSel.value || '';
    if (!payload.refund_confirmed_by) { statusEl.textContent = 'Выберите подтверждающего сотрудника для возврата.'; return false; }
    if (payload.refund_reason.length < 3) { statusEl.textContent = 'Укажите причину возврата (мин. 3 символа).'; return false; }
    if (!['card','bank','transfer','other'].includes(payload.refund_method)) {
      statusEl.textContent = 'Наличные из кассы недоступны (R-075) — выберите проверяемый способ возврата.';
      return false;
    }
  }
  btn.disabled = true; statusEl.textContent = 'Оформляем возврат...';
  try {
    const r = await fetch('/api/returns', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(payload),
    });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) { statusEl.textContent = data.message || data.error || 'Ошибка возврата'; btn.disabled = false; return false; }
    let msg = 'Возврат ' + (data.number || '') + ' на ' + (data.total_credit || '0') + ' с.';
    if (data.overflow_amount && Number(data.overflow_amount) > 0) {
      if (data.overflow_strategy === 'advance') msg += '. В аванс зачислено: ' + data.overflow_amount + ' с.';
      if (data.overflow_strategy === 'cash_refund') msg += '. Наличный возврат ' + (data.refund_number || '') + ' на ' + data.overflow_amount + ' с.';
    }
    statusEl.textContent = msg;
    setTimeout(() => window.location.reload(), 900);
  } catch (e) {
    statusEl.textContent = 'Сетевая ошибка: ' + (e.message || e);
    btn.disabled = false;
  }
  return false;
}
function updateOverflowVisibility() {
  const overflowBlock = document.getElementById('overflowBlock');
  if (!overflowBlock) return;
  const debt = parseFloat(overflowBlock.dataset.debt || '0');
  let total = 0;
  document.querySelectorAll('.ret-card[data-row-item-id]').forEach((card) => {
    const q = parseFloat(card.querySelector('.ret-qty')?.value || '0');
    const price = parseFloat(card.dataset.unitPrice || '0');
    total += q * price;
  });
  overflowBlock.style.display = (total > debt && debt >= 0) ? 'block' : 'none';
}
document.addEventListener('DOMContentLoaded', () => {
  updateOverflowVisibility();
  document.querySelectorAll('.ret-card[data-row-item-id]').forEach((card) => {
    const remaining = parseFloat(card.dataset.remaining || '0');
    const qInp = card.querySelector('.ret-qty');
    const minus = card.querySelector('.ret-step-minus');
    const plus = card.querySelector('.ret-step-plus');
    const intactBtn = card.querySelector('.ret-cond-intact');
    const damagedBtn = card.querySelector('.ret-cond-damaged');
    const condHidden = card.querySelector('input.ret-cond');
    if (!qInp) return;
    const clamp = (v) => Math.max(0, Math.min(remaining, Math.round(v)));
    minus?.addEventListener('click', () => { qInp.value = clamp((parseFloat(qInp.value) || 0) - 1); updateOverflowVisibility(); });
    plus?.addEventListener('click', () => { qInp.value = clamp((parseFloat(qInp.value) || 0) + 1); updateOverflowVisibility(); });
    qInp.addEventListener('input', updateOverflowVisibility);
    qInp.addEventListener('change', () => { qInp.value = clamp(parseFloat(qInp.value) || 0); updateOverflowVisibility(); });
    intactBtn?.addEventListener('click', () => {
      intactBtn.classList.add('active'); damagedBtn?.classList.remove('active');
      if (condHidden) condHidden.value = 'intact';
    });
    damagedBtn?.addEventListener('click', () => {
      damagedBtn.classList.add('active'); intactBtn?.classList.remove('active');
      if (condHidden) condHidden.value = 'damaged';
    });
  });
  const radios = document.querySelectorAll('input[name="overflow_strategy"]');
  const crFields = document.getElementById('cashRefundFields');
  if (radios.length && crFields) {
    radios.forEach((r) => r.addEventListener('change', () => {
      crFields.style.display = (document.querySelector('input[name="overflow_strategy"]:checked')?.value === 'cash_refund') ? 'block' : 'none';
    }));
  }
});
async function shareInvoice() {
  const res = await fetch('/api/invoices/<?= $id ?>/share');
  const data = await res.json();
  if (!res.ok) {
    alert(data.error || 'Не удалось получить ссылку');
    return;
  }
  const url = data.share_url;
  if (navigator.share) {
    try {
      await navigator.share({title: <?= json_encode($invoice['invoice_number'], JSON_UNESCAPED_UNICODE) ?>, url});
      return;
    } catch (e) {}
  }
  await navigator.clipboard.writeText(url);
  alert('Ссылка скопирована');
}
</script>
