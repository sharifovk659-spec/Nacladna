<?php $fmt = fn($v) => number_format((float)$v, 2, '.', ' '); ?>
<?php if (!empty($flash)): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="fin-tiles">
  <div class="fin-tile">
    <div class="fin-tile-label">Касса агентов</div>
    <div class="fin-tile-value" data-testid="agent-cash-total"><?= $fmt($agentCash) ?> с.</div>
  </div>
  <div class="fin-tile">
    <div class="fin-tile-label">Касса владельца</div>
    <div class="fin-tile-value" data-testid="company-cash-balance"><?= $fmt($balance) ?> с.</div>
  </div>
</div>

<div class="fin-grid">
<div class="card">
  <div class="section-heading"><h3>Счета</h3></div>
  <div class="mobile-list">
    <a href="/finance/ledger" class="list-item">
      <div class="list-item-icon" style="background:var(--green-light, #e4f3ec);">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="13" rx="2"/><path d="M2 10h20M6 15h4"/></svg>
      </div>
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($account['name']) ?></div>
        <div class="list-item-sub">История денег</div>
      </div>
      <div class="list-item-right"><strong><?= $fmt($balance) ?> с.</strong></div>
    </a>
  </div>
</div>

<div class="card">
  <div class="section-heading"><h3>Действия</h3></div>
  <div class="mobile-list">
    <?php if ($canManage): ?>
    <a href="/finance/deposit" class="list-item" data-testid="action-deposit">
      <div class="list-item-body"><div class="list-item-title">Внести деньги</div></div><div class="list-item-right">›</div>
    </a>
    <a href="/finance/withdraw" class="list-item" data-testid="action-withdraw">
      <div class="list-item-body"><div class="list-item-title">Выдать деньги</div></div><div class="list-item-right">›</div>
    </a>
    <?php endif; ?>
    <?php if ($canReconcile): ?>
    <a href="/finance/reconcile" class="list-item" data-testid="action-reconcile">
      <div class="list-item-body"><div class="list-item-title">Сверка кассы</div></div><div class="list-item-right">›</div>
    </a>
    <?php endif; ?>
    <?php if ($canResult): ?>
    <a href="/finance/result" class="list-item" data-testid="action-result">
      <div class="list-item-body"><div class="list-item-title">Финансовый результат</div></div><div class="list-item-right">›</div>
    </a>
    <?php endif; ?>
    <?php if ($canExpenses): ?>
    <a href="/expenses" class="list-item" data-testid="action-expenses">
      <div class="list-item-body"><div class="list-item-title">Расходы</div></div><div class="list-item-right">›</div>
    </a>
    <?php endif; ?>
  </div>
</div>

<a href="/finance/ledger" class="btn btn-primary btn-block fin-cta">Открыть движения</a>
</div>
<style>
@media (min-width:1024px){ .fin-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start;} .fin-grid .card{margin-bottom:0;} }
.fin-tiles { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px; }
.fin-tile { background:#fff; border:1px solid #e3e8e6; border-radius:14px; padding:14px; min-width:0; }
.fin-tile-label { font-size:12px; color:#5b6f69; margin-bottom:6px; }
.fin-tile-value { font-size:18px; font-weight:800; color:#142B25; overflow-wrap:anywhere; }
.fin-cta { display:block; text-align:center; min-height:48px; line-height:48px; margin-top:6px; }
</style>
