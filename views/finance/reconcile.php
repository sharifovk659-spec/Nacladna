<?php $fmt = fn($v) => number_format((float)$v, 2, '.', ' '); ?>
<?php if (!empty($flash)): ?><div class="alert alert-success" data-testid="recon-flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-error" data-testid="finance-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="module-toolbar"><a href="/finance" class="btn btn-secondary btn-sm">← Касса</a></div>

<div class="card">
  <div class="section-heading"><h3>Ожидаемый остаток</h3></div>
  <div class="kv-row"><span><?= htmlspecialchars($account['name']) ?></span><strong data-testid="recon-expected"><?= $fmt($expected) ?> с.</strong></div>
</div>

<div class="card form-card">
  <form method="POST" action="/finance/reconcile" data-testid="recon-form">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= bin2hex(random_bytes(16)) ?>">
    <div class="form-group">
      <label class="form-label">Фактический пересчёт, с. *</label>
      <input type="text" name="counted" id="reconCounted" class="form-control" inputmode="decimal" required autocomplete="off" placeholder="0.00">
    </div>
    <div class="recon-diff" id="reconDiff" data-testid="recon-diff" data-expected="<?= htmlspecialchars(number_format((float)$expected, 2, '.', '')) ?>">
      <div class="recon-diff-label">Расхождение</div>
      <div class="recon-diff-value" id="reconDiffValue">—</div>
    </div>
    <div class="form-group" style="margin-top:12px;">
      <label class="form-label">Причина расхождения</label>
      <input type="text" name="note" class="form-control" maxlength="255" placeholder="Обязательно, если есть расхождение">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%;min-height:48px;" data-submit-once>Подтвердить</button>
  </form>
</div>

<?php if (!empty($history)): ?>
<div class="card">
  <div class="section-heading"><h3>Сверки</h3></div>
  <div class="mobile-list" data-testid="recon-history">
    <?php foreach ($history as $h): $d = (float)$h['difference']; ?>
    <div class="list-item">
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($h['reconciliation_number']) ?></div>
        <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y H:i', strtotime($h['created_at']))) ?> · факт <?= $fmt($h['counted']) ?></div>
      </div>
      <div class="list-item-right"><strong style="color:<?= $d == 0 ? '#142B25' : ($d > 0 ? '#16845B' : '#b42318') ?>;"><?= $d > 0 ? '+' : '' ?><?= $fmt($h['difference']) ?> с.</strong></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<style>
.form-card { max-width: 480px; margin: 0 auto 14px; }
.kv-row { display:flex; justify-content:space-between; gap:12px; padding:8px 0; }
.recon-diff { background:#16845B; color:#fff; border-radius:14px; padding:14px 16px; }
.recon-diff.bad { background:#b42318; }
.recon-diff-label { font-size:13px; opacity:.85; }
.recon-diff-value { font-size:26px; font-weight:800; }
</style>
<script>
(function () {
  var inp = document.getElementById('reconCounted'), box = document.getElementById('reconDiff'), out = document.getElementById('reconDiffValue');
  var exp = parseFloat(box.dataset.expected);
  inp.addEventListener('input', function () {
    var v = parseFloat(inp.value.replace(/[\s ]/g, '').replace(',', '.'));
    if (isNaN(v)) { out.textContent = '—'; box.classList.remove('bad'); return; }
    var d = Math.round((v - exp) * 100) / 100;
    out.textContent = (d > 0 ? '+' : '') + d.toFixed(2) + ' с.';
    box.classList.toggle('bad', d !== 0);
  });
  document.querySelector('form[data-testid="recon-form"]').addEventListener('submit', function () {
    var b = this.querySelector('[data-submit-once]'); setTimeout(function () { b.disabled = true; }, 0);
  });
})();
</script>
