<?php $isDeposit = $mode === 'deposit'; ?>
<?php if (!empty($error)): ?><div class="alert alert-error" data-testid="finance-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <div class="empty-sub" style="margin-bottom:12px;">Остаток кассы: <strong><?= number_format((float)$balance, 2, '.', ' ') ?> с.</strong></div>
  <form method="POST" action="/finance/<?= $isDeposit ? 'deposit' : 'withdraw' ?>">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= bin2hex(random_bytes(16)) ?>">
    <div class="form-group">
      <label class="form-label">Сумма, с. *</label>
      <input type="text" name="amount" class="form-control" inputmode="decimal" required placeholder="0.00" autocomplete="off">
    </div>
    <div class="form-group">
      <label class="form-label"><?= $isDeposit ? 'Комментарий' : 'Причина *' ?></label>
      <input type="text" name="note" class="form-control" maxlength="255" <?= $isDeposit ? '' : 'required' ?>
             placeholder="<?= $isDeposit ? 'Необязательно' : 'Зачем выдаются деньги' ?>">
    </div>
    <div class="form-actions">
      <a href="/finance" class="btn btn-secondary">Отмена</a>
      <button type="submit" class="btn btn-primary" data-submit-once><?= $isDeposit ? 'Внести' : 'Выдать' ?></button>
    </div>
  </form>
</div>

<style>
.form-card { max-width: 480px; margin: 0 auto; }
.form-actions { display:flex; gap:10px; margin-top:8px; }
.form-actions .btn { flex:1; min-height:48px; }
</style>
<script>
document.querySelectorAll('form').forEach(function (f) {
  f.addEventListener('submit', function () {
    var b = f.querySelector('[data-submit-once]');
    if (b) { setTimeout(function () { b.disabled = true; }, 0); }
  });
});
</script>
