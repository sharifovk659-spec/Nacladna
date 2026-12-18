<?php $fmt = fn($v) => number_format((float)$v, 2, '.', ' '); ?>
<div class="rp-tabs" data-testid="breakdown-tabs">
  <?php foreach (['channel' => 'Каналы', 'agent' => 'Агенты', 'product' => 'Товары'] as $k => $t): ?>
  <a href="/reports/breakdown?by=<?= $k ?>&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>" class="rp-tab <?= $by === $k ? 'on' : '' ?>" data-tab="<?= $k ?>"><?= $t ?></a>
  <?php endforeach; ?>
</div>
<form method="GET" action="/reports/breakdown" class="rp-filter">
  <input type="hidden" name="by" value="<?= htmlspecialchars($by) ?>">
  <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from) ?>" aria-label="С даты">
  <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to) ?>" aria-label="По дату">
  <button type="submit" class="btn btn-secondary">Показать</button>
</form>
<div class="stat-banner"><div class="rp-l" style="color:#fff;opacity:.85;">Чистые продажи</div><div class="stat-banner-value" data-testid="breakdown-total"><?= $fmt($b['total']) ?> с.</div></div>
<div class="card">
  <div class="section-heading"><h3><?= htmlspecialchars($labels[$by]) ?></h3></div>
  <?php if (empty($b['rows'])): ?><div class="empty-sub">Нет продаж за период.</div><?php else: ?>
  <div class="mobile-list" data-testid="breakdown-list">
    <?php foreach ($b['rows'] as $r): ?>
    <div class="list-item">
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($r['label']) ?></div>
        <div class="list-item-sub"><?= $by === 'product' ? 'продано: ' : 'накладных: ' ?><?= htmlspecialchars($r['qty']) ?></div>
      </div>
      <div class="list-item-right"><strong><?= $fmt($r['amount']) ?> с.</strong></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php if ($by === 'product'): ?><div class="rp-note">Суммы по строкам накладных (после скидки на строку, до скидки на всю накладную) за вычетом возвратов.</div><?php endif; ?>
<a href="/reports/breakdown?by=<?= $by ?>&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&format=csv" class="btn btn-primary rp-cta" data-testid="export-csv">Скачать CSV</a>
<style>
.rp-tabs { display:flex; gap:6px; margin-bottom:12px; }
.rp-tab { flex:1; text-align:center; padding:10px 6px; border-radius:12px; background:#fff; border:1px solid #e3e8e6; color:#142B25; font-weight:600; text-decoration:none; min-width:0; }
.rp-tab.on { background:#16845B; color:#fff; border-color:#16845B; }
.rp-filter { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px; }
.rp-filter .form-control, .rp-filter .btn { min-width:0; min-height:44px; } .rp-filter .btn { grid-column:1 / -1; }
.rp-l { font-size:12px; color:#5b6f69; }
.stat-banner { background:var(--green,#16845B); color:#fff; border-radius:14px; padding:16px; margin-bottom:14px; }
.stat-banner-value { font-size:26px; font-weight:800; }
.rp-note { background:#e8f1ed; color:#3d5a50; border-radius:12px; padding:12px 14px; margin:12px 0; font-size:14px; }
.rp-cta { display:block; text-align:center; min-height:48px; line-height:36px; margin-top:10px; }
@media (min-width:1024px){ .rp-tiles{grid-template-columns:repeat(4,1fr);} .rp-filter{grid-template-columns:200px 200px auto;max-width:640px;} .rp-filter .btn{grid-column:auto;} .rp-cta{display:inline-block;padding:0 28px;margin-left:auto;} }
</style>
