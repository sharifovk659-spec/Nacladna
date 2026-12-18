<?php $fmt = fn($v) => number_format((float)$v, 2, '.', ' '); ?>
<div class="rp-tiles">
  <?php foreach ($a['buckets'] as $k => $v): ?>
  <div class="rp-tile"><div class="rp-l"><?= htmlspecialchars($k) ?> дн.</div><div class="rp-v" data-bucket="<?= htmlspecialchars($k) ?>"><?= $fmt($v) ?> с.</div></div>
  <?php endforeach; ?>
</div>
<div class="stat-banner"><div class="rp-l" style="color:#fff;opacity:.85;">Всего долгов</div><div class="stat-banner-value" data-testid="aging-total"><?= $fmt($a['total']) ?> с.</div></div>
<div class="card">
  <div class="section-heading"><h3>Должники</h3></div>
  <?php if (empty($a['clients'])): ?><div class="empty-sub">Открытых долгов нет.</div><?php else: ?>
  <div class="mobile-list" data-testid="aging-list">
    <?php foreach ($a['clients'] as $c): ?>
    <a href="/debts/<?= (int)$c['client_id'] ?>" class="list-item">
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($c['client_name']) ?></div>
        <div class="list-item-sub">старейший долг: <?= (int)$c['oldest_days'] ?> дн.</div>
      </div>
      <div class="list-item-right"><strong><?= $fmt($c['total']) ?> с.</strong></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<a href="/reports/aging?format=csv" class="btn btn-primary rp-cta" data-testid="export-csv">Скачать CSV</a>
<style>
.rp-tiles { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px; }
.rp-tile { background:#fff; border:1px solid #e3e8e6; border-radius:14px; padding:14px; min-width:0; }
.rp-l { font-size:12px; color:#5b6f69; margin-bottom:6px; } .rp-v { font-size:18px; font-weight:800; color:#142B25; overflow-wrap:anywhere; }
.stat-banner { background:var(--green,#16845B); color:#fff; border-radius:14px; padding:16px; margin-bottom:14px; }
.stat-banner-value { font-size:26px; font-weight:800; }
.rp-cta { display:block; text-align:center; min-height:48px; line-height:36px; margin-top:10px; }
@media (min-width:1024px){ .rp-tiles{grid-template-columns:repeat(4,1fr);} .rp-filter{grid-template-columns:200px 200px auto;max-width:640px;} .rp-filter .btn{grid-column:auto;} .rp-cta{display:inline-block;padding:0 28px;margin-left:auto;} }
</style>
