<header class="top-header">
  <h1 class="page-title"><?= htmlspecialchars($pageTitle ?? 'Главная') ?></h1>
  <div class="header-actions">
    <?php if (($_SESSION['company_role'] ?? '') !== 'sales_agent'): ?>
    <a href="/support" class="notif-btn" id="supportBell" data-support-bell title="Поддержка" aria-label="Поддержка">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M18 8a6 6 0 0 0-12 0c0 8-3 8-3 10h18c0-2-3-2-3-10zM10 21h4"/></svg>
      <span class="support-badge support-badge-corner" data-support-badge hidden></span>
    </a>
    <?php endif; ?>
    <a href="/profile" class="avatar-link" title="Профиль" aria-label="Профиль">
    <?php if (!empty($_SESSION['user']['photo_url'])): ?>
    <img src="<?= htmlspecialchars($_SESSION['user']['photo_url']) ?>" class="avatar" alt="avatar">
    <?php else: ?>
    <div class="avatar-placeholder"><?= mb_substr($_SESSION['user']['first_name'] ?? 'U', 0, 1) ?></div>
    <?php endif; ?>
    </a>
  </div>
</header>
<?php
$showReadOnlyBanner = false;
if (!empty($_SESSION['company_id'])) {
    try {
        $showReadOnlyBanner = \App\Middleware\SubscriptionMiddleware::isReadOnly();
    } catch (\Throwable) {
        $showReadOnlyBanner = false;
    }
}
if ($showReadOnlyBanner): ?>
<div class="readonly-banner page-body" style="margin:0;padding-top:12px;padding-bottom:0;">
  Подписка истекла — доступ только для просмотра. <?php if (\App\Middleware\PermissionMiddleware::can('subscription.view')): ?><a href="/subscription">Продлить</a><?php endif; ?>
</div>
<?php endif; ?>
