<?php
$roleLabel = $role === 'owner' ? 'Владелец' : ($role === 'admin' ? 'Админ' : 'Сотрудник');
$plan = $subscription['plan'] ?? '';
$status = $subscription['status'] ?? '';
$isTrial = $plan === 'trial' || $status === 'trial';
?>

<div class="dh-wrap">
  <div class="welcome-card">
    <h2><?= htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?></h2>
    <p><?= htmlspecialchars($companyName) ?> · <?= htmlspecialchars($roleLabel) ?></p>
    <?php if ($subscription): ?>
    <p style="margin-top:8px; font-size:13px; opacity:.95;">
      <?php if ($isTrial && $daysLeft > 0): ?>
        Пробный период: <?= (int)$daysLeft ?> <?= $daysLeft === 1 ? 'день' : ($daysLeft < 5 ? 'дня' : 'дней') ?> осталось
      <?php elseif ($status === 'active' && $daysLeft > 0): ?>
        Подписка активна · <?= (int)$daysLeft ?> дней осталось
      <?php elseif (!empty($readOnly)): ?>
        Подписка истекла · только просмотр
      <?php else: ?>
        Подписка: <?= htmlspecialchars($status ?: $plan) ?>
      <?php endif; ?>
    </p>
    <?php endif; ?>
  </div>

  <div class="dh-grid">
    <?php if (\App\Middleware\PermissionMiddleware::can('invoices.view')): ?>
    <a href="/invoices" class="dh-tile">
      <div class="dh-tile-ico dh-ico-green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3h18v4H3z"/><path d="M5 7v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7"/><path d="M10 11h4"/></svg></div>
      <div class="dh-tile-label">Продажи</div>
      <div class="dh-tile-value"><?= number_format((float)$stats['total_sales'], 2, '.', ' ') ?> с.</div>
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('invoices.view')): ?>
    <a href="/invoices" class="dh-tile">
      <div class="dh-tile-ico dh-ico-blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h7l4 4v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14 3v4h4"/><path d="M9 13h6M9 17h6"/></svg></div>
      <div class="dh-tile-label">Накладные</div>
      <div class="dh-tile-value"><?= number_format((int)$stats['invoice_count']) ?></div>
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('debts.view')): ?>
    <a href="/debts" class="dh-tile">
      <div class="dh-tile-ico dh-ico-red"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M9 9.5c0-1.4 1.3-2.5 3-2.5s3 1 3 2.2c0 2.8-6 1.3-6 4.1 0 1.3 1.3 2.2 3 2.2s3-1 3-2.3"/></svg></div>
      <div class="dh-tile-label">Долг (общий)</div>
      <div class="dh-tile-value text-red"><?= number_format((float)$stats['total_debt'], 2, '.', ' ') ?> с.</div>
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('clients.view')): ?>
    <a href="/clients" class="dh-tile">
      <div class="dh-tile-ico dh-ico-green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7h-3V5a2 2 0 0 0-2-2H9a2 2 0 0 0-2 2v2H4a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1V8a1 1 0 0 0-1-1z"/><path d="M9 7V5h6v2"/></svg></div>
      <div class="dh-tile-label">Авансы</div>
      <div class="dh-tile-value"><?= number_format((float)($stats['total_advances'] ?? 0), 2, '.', ' ') ?> с.</div>
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('invoices.view')): ?>
    <a href="/invoices?status=returned" class="dh-tile">
      <div class="dh-tile-ico dh-ico-orange"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9a9 9 0 1 1 2.6 6.4"/><path d="M3 4v5h5"/></svg></div>
      <div class="dh-tile-label">Возвраты</div>
      <div class="dh-tile-value text-red"><?= number_format((float)$stats['total_return_credit'], 2, '.', ' ') ?> с.</div>
    </a>
    <?php endif; ?>
    <?php if (\App\Middleware\PermissionMiddleware::can('clients.view')): ?>
    <a href="/clients" class="dh-tile">
      <div class="dh-tile-ico dh-ico-blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1"/><circle cx="10" cy="7" r="4"/></svg></div>
      <div class="dh-tile-label">Клиенты</div>
      <div class="dh-tile-value"><?= number_format((int)$stats['client_count']) ?></div>
    </a>
    <?php endif; ?>
  </div>

  <?php if ((int)$stats['invoice_count'] === 0): ?>
  <div class="empty-state" style="margin-top:8px;">
    <div class="empty-text">Создайте первую накладную</div>
    <?php if (\App\Middleware\PermissionMiddleware::can('invoices.create')): ?>
    <a href="/invoices/create" class="btn btn-primary mt-16" style="min-height:48px; padding:12px 20px;">
      Создать накладную
    </a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<style>
.dh-wrap { max-width:720px; margin:0 auto; }
.dh-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:12px; }
.dh-tile { background:#fff; border-radius:14px; padding:14px; box-shadow:0 1px 4px rgba(0,0,0,.05); text-decoration:none; display:block; }
.dh-tile-ico { width:36px; height:36px; border-radius:10px; display:flex; align-items:center; justify-content:center; margin-bottom:8px; }
.dh-tile-ico svg { width:18px; height:18px; }
.dh-ico-green { background:var(--green-light); color:var(--green-dark); }
.dh-ico-blue { background:#dbeafe; color:#1d4ed8; }
.dh-ico-red { background:#fee2e2; color:#dc2626; }
.dh-ico-orange { background:#ffedd5; color:#c2410c; }
.dh-tile-label { font-size:12px; color:#6b7280; margin-bottom:4px; }
.dh-tile-value { font-size:16px; font-weight:800; color:#111827; word-break:break-word; }
@media (min-width:600px) { .dh-grid { grid-template-columns:1fr 1fr 1fr; } }
</style>
