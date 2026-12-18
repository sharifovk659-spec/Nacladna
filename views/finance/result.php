<?php $fmt = fn($v) => number_format((float)$v, 2, '.', ' '); ?>
<form method="GET" action="/finance/result" class="rp-filter" data-testid="result-filter">
  <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from) ?>" aria-label="С даты">
  <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to) ?>" aria-label="По дату">
  <button type="submit" class="btn btn-secondary">Показать</button>
</form>
<div class="rp-tiles">
  <div class="rp-tile"><div class="rp-l">Чистые продажи</div><div class="rp-v" data-testid="res-net-sales"><?= $fmt($r['net_sales']) ?> с.</div></div>
  <div class="rp-tile"><div class="rp-l">Себестоимость</div><div class="rp-v" data-testid="res-cogs"><?= $fmt($r['net_cogs']) ?> с.</div></div>
  <div class="rp-tile"><div class="rp-l">Валовая прибыль</div><div class="rp-v" data-testid="res-gross"><?= $fmt($r['gross_profit']) ?> с.</div></div>
  <div class="rp-tile"><div class="rp-l">Расходы</div><div class="rp-v" data-testid="res-expenses"><?= $fmt($r['expenses']) ?> с.</div></div>
</div>
<div class="card">
  <div class="section-heading"><h3>Результат</h3></div>
  <div class="kv-row"><span>Операционная прибыль</span><strong data-testid="res-operating"><?= $fmt($r['operating_profit']) ?> с.</strong></div>
</div>
<?php if ($r['has_unknown_cost']): ?>
<div class="rp-note rp-warn" data-testid="res-unknown">Не вошло в прибыль: <?= (int)$r['excluded_count'] ?> док. на сумму <?= $fmt($r['excluded_sales']) ?> с. — неизвестна себестоимость.</div>
<?php endif; ?>
<div class="rp-note">Не включает налоги и прочие неучтённые статьи. Расходы — по дате расхода, за вычетом сторно.</div>
<a href="/finance/result?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&format=csv" class="btn btn-primary rp-cta" data-testid="export-csv">Скачать CSV</a>
<style>
.rp-filter { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px; }
.rp-filter .form-control, .rp-filter .btn { min-width:0; min-height:44px; } .rp-filter .btn { grid-column:1 / -1; }
.rp-tiles { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px; }
.rp-tile { background:#fff; border:1px solid #e3e8e6; border-radius:14px; padding:14px; min-width:0; }
.rp-l { font-size:12px; color:#5b6f69; margin-bottom:6px; } .rp-v { font-size:18px; font-weight:800; color:#142B25; overflow-wrap:anywhere; }
.kv-row { display:flex; justify-content:space-between; gap:12px; padding:8px 0; } .kv-row strong { font-size:18px; }
.rp-note { background:#e8f1ed; color:#3d5a50; border-radius:12px; padding:12px 14px; margin:12px 0; font-size:14px; }
.rp-warn { background:#fff3dc; color:#7a5200; }
.rp-cta { display:block; text-align:center; min-height:48px; line-height:36px; }
@media (min-width:1024px){ .rp-tiles{grid-template-columns:repeat(4,1fr);} .rp-filter{grid-template-columns:200px 200px auto;max-width:640px;} .rp-filter .btn{grid-column:auto;} .rp-cta{display:inline-block;padding:0 28px;margin-left:auto;} }
</style>
