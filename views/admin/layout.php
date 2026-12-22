<?php
use App\Controllers\Admin\AdminAuthController as AA;
$h = fn($v) => htmlspecialchars((string)$v);
$nav = $nav ?? '';
$items = [
  'Платформа' => array_merge([['dashboard', '/admin/dashboard', 'Обзор'], ['companies', '/admin/companies', 'Компании'], ['users', '/admin/users', 'Пользователи'], ['subscriptions', '/admin/subscriptions', 'Подписки'], ['plans', '/admin/plans', 'Тарифы'], ['payments', '/admin/payments', 'Оплаты']],
    AA::can('billing') ? [['revenue', '/admin/revenue', 'Доход'], ['promos', '/admin/promos', 'Промокоды']] : []),
  'Операции' => array_merge([['support', '/admin/support', 'Поддержка']], AA::can('support') ? [['leads', '/admin/leads', 'Заявки с сайта']] : [],
    [['notifications', '/admin/notifications', 'Уведомления'], ['logs', '/admin/logs', 'Логи']],
    AA::can('manage') ? [['backups', '/admin/backups', 'Резервные копии'], ['security', '/admin/security', 'Безопасность']] : [], [['settings', '/admin/settings', 'Настройки']]),
];
$ic = [
  'dashboard' => 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10', 'companies' => 'M4 21V4h11v17M15 9h5v12M2 21h20M8 8h3M8 12h3M8 16h3',
  'users' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6', 'plans' => 'M4 20V9M10 20V4M16 20v-7M2 20h20',
  'payments' => 'M6 3h9l4 4v14H6zM9 12h7M9 16h7', 'revenue' => 'M3 7h15v12H3zM3 7l12-3v3M15 13h6',
  'notifications' => 'M6 16V10a6 6 0 0 1 12 0v6l2 2H4zM10 21h4', 'logs' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l4 2',
  'settings' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
  'subscriptions' => 'M3 7h15v12H3zM3 7l12-3v3M15 13h6', 'promos' => 'M19 5L5 19M7 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
  'support' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7M12 17h.01', 'leads' => 'M3 6h18v12H3zM3 7l9 7 9-7',
  'backups' => 'M12 3l8 4v10l-8 4-8-4V7zM4 7l8 4 8-4M12 11v10', 'security' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
];
?><!DOCTYPE html>
<html lang="ru"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $h($title) ?> — SAVFIN Admin</title>
<style>
*{box-sizing:border-box}body{margin:0;font:14px/1.45 -apple-system,Segoe UI,Roboto,sans-serif;background:#F4F6F9;color:#142B25}
a{color:#16845B}a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:2px solid #16845B;outline-offset:2px}
.side{position:fixed;inset:0 auto 0 0;width:220px;background:#142B25;color:#fff;overflow-y:auto;padding:14px 10px}
.brand{font-weight:800;font-size:18px;padding:4px 10px 12px}.brand small{display:block;font-size:10px;letter-spacing:.12em;opacity:.7}
.grp{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:rgba(255,255,255,.66);padding:12px 10px 4px}
.side a{display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.85);text-decoration:none;padding:8px 10px;border-radius:9px;margin-bottom:2px}.side a:hover{background:rgba(255,255,255,.08)}.side a.on{background:#1F6B4F;color:#fff}.side svg{width:18px;height:18px;flex:none;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}.logo{float:left;width:36px;height:36px;border-radius:10px;background:#16845B;display:grid;place-items:center;margin-right:10px;font-size:22px}
.top{margin-left:220px;background:#fff;border-bottom:1px solid #e3e8e6;padding:10px 24px;display:flex;justify-content:space-between;align-items:center;gap:10px}
main{margin-left:220px;padding:20px 24px 40px;max-width:1400px}
h1{font-size:24px;margin:0 0 4px}h2{font-size:16px;margin:0 0 10px}.sub{color:#5b6f69;margin:0 0 16px}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:14px}
.kpi,.card{background:#fff;border:1px solid #e3e8e6;border-radius:14px;padding:14px 16px}.card{margin-bottom:14px;min-width:0}
.kpi span{display:block;font-size:12px;color:#5b6f69}.kpi b{font-size:22px}.kpi a{text-decoration:none;color:inherit;display:block}
.cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:14px}
.tw{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:8px 10px;border-bottom:1px solid #eef1f0;text-align:left;vertical-align:top}th{font-size:11px;text-transform:uppercase;color:#5b6f69;white-space:nowrap}td.n,th.n{text-align:right;white-space:nowrap}
.filters{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}
input,select,textarea{font:inherit;padding:8px 10px;border:1px solid #cfd8d5;border-radius:9px;background:#fff;color:inherit;min-width:0;max-width:100%}
button,.btn{font:inherit;font-weight:600;padding:8px 14px;border-radius:9px;border:1px solid #16845B;background:#16845B;color:#fff;cursor:pointer;text-decoration:none;display:inline-block}
.btn2{background:#fff;color:#142B25;border-color:#cfd8d5}.danger{background:#b42318;border-color:#b42318}button:disabled{opacity:.5;cursor:default}
form.inline{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:0 0 8px}
.badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:600;background:#eef1f0;white-space:nowrap}
.sf-badge{display:inline-flex;align-items:center;justify-content:center;min-width:17px;height:17px;padding:0 5px;border-radius:999px;background:#e5484d;color:#fff;font-size:10.5px;font-weight:700;line-height:17px;margin-left:auto}
.side a .sf-badge{margin-left:auto}
.bell{position:relative;background:none;border:none;color:#142B25;cursor:pointer;padding:6px;display:inline-flex}
.bell svg{width:20px;height:20px}
.bell .sf-badge{position:absolute;top:0;right:0;margin-left:0;box-shadow:0 0 0 2px #fff}
.sf-toast-wrap{position:fixed;top:14px;right:14px;z-index:10000;display:flex;flex-direction:column;gap:8px;width:340px}
.sf-toast{background:#fff;border:1px solid #e3e8e6;border-left:4px solid #16845B;border-radius:12px;box-shadow:0 14px 34px -14px rgba(20,43,37,.35);padding:12px 14px;cursor:pointer;text-decoration:none;color:#142B25;display:block}
.sf-toast b{display:block;font-size:13.5px}.sf-toast span{font-size:12.5px;color:#5b6f69}
.b-active,.b-confirmed{background:#dcf2e8;color:#0e6242}.b-trial,.b-pending{background:#fff3dc;color:#7a5200}.b-expired,.b-rejected,.b-suspended{background:#fde8e6;color:#8c1c13}
.msg{padding:10px 14px;border-radius:10px;margin-bottom:12px;background:#dcf2e8;color:#0e6242}.err{background:#fde8e6;color:#8c1c13}
.bars{display:flex;align-items:flex-end;gap:6px;height:150px}.bars div{flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%;min-width:0;font-size:10px;color:#5b6f69}.bars i{display:block;width:100%;background:#16845B;border-radius:5px 5px 0 0;min-height:2px}
.kv{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid #eef1f0}
.field{display:flex;flex-direction:column;gap:4px;margin-bottom:10px}.field label{font-size:12px;color:#5b6f69}
@media(max-width:860px){.side{position:static;width:auto;display:flex;gap:4px;overflow-x:auto;padding:8px}.brand,.grp{display:none}.side a{white-space:nowrap}.top,main{margin-left:0}main{padding:14px}.cols{grid-template-columns:minmax(0,1fr)}.top{padding:10px 14px}}
</style></head><body>
<nav class="side" aria-label="Разделы">
  <div class="brand"><span class="logo" aria-hidden="true">S</span>SAVFIN<small>SUPER ADMIN</small></div>
  <?php foreach ($items as $group => $links): ?><div class="grp"><?= $h($group) ?></div>
    <?php foreach ($links as [$key, $url, $label]): ?><a href="<?= $url ?>" class="<?= $nav === $key ? 'on' : '' ?>" <?= $nav === $key ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $ic[$key] ?>"/></svg><?= $label ?><?php if ($key === 'support' && AA::can('support')): ?><span class="sf-badge" data-sf-admin-badge hidden></span><?php endif; ?></a><?php endforeach; ?>
  <?php endforeach; ?>
</nav>
<div class="top">
  <?php if (AA::can('support')): ?>
  <a class="bell" href="/admin/support" title="Поддержка" aria-label="Поддержка" data-sf-admin-bell>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="M18 8a6 6 0 0 0-12 0c0 8-3 8-3 10h18c0-2-3-2-3-10zM10 21h4"/></svg>
    <span class="sf-badge" data-sf-admin-badge hidden></span>
  </a>
  <?php endif; ?>
  <span><?= $h($_SESSION['admin_username'] ?? '') ?> · <b><?= $h($_SESSION['admin_role'] ?? '') ?></b></span>
  <form method="POST" action="/admin/logout" style="margin:0"><?= \App\Helpers\Csrf::field() ?><button class="btn btn2" type="submit">Выйти</button></form></div>
<?php if (AA::can('support')): ?>
<script src="/assets/js/admin-support-badge.js?v=<?= @filemtime(ROOT_DIR . '/public/assets/js/admin-support-badge.js') ?: time() ?>"></script>
<?php endif; ?>
<main>
  <h1><?= $h($title) ?></h1>
  <?php if (!empty($flash)): ?><div class="msg" data-testid="flash"><?= $h($flash) ?></div><?php endif; ?>
  <?php if (!empty($flashError)): ?><div class="msg err" data-testid="flash-error"><?= $h($flashError) ?></div><?php endif; ?>
  <?= $content ?>
</main></body></html>
