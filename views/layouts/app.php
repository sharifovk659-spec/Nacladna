<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#16845B">
<title><?= htmlspecialchars($pageTitle ?? 'Накладная Cloud') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/main.css?v=<?= @filemtime(ROOT_DIR . '/public/assets/css/main.css') ?: time() ?>">
<meta name="csrf-token" content="<?= htmlspecialchars(\App\Helpers\Csrf::token()) ?>">
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<script>
(function () {
  var tg = window.Telegram && window.Telegram.WebApp;
  if (!tg) return;
  try {
    tg.ready();
    tg.expand();
    if (typeof tg.disableVerticalSwipes === 'function') {
      tg.disableVerticalSwipes();
    }
    document.documentElement.classList.add('tg-webapp');
    document.body.classList.add('tg-webapp');
    var tp = tg.themeParams || {};
    if (tp.bg_color) {
      document.documentElement.style.setProperty('--tg-bg', tp.bg_color);
      document.body.style.background = tp.bg_color;
    }
    var safeTop = (tg.safeAreaInset && tg.safeAreaInset.top) || 0;
    var safeBottom = (tg.safeAreaInset && tg.safeAreaInset.bottom) || 0;
    document.documentElement.style.setProperty('--safe-top', safeTop + 'px');
    document.documentElement.style.setProperty('--safe-bottom', safeBottom + 'px');
    if (typeof tg.setHeaderColor === 'function') {
      tg.setHeaderColor(tp.bg_color || '#ffffff');
    }
  } catch (e) {}
})();
</script>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%2316845B'/%3E%3Cpath d='M9 23V15M16 23V9M23 23v-11' stroke='white' stroke-width='3' stroke-linecap='round'/%3E%3C/svg%3E">
</head>
<body class="<?= isset($bodyClass) ? htmlspecialchars($bodyClass) : '' ?>">
<a href="#main" class="skip-link">Перейти к содержимому</a>

<?php if (!isset($hideNav) || !$hideNav): ?>
<?php require __DIR__ . '/sidebar.php'; ?>
<?php endif; ?>

<div class="main-content <?= isset($hideNav) && $hideNav ? 'full-width' : '' ?>">
  <?php if (!isset($hideHeader) || !$hideHeader): ?>
  <?php require __DIR__ . '/header.php'; ?>
  <?php endif; ?>

  <main id="main" class="page-body" tabindex="-1">
    <?php if ((!isset($hideNav) || !$hideNav) && !empty($_SESSION['company_id']) && !empty($_SESSION['user_id'])):
        $__sub = \App\Models\Subscription::findForCompany((int)$_SESSION['company_id']);
        $__left = \App\Models\Subscription::daysRemaining($__sub);
        $__ro = !\App\Models\Subscription::isWritable($__sub);
        if ($__ro || ($__left > 0 && $__left <= \App\Services\BillingService::intSetting('notify_days', 3))): ?>
    <a <?= \App\Middleware\PermissionMiddleware::can('subscription.view') ? 'href="/subscription"' : '' ?> class="alert alert-warning" data-testid="sub-banner" style="display:block;text-decoration:none;">
      <?= $__ro ? 'Подписка истекла — доступ только для просмотра. Продлить →' : 'Подписка заканчивается через ' . $__left . ' дн. Продлить →' ?>
    </a>
    <?php endif; endif; ?>
    <?= $content ?? '' ?>
  </main>
</div>

<?php if (!isset($hideBottomNav) || !$hideBottomNav): ?>
<?php require __DIR__ . '/bottom-nav.php'; ?>
<?php endif; ?>

<script src="/assets/js/app.js?v=<?= @filemtime(ROOT_DIR . '/public/assets/js/app.js') ?: time() ?>"></script>
<?php if ((!isset($hideNav) || !$hideNav) && !empty($_SESSION['company_id']) && !empty($_SESSION['user_id']) && ($_SESSION['company_role'] ?? '') !== 'sales_agent'): ?>
<script src="/assets/js/support-badge.js?v=<?= @filemtime(ROOT_DIR . '/public/assets/js/support-badge.js') ?: time() ?>"></script>
<?php endif; ?>
<?php if (isset($extraJs)): echo $extraJs; endif; ?>
</body>
</html>
