<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" data-autohide><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card" style="background:linear-gradient(135deg,#ef4444,#dc2626); color:#fff; margin-bottom:16px;">
  <div style="font-size:14px; opacity:.85;"><?= htmlspecialchars($client['name']) ?></div>
  <div style="font-size:26px; font-weight:700; margin-top:4px;"><?= number_format($totalDebt, 2) ?> с.</div>
  <div style="font-size:13px; opacity:.85; margin-top:4px;"><?= htmlspecialchars($client['phone'] ?? '') ?></div>
</div>

<!-- Phase 07.4 — client advance balance + deposit -->
<div class="card" id="advanceCard" style="margin-bottom:16px;">
  <div class="card-row">
    <strong>Аванс клиента</strong>
    <span id="advanceBalanceVal" class="fw-700 text-green"><?= number_format((float)$advanceBalance, 2) ?> с.</span>
  </div>
  <form id="advanceDepositForm" style="display:flex; gap:8px; margin-top:10px;" onsubmit="return submitAdvanceDeposit(event)">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="number" step="0.01" min="0.01" id="advDepositAmount" class="form-control" placeholder="Сумма аванса" style="flex:1;">
    <select id="advDepositMethod" class="form-control" style="flex:0 0 110px;">
      <option value="cash">Наличные</option>
      <option value="card">Карта</option>
      <option value="bank">Банк</option>
      <option value="transfer">Перевод</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Внести</button>
  </form>
  <div id="advanceStatus" style="font-size:13px; color:#374151; margin-top:6px;" aria-live="polite"></div>
  <?php if (!empty($activeAdvances)): ?>
  <div style="margin-top:10px; font-size:13px;">
    <?php foreach ($activeAdvances as $a): ?>
      <div style="display:flex; justify-content:space-between; padding:4px 0; border-top:1px solid #f3f4f6;">
        <span>Аванс #<?= (int)$a['id'] ?> (<?= date('d.m.Y', strtotime($a['created_at'])) ?>)</span>
        <span class="fw-700"><?= number_format((float)$a['remaining'], 2) ?> с.</span>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Unpaid invoices -->
<div class="section-heading">
  <h3>Неоплаченные накладные</h3>
</div>

<?php if (empty($invoices)): ?>
<div class="alert alert-success">Все накладные оплачены! ✅</div>
<?php else: ?>
<?php foreach ($invoices as $inv): ?>
<div class="card" style="margin-bottom:10px;">
  <div class="card-row">
    <a href="/invoices/<?= $inv['id'] ?>" style="font-weight:700; color:#111;"><?= htmlspecialchars($inv['invoice_number']) ?></a>
    <?php
    $badge = match($inv['payment_status']) { 'partial'=>'badge-partial', default=>'badge-debt' };
    $label = match($inv['payment_status']) { 'partial'=>'Частично', default=>'Долг' };
    ?>
    <span class="badge <?= $badge ?>"><?= $label ?></span>
  </div>
  <div class="card-row" style="margin-top:8px; font-size:14px;">
    <span>Долг: <strong class="text-red"><?= number_format((float)$inv['debt_amount'], 2) ?> с.</strong></span>
    <span><?= date('d.m.Y', strtotime($inv['invoice_date'])) ?></span>
  </div>

  <hr class="divider">
  <form method="POST" action="/debts/pay">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
    <input type="hidden" name="client_id" value="<?= $client['id'] ?>">
    <input type="hidden" name="idempotency_key" value="<?= bin2hex(random_bytes(16)) ?>">
    <div style="display:flex; gap:10px; align-items:center;">
      <input type="number" name="amount" class="form-control"
             step="0.01" min="0.01" max="<?= $inv['debt_amount'] ?>"
             placeholder="Сумма оплаты" style="flex:1;">
      <select name="payment_method" class="form-control" style="flex:0 0 120px;">
        <option value="cash">Наличные</option>
        <option value="card">Карта</option>
        <option value="transfer">Перевод</option>
      </select>
      <button type="submit" class="btn btn-primary btn-sm">Принять</button>
    </div>
  </form>
  <?php if (!empty($activeAdvances)): ?>
  <form class="allocate-advance-form" style="display:flex; gap:8px; margin-top:8px;" onsubmit="return submitAllocate(event, <?= (int)$inv['id'] ?>, <?= (int)$activeAdvances[0]['id'] ?>)">
    <input type="number" step="0.01" min="0.01" max="<?= $inv['debt_amount'] ?>" class="form-control alloc-amount" placeholder="Списать с аванса" style="flex:1;">
    <button type="submit" class="btn btn-secondary btn-sm">Списать аванс</button>
  </form>
  <?php endif; ?>
</div>
<?php endforeach; ?>
<?php endif; ?>

<script>
async function csrfTok() {
  const el = document.querySelector('#advanceDepositForm input[name="_csrf_token"]');
  return el ? el.value : '';
}
async function submitAdvanceDeposit(ev) {
  ev.preventDefault();
  const amt = document.getElementById('advDepositAmount').value;
  const method = document.getElementById('advDepositMethod').value;
  const statusEl = document.getElementById('advanceStatus');
  if (!amt || Number(amt) <= 0) { statusEl.textContent = 'Укажите сумму.'; return false; }
  statusEl.textContent = 'Сохраняем...';
  const token = await csrfTok();
  try {
    const r = await fetch('/api/advances', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ client_id: <?= (int)$client['id'] ?>, amount: amt, payment_method: method, idempotency_key: (window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : String(Date.now())) }),
    });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) { statusEl.textContent = data.message || data.error || 'Ошибка'; return false; }
    statusEl.textContent = 'Аванс внесён: ' + data.remaining + ' с. остаток.';
    setTimeout(() => window.location.reload(), 700);
  } catch (e) { statusEl.textContent = 'Сетевая ошибка.'; }
  return false;
}
async function submitAllocate(ev, invoiceId, advanceId) {
  ev.preventDefault();
  const form = ev.target;
  const amtInput = form.querySelector('.alloc-amount');
  const amt = amtInput.value;
  if (!amt || Number(amt) <= 0) { return false; }
  const token = await csrfTok();
  try {
    const r = await fetch('/api/advances/' + advanceId + '/allocate', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ invoice_id: invoiceId, amount: amt, idempotency_key: (window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : String(Date.now())) }),
    });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) { alert(data.message || data.error || 'Ошибка списания'); return false; }
    setTimeout(() => window.location.reload(), 600);
  } catch (e) { alert('Сетевая ошибка.'); }
  return false;
}
</script>

<!-- Payment history -->
<?php if (!empty($payments)): ?>
<div class="section-heading mt-16">
  <h3>История платежей</h3>
</div>
<?php foreach ($payments as $p): ?>
<div style="display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid #f3f4f6; font-size:14px;">
  <div>
    <div><?= htmlspecialchars($p['invoice_number']) ?></div>
    <div style="color:#6b7280; font-size:12px;"><?= date('d.m.Y H:i', strtotime($p['created_at'])) ?> · <?= $p['payment_method'] ?></div>
  </div>
  <div class="text-green fw-700">+<?= number_format((float)$p['amount'], 2) ?> с.</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
