<?php $old = $old ?? []; ?>
<?php if (!empty($error)): ?><div class="alert alert-error" data-testid="expense-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card form-card">
  <div class="empty-sub" style="margin-bottom:12px;">Расход спишется с кассы. Остаток: <strong><?= number_format((float)$balance, 2, '.', ' ') ?> с.</strong></div>
  <form method="POST" action="/expenses">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= bin2hex(random_bytes(16)) ?>">
    <div class="form-group">
      <label class="form-label">Категория *</label>
      <select name="category" class="form-control" required>
        <?php foreach ($categories as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>" <?= ($old['category'] ?? '') === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Сумма, с. *</label>
      <input type="text" name="amount" class="form-control" inputmode="decimal" required placeholder="0.00" autocomplete="off"
             value="<?= htmlspecialchars((string)($old['amount'] ?? '')) ?>">
    </div>
    <div class="form-group">
      <label class="form-label">Дата</label>
      <input type="date" name="expense_date" class="form-control" value="<?= htmlspecialchars($old['expense_date'] ?? date('Y-m-d')) ?>">
    </div>
    <div class="form-group">
      <label class="form-label">Комментарий</label>
      <input type="text" name="note" class="form-control" maxlength="255" value="<?= htmlspecialchars($old['note'] ?? '') ?>" placeholder="Необязательно">
    </div>
    <div class="form-actions">
      <a href="/expenses" class="btn btn-secondary">Отмена</a>
      <button type="submit" class="btn btn-primary" data-submit-once>Провести</button>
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
