<?php $fmt = fn($v) => number_format((float)$v, 2, '.', ' '); ?>
<?php if (!empty($flash)): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<form method="GET" action="/expenses" class="exp-filter" data-testid="expense-filter">
  <select name="category" aria-label="Категория" class="form-control">
    <option value="">Все категории</option>
    <?php foreach ($categories as $c): ?>
    <option value="<?= htmlspecialchars($c) ?>" <?= ($category ?? '') === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from ?? '') ?>" aria-label="С даты">
  <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to ?? '') ?>" aria-label="По дату">
  <button type="submit" class="btn btn-secondary">Показать</button>
</form>

<div class="stat-banner">
  <div class="stat-banner-label">Расходы за выбранный период</div>
  <div class="stat-banner-value" data-testid="expense-total"><?= $fmt($total) ?> с.</div>
</div>

<div class="card">
  <div class="section-heading"><h3>Расходы</h3></div>
  <?php if (empty($expenses)): ?>
  <div class="empty-sub" style="padding:8px 0;">Расходов пока нет.</div>
  <?php else: ?>
  <div class="mobile-list" data-testid="expense-list">
    <?php foreach ($expenses as $e): $isStorno = $e['adjustment_of'] !== null; ?>
    <a href="/expenses/<?= (int)$e['id'] ?>" class="list-item">
      <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M9 14h6"/></svg>
      </div>
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($e['expense_number']) ?> · <?= htmlspecialchars($e['category']) ?></div>
        <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y', strtotime($e['expense_date']))) ?><?= $isStorno ? ' · сторно' : ($e['reversed_by'] ? ' · сторнирован' : '') ?></div>
      </div>
      <div class="list-item-right"><strong><?= $isStorno ? '−' : '' ?><?= $fmt($e['amount']) ?> с.</strong></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($canCreate): ?>
<a href="/expenses/create" class="btn btn-primary exp-cta" data-testid="new-expense">Новый расход</a>
<?php endif; ?>

<style>
.exp-filter { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px; }
.exp-filter select { grid-column:1 / -1; }
.exp-filter .form-control, .exp-filter .btn { min-width:0; min-height:44px; }
.exp-filter .btn { grid-column:1 / -1; }
.stat-banner { background:var(--green, #16845B); color:#fff; border-radius:14px; padding:18px 16px; margin-bottom:14px; }
.stat-banner-label { font-size:13px; opacity:.85; margin-bottom:6px; }
.stat-banner-value { font-size:28px; font-weight:800; }
.exp-cta { display:block; text-align:center; min-height:48px; line-height:36px; margin-top:6px; }
</style>
