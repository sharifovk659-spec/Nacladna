<?php
$fmt = fn($v) => number_format((float)$v, 2, '.', ' ');
$isStorno = $expense['adjustment_of'] !== null;
$status = $isStorno ? 'Сторно' : ($expense['reversed_by'] ? 'Сторнирован' : 'Проведён');
?>
<?php if (!empty($flash)): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-error" data-testid="expense-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="module-toolbar"><a href="/expenses" class="btn btn-secondary btn-sm">← Расходы</a></div>

<div class="card">
  <div class="section-heading"><h3><?= htmlspecialchars($expense['expense_number']) ?> · <?= htmlspecialchars(mb_strtolower($status)) ?></h3></div>
  <div class="kv" data-testid="expense-details">
    <div class="kv-row"><span>Категория</span><strong><?= htmlspecialchars($expense['category']) ?></strong></div>
    <div class="kv-row"><span>Сумма</span><strong><?= $fmt($expense['amount']) ?> с.</strong></div>
    <div class="kv-row"><span>Счёт</span><strong><?= htmlspecialchars($expense['account_name']) ?></strong></div>
    <div class="kv-row"><span>Дата</span><strong><?= htmlspecialchars(date('d.m.Y', strtotime($expense['expense_date']))) ?></strong></div>
    <?php if (!empty($expense['note'])): ?><div class="kv-row"><span>Комментарий</span><strong><?= htmlspecialchars($expense['note']) ?></strong></div><?php endif; ?>
    <div class="kv-row"><span>Статус</span><strong data-testid="expense-status"><?= htmlspecialchars($status) ?></strong></div>
  </div>
</div>

<?php if ($canCreate && !$isStorno && !$expense['reversed_by']): ?>
<form method="POST" action="/expenses/<?= (int)$expense['id'] ?>/reverse" onsubmit="return confirm('Сторнировать расход? Деньги вернутся в кассу.');">
  <?= \App\Helpers\Csrf::field() ?>
  <button type="submit" class="btn btn-secondary btn-block" style="min-height:48px;width:100%;" data-testid="reverse-expense">Сторнировать расход</button>
</form>
<?php endif; ?>
<a href="/finance/ledger" class="btn btn-primary" style="display:block;text-align:center;min-height:48px;line-height:36px;margin-top:10px;">История</a>

<style>
.kv-row { display:flex; justify-content:space-between; gap:12px; padding:10px 0; border-bottom:1px solid #eef1f0; }
.kv-row:last-child { border-bottom:0; }
.kv-row span { color:#5b6f69; }
.kv-row strong { text-align:right; overflow-wrap:anywhere; }
</style>
