<?php
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
$currentDebt = (float)($client['current_debt'] ?? $client['opening_debt']);
$advanceBalance = (float)($advanceBalance ?? 0);
$returnsCount = (int)($returnsCount ?? 0);
$returns = $returns ?? [];
$payments = $payments ?? [];

function cc_statusBadge(string $status): array {
    return match ($status) {
        'paid'      => ['badge-paid', 'Оплачена'],
        'partial'   => ['badge-partial', 'Частично оплачена'],
        'cancelled' => ['badge-secondary', 'Отменена'],
        'draft'     => ['badge-secondary', 'Черновик'],
        'returned'  => ['badge-danger', 'Возвращена'],
        default     => ['badge-debt', 'Не оплачена'],
    };
}
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="cc-wrap">
  <div class="cc-head">
    <div class="cc-head-row">
      <a href="/clients" class="cc-back" aria-label="Назад">←</a>
      <div class="cc-head-title">
        <h2><?= htmlspecialchars($client['name']) ?></h2>
        <p>Карточка клиента</p>
      </div>
      <a href="/clients/<?= (int)$client['id'] ?>/edit" class="cc-edit-btn" title="Изменить">✎</a>
    </div>
  </div>

  <div class="cc-stats">
    <div class="cc-stat">
      <div class="cc-stat-ico">💰</div>
      <div class="cc-stat-label">Общий долг</div>
      <div class="cc-stat-value <?= $currentDebt > 0 ? 'text-red' : '' ?>"><?= number_format($currentDebt, 2, '.', ' ') ?> с.</div>
    </div>
    <div class="cc-stat">
      <div class="cc-stat-ico">👛</div>
      <div class="cc-stat-label">Аванс</div>
      <div class="cc-stat-value"><?= number_format($advanceBalance, 2, '.', ' ') ?> с.</div>
    </div>
    <div class="cc-stat">
      <div class="cc-stat-ico">↩</div>
      <div class="cc-stat-label">Возвраты</div>
      <div class="cc-stat-value"><?= $returnsCount ?></div>
    </div>
  </div>

  <div class="cc-tabs" role="tablist">
    <button type="button" class="cc-tab active" data-tab="invoices">📄 Накладные</button>
    <button type="button" class="cc-tab" data-tab="returns">↩ Возвраты</button>
    <button type="button" class="cc-tab" data-tab="payments">👛 Платежи</button>
  </div>

  <div class="cc-panel" data-panel="invoices">
    <?php if (empty($invoices)): ?>
      <div class="empty-state" style="padding:24px;">
        <div class="empty-text">Накладных пока нет</div>
      </div>
    <?php else: foreach ($invoices as $inv): [$badgeClass, $badgeLabel] = cc_statusBadge($inv['status'] ?? 'unpaid'); ?>
      <div class="cc-card">
        <div class="cc-card-top">
          <div class="cc-card-no"><?= htmlspecialchars($inv['invoice_number']) ?></div>
          <span class="badge <?= $badgeClass ?>"><?= $badgeLabel ?></span>
        </div>
        <div class="cc-card-date"><?= date('d.m.Y', strtotime($inv['invoice_date'])) ?></div>
        <div class="cc-card-stats">
          <div><span>Сумма</span><strong><?= number_format((float)$inv['total'], 2, '.', ' ') ?> с.</strong></div>
          <div><span>Долг</span><strong class="<?= (float)($inv['debt_amount'] ?? 0) > 0 ? 'text-red' : 'text-green' ?>"><?= number_format((float)($inv['debt_amount'] ?? 0), 2, '.', ' ') ?> с.</strong></div>
        </div>
        <div class="cc-card-actions">
          <a href="/invoices/<?= (int)$inv['id'] ?>" class="btn btn-primary btn-sm cc-act-btn">👁 Открыть</a>
          <a href="/invoices/<?= (int)$inv['id'] ?>#returnForm" class="btn btn-secondary btn-sm cc-act-btn">↩ Возврат</a>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="cc-panel" data-panel="returns" hidden>
    <?php if (empty($returns)): ?>
      <div class="empty-state" style="padding:24px;">
        <div class="empty-text">Возвратов пока нет</div>
      </div>
    <?php else: foreach ($returns as $r): ?>
      <div class="cc-card">
        <div class="cc-card-top">
          <div class="cc-card-no">↩ <?= htmlspecialchars($r['return_number']) ?></div>
          <span class="cc-ret-sum">−<?= number_format((float)$r['total_credit'], 2, '.', ' ') ?> с.</span>
        </div>
        <div class="cc-card-date"><?= date('d.m.Y H:i', strtotime($r['return_date'])) ?> · по накладной <?= htmlspecialchars($r['invoice_number']) ?></div>
        <div class="cc-card-actions">
          <a href="/invoices/<?= (int)$r['source_invoice_id'] ?>" class="btn btn-secondary btn-sm cc-act-btn">👁 Исходная накладная</a>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="cc-panel" data-panel="payments" hidden>
    <?php if (empty($payments)): ?>
      <div class="empty-state" style="padding:24px;">
        <div class="empty-text">Платежей пока нет</div>
      </div>
    <?php else: foreach ($payments as $p): ?>
      <div class="cc-card">
        <div class="cc-card-top">
          <div class="cc-card-no">👛 <?= htmlspecialchars($p['invoice_number'] ?? 'Без накладной') ?></div>
          <span class="cc-pay-sum">+<?= number_format((float)$p['amount'], 2, '.', ' ') ?> с.</span>
        </div>
        <div class="cc-card-date"><?= date('d.m.Y H:i', strtotime($p['created_at'])) ?> · <?= htmlspecialchars((string)$p['payment_method']) ?></div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<style>
.cc-wrap { max-width:720px; margin:0 auto; }
.cc-head { background:#fff; border-radius:16px; padding:14px; box-shadow:0 1px 4px rgba(0,0,0,.05); margin-bottom:12px; }
.cc-head-row { display:flex; align-items:center; gap:10px; }
.cc-back { width:36px; height:36px; border-radius:10px; border:1px solid #e5e7eb; background:#fff; display:flex; align-items:center; justify-content:center; text-decoration:none; color:#374151; font-size:18px; flex-shrink:0; }
.cc-head-title { flex:1; min-width:0; }
.cc-head-title h2 { font-size:19px; font-weight:700; margin:0; word-break:break-word; }
.cc-head-title p { font-size:13px; color:#6b7280; margin:2px 0 0; }
.cc-edit-btn { width:36px; height:36px; border-radius:10px; border:1px solid #e5e7eb; background:#fff; display:flex; align-items:center; justify-content:center; text-decoration:none; color:#16a34a; font-size:16px; flex-shrink:0; }
.cc-stats { display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; margin-bottom:12px; }
.cc-stat { background:var(--green-light); border-radius:14px; padding:12px 8px; text-align:center; }
.cc-stat-ico { font-size:18px; margin-bottom:4px; }
.cc-stat-label { font-size:12px; color:#4b5563; margin-bottom:4px; }
.cc-stat-value { font-size:16px; font-weight:800; color:#111827; word-break:break-word; }
.cc-tabs { display:grid; grid-template-columns:1fr 1fr 1fr; gap:6px; background:#f3f4f6; border-radius:12px; padding:4px; margin-bottom:12px; }
.cc-tab { border:0; background:transparent; border-radius:9px; padding:9px 4px; font-size:13px; font-weight:600; color:#6b7280; cursor:pointer; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.cc-tab.active { background:var(--green); color:#fff; }
.cc-panel { display:grid; gap:10px; }
.cc-card { background:#fff; border-radius:14px; padding:12px 14px; box-shadow:0 1px 4px rgba(0,0,0,.05); }
.cc-card-top { display:flex; justify-content:space-between; align-items:center; gap:8px; }
.cc-card-no { font-weight:700; font-size:15px; color:#111827; word-break:break-word; }
.cc-card-date { font-size:12px; color:#9ca3af; margin-top:2px; }
.cc-card-stats { display:flex; gap:16px; margin-top:8px; }
.cc-card-stats > div { font-size:13px; color:#6b7280; display:flex; flex-direction:column; gap:2px; }
.cc-card-stats strong { font-size:14px; }
.cc-card-actions { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-top:10px; }
.cc-act-btn { min-height:40px; font-size:13px; display:flex; align-items:center; justify-content:center; gap:4px; text-decoration:none; }
.cc-ret-sum { font-weight:700; color:#dc2626; font-size:14px; }
.cc-pay-sum { font-weight:700; color:#16a34a; font-size:14px; }
.text-red { color:#dc2626; }
.text-green { color:#16a34a; }
.badge-danger { background:#fee2e2; color:#dc2626; }
@media (min-width:768px) {
  .cc-card-actions { max-width:360px; }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const tabs = document.querySelectorAll('.cc-tab');
  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      tabs.forEach((t) => t.classList.remove('active'));
      tab.classList.add('active');
      const name = tab.dataset.tab;
      document.querySelectorAll('.cc-panel').forEach((p) => {
        p.hidden = p.dataset.panel !== name;
      });
    });
  });
});
</script>
