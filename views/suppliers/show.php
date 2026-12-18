<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
$statusLabels = ['draft' => 'Черновик', 'confirmed' => 'Подтверждена', 'cancelled' => 'Отменена'];
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/suppliers" class="btn btn-secondary btn-sm">← Поставщики</a>
  <a href="/suppliers/<?= (int)$supplier['id'] ?>/edit" class="btn btn-secondary btn-sm">Изменить</a>
</div>

<div class="stat-banner">
  <div class="stat-banner-label">К оплате</div>
  <div class="stat-banner-value"><?= number_format((float)$supplier['payable'], 2, '.', ' ') ?> с.</div>
</div>

<?php if (!empty($payError)): ?><div class="alert alert-error" data-testid="supplier-pay-error"><?= htmlspecialchars($payError) ?></div><?php endif; ?>

<?php if ($canPay && bccomp($supplier['payable'], '0', 2) > 0): ?>
<div class="card">
  <div class="section-heading"><h3>Оплатить поставщику</h3></div>
  <div class="empty-sub" style="margin-bottom:10px;">Деньги спишутся с кассы. Остаток кассы: <strong data-testid="supplier-cash-balance"><?= number_format((float)$cashBalance, 2, '.', ' ') ?> с.</strong></div>
  <form method="POST" action="/suppliers/<?= (int)$supplier['id'] ?>/pay" data-testid="supplier-pay-form">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= bin2hex(random_bytes(16)) ?>">
    <div class="form-group">
      <label class="form-label">Сумма, с. *</label>
      <input type="text" name="amount" class="form-control" inputmode="decimal" required placeholder="0.00" autocomplete="off">
    </div>
    <div class="form-group">
      <label class="form-label">Комментарий</label>
      <input type="text" name="note" class="form-control" maxlength="255" placeholder="Необязательно">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%;min-height:48px;" data-submit-once>Оплатить</button>
  </form>
</div>
<script>
document.querySelectorAll('form[data-testid="supplier-pay-form"]').forEach(function (f) {
  f.addEventListener('submit', function () {
    var b = f.querySelector('[data-submit-once]');
    if (b) { setTimeout(function () { b.disabled = true; }, 0); }
  });
});
</script>
<?php endif; ?>

<?php if (!empty($supplierPayments)): ?>
<div class="card">
  <div class="section-heading"><h3>Оплаты поставщику</h3></div>
  <div class="mobile-list" data-testid="supplier-payment-list">
    <?php foreach ($supplierPayments as $sp): $isStorno = $sp['adjustment_of'] !== null; ?>
    <div class="list-item">
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($sp['payment_number']) ?><?= $isStorno ? ' · сторно' : ($sp['reversed_by'] ? ' · сторнирована' : '') ?></div>
        <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y H:i', strtotime($sp['created_at']))) ?><?= $sp['note'] ? ' · ' . htmlspecialchars($sp['note']) : '' ?></div>
      </div>
      <div class="list-item-right">
        <strong><?= $isStorno ? '+' : '−' ?><?= number_format((float)$sp['amount'], 2, '.', ' ') ?> с.</strong>
        <?php if ($canPay && !$isStorno && !$sp['reversed_by']): ?>
        <form method="POST" action="/suppliers/<?= (int)$supplier['id'] ?>/payments/<?= (int)$sp['id'] ?>/reverse" style="margin-top:4px;" onsubmit="return confirm('Сторнировать оплату?');">
          <?= \App\Helpers\Csrf::field() ?>
          <button type="submit" class="link-btn" data-testid="reverse-supplier-payment">Сторно</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="section-heading">
    <h3>Документы</h3>
    <a href="/purchases/create?supplier_id=<?= (int)$supplier['id'] ?>" class="link-btn">+ Новая закупка</a>
  </div>
  <?php if (empty($purchases)): ?>
  <div class="empty-sub" style="padding:8px 0;">Закупок пока нет.</div>
  <?php else: ?>
  <div class="mobile-list">
    <?php foreach ($purchases as $p): ?>
    <a href="/purchases/<?= (int)$p['id'] ?>" class="list-item">
      <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 12h6M9 16h6"/></svg>
      </div>
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($p['purchase_number']) ?> · Закупка</div>
        <div class="list-item-sub"><?= htmlspecialchars($statusLabels[$p['status']] ?? $p['status']) ?></div>
      </div>
      <div class="list-item-right"><strong><?= number_format((float)$p['total_amount'], 2, '.', ' ') ?> с.</strong></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<style>
.stat-banner { background:var(--green, #16845B); color:#fff; border-radius:14px; padding:18px 16px; margin-bottom:14px; }
.stat-banner-label { font-size:13px; opacity:.85; margin-bottom:6px; }
.stat-banner-value { font-size:28px; font-weight:800; }
.link-btn { background:none; border:0; color:#16845B; font-weight:700; font-size:14px; cursor:pointer; padding:0; text-decoration:none; }
</style>
