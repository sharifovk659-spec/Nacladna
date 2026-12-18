<?php $fmt = fn($v) => number_format((float)$v, 2, '.', ' '); ?>
<div class="module-toolbar"><a href="/finance" class="btn btn-secondary btn-sm">← Касса</a></div>

<div class="stat-banner">
  <div class="stat-banner-label">Остаток · <?= htmlspecialchars($account['name']) ?></div>
  <div class="stat-banner-value" data-testid="ledger-balance"><?= $fmt($balance) ?> с.</div>
</div>

<div class="card">
  <div class="section-heading"><h3>Движения</h3></div>
  <?php if (empty($movements)): ?>
  <div class="empty-sub" style="padding:8px 0;">Движений денег пока нет.</div>
  <?php else: ?>
  <div class="mobile-list" data-testid="ledger-list">
    <?php foreach ($movements as $m):
        $in = (float)$m['amount_in'] > 0;
        $label = \App\Models\CashAccount::ROLE_LABELS[$m['role']] ?? $m['role'];
        $isStorno = $m['adjustment_of'] !== null;
    ?>
    <div class="list-item" data-role="<?= htmlspecialchars($m['role']) ?>">
      <div class="list-item-body">
        <div class="list-item-title"><?= htmlspecialchars($label) ?><?= $isStorno ? ' · сторно' : '' ?></div>
        <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y H:i', strtotime($m['created_at']))) ?><?= $m['note'] ? ' · ' . htmlspecialchars($m['note']) : '' ?></div>
      </div>
      <div class="list-item-right"><strong style="color:<?= $in ? '#16845B' : '#b42318' ?>;"><?= $in ? '+' : '−' ?><?= $fmt($in ? $m['amount_in'] : $m['amount_out']) ?> с.</strong></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<style>
.stat-banner { background:var(--green, #16845B); color:#fff; border-radius:14px; padding:18px 16px; margin-bottom:14px; }
.stat-banner-label { font-size:13px; opacity:.85; margin-bottom:6px; }
.stat-banner-value { font-size:28px; font-weight:800; }
.mobile-list .list-item-title { white-space:normal; }
</style>
