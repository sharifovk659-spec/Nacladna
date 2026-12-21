<?php
$cats = require __DIR__ . '/_data.php';
$titles = [
  'home' => $t('Оптовая торговля под контролем', 'Савдои яклухт зери назорат'), 'features' => $t('Возможности CRM', 'Имкониятҳои CRM'),
  'solutions' => $t('Решения для оптовиков', 'Ҳалҳо барои яклухтфурӯшон'), 'pricing' => $t('Тарифы SAVFIN', 'Тарифҳои SAVFIN'),
  'demo' => $t('Демонстрация', 'Намоиш'), 'academy' => $t('Обучение', 'Омӯзиш'), 'support' => $t('Поддержка', 'Дастгирӣ'),
  'register' => $t('Регистрация компании', 'Бақайдгирии ширкат'), 'login' => $t('Вход в SAVFIN', 'Воридшавӣ ба SAVFIN'),
  'recover' => $t('Восстановление доступа', 'Барқарор кардани дастрасӣ'), 'contacts' => $t('Контакты', 'Тамос'), 'faq' => $t('Частые вопросы', 'Саволу ҷавоб'),
  'connect' => $t('Подключение Telegram', 'Пайваст кардани Telegram'), 'privacy' => $t('Политика конфиденциальности', 'Сиёсати махфият'), 'terms' => $t('Условия использования', 'Шартҳои истифода'),
];
$title = $page === 'feature' ? $cats[$slug]['name'] : $titles[$page];
$desc = $page === 'feature' ? $cats[$slug]['lead'] : $t('SAVFIN WHOLESALE — CRM для оптовиков: накладные, долги, возвраты, склад, агенты и касса. Работает в Telegram и в браузере.',
  'SAVFIN WHOLESALE — CRM барои яклухтфурӯшон: фактура, қарз, баргардонӣ, анбор, агентҳо ва касса. Дар Telegram ва браузер кор мекунад.');
$nav = ['features' => $t('Возможности', 'Имкониятҳо'), 'solutions' => $t('Решения', 'Ҳалҳо'), 'pricing' => $t('Тарифы', 'Тарифҳо'), 'academy' => $t('Обучение', 'Омӯзиш'), 'support' => $t('Поддержка', 'Дастгирӣ')];
$current = $page === 'feature' ? 'features' : $page;
$home = self::isMarketingHost() ? '/' : '/site';
$ver = static fn(string $f): string => '/assets/' . $f . '?v=' . (int)@filemtime(ROOT_DIR . '/public/assets/' . $f);
?><!DOCTYPE html>
<html lang="<?= $lang === 'tj' ? 'tg' : 'ru' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($title) ?> — SAVFIN WHOLESALE</title>
<meta name="description" content="<?= $h($desc) ?>">
<link rel="canonical" href="<?= $h($base . $path . '?lang=' . $lang) ?>">
<link rel="alternate" hreflang="ru" href="<?= $h($base . $path . '?lang=ru') ?>">
<link rel="alternate" hreflang="tg" href="<?= $h($base . $path . '?lang=tj') ?>">
<meta property="og:title" content="<?= $h($title) ?> — SAVFIN WHOLESALE">
<meta property="og:description" content="<?= $h($desc) ?>">
<meta property="og:type" content="website">
<meta property="og:image" content="<?= $h($base) ?>/assets/images/site/hero-devices.webp">
<meta name="theme-color" content="#16845B">
<link rel="preload" href="/assets/fonts/inter-cyrillic.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $ver('css/site.css') ?>">
<script src="<?= $ver('js/site.js') ?>" defer></script>
<?php if ($gaId && $consent === 'yes'): ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= $h($gaId) ?>"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','<?= $h($gaId) ?>',{anonymize_ip:true});</script>
<?php endif; ?>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%2316845B'/%3E%3Cpath d='M9 23V15M16 23V9M23 23v-11' stroke='white' stroke-width='3' stroke-linecap='round'/%3E%3C/svg%3E">
</head>
<body>
<a class="skip" href="#main"><?= $t('Перейти к содержимому', 'Гузаштан ба мундариҷа') ?></a>
<header class="hd"><div class="wrap hd-in">
  <a class="brand" href="<?= $home ?>"><span class="logo" aria-hidden="true">S</span><span><b>SAVFIN</b><small>WHOLESALE</small></span></a>
  <nav aria-label="<?= $t('Основное меню', 'Менюи асосӣ') ?>">
    <input type="checkbox" id="menu" class="menu-check"><label for="menu" class="menu-btn"><span class="burger" aria-hidden="true"></span><?= $t('Меню', 'Меню') ?></label>
    <div class="links">
      <?php foreach ($nav as $k => $label): ?><a href="<?= self::PAGES[$k] ?>"<?= $current === $k ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?>
      <span class="langs"><a href="?lang=ru" hreflang="ru" <?= $lang === 'ru' ? 'aria-current="true"' : '' ?>>RU</a><a href="?lang=tj" hreflang="tg" <?= $lang === 'tj' ? 'aria-current="true"' : '' ?>>TJ</a></span>
      <a class="login" href="/login"><?= $t('Войти', 'Ворид шудан') ?></a>
      <a class="btn sm" href="/register"><?= $t('Попробовать', 'Санҷидан') ?></a>
    </div>
  </nav>
</div></header>
<main id="main">
<?= $content ?>
</main>
<footer class="ft"><div class="wrap ft-grid">
  <div><a class="brand" href="<?= $home ?>"><span class="logo" aria-hidden="true">S</span><span><b>SAVFIN</b><small>WHOLESALE</small></span></a><p><?= $t('CRM для оптовой торговли: накладные, долги, склад, агенты и касса.', 'CRM барои савдои яклухт: фактура, қарз, анбор, агентҳо ва касса.') ?></p></div>
  <div><strong><?= $t('Продукт', 'Маҳсулот') ?></strong><a href="/features"><?= $t('Возможности', 'Имкониятҳо') ?></a><a href="/solutions"><?= $t('Решения', 'Ҳалҳо') ?></a><a href="/pricing"><?= $t('Тарифы', 'Тарифҳо') ?></a><a href="/demo"><?= $t('Демо', 'Намоиш') ?></a></div>
  <div><strong><?= $t('Помощь', 'Кӯмак') ?></strong><a href="/academy"><?= $t('Обучение', 'Омӯзиш') ?></a><a href="/faq">FAQ</a><a href="/contacts"><?= $t('Контакты', 'Тамос') ?></a><a href="/recover"><?= $t('Восстановление доступа', 'Барқарор кардани дастрасӣ') ?></a></div>
  <div><strong><?= $t('Документы', 'Ҳуҷҷатҳо') ?></strong><a href="/privacy"><?= $t('Конфиденциальность', 'Махфият') ?></a><a href="/terms"><?= $t('Условия', 'Шартҳо') ?></a><a href="/connect-telegram">Telegram</a></div>
</div><div class="wrap ft-end">© <?= date('Y') ?> SAVFIN WHOLESALE</div></footer>
<?php $supportBot = \App\Services\SupportTelegram::botUrl(); $widget = [
  'variant' => \App\Services\SupportWidget::variant(), 'container' => '#savfin-support', 'label' => $t('Поддержка', 'Дастгирӣ'),
  'items' => \App\Services\SupportWidget::items($lang, $supportBot, $_ENV, $supportContact),
  'zIndex' => 29, // under the cookie consent (30), above the sticky header (20)
]; ?>
<div id="savfin-support" data-testid="support-fab" data-variant="<?= $widget['variant'] ?>"></div>
<script type="application/json" id="savfin-support-config"><?= json_encode($widget, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= $ver('savfin-support/support.js') ?>" defer></script>
<script src="<?= $ver('js/support-widget.js') ?>" defer></script>
<noscript><a class="fab" href="<?= $h($supportBot !== '' ? $supportBot : '/contacts') ?>"><span><?= $t('Поддержка', 'Дастгирӣ') ?></span></a></noscript>
<?php if ($gaId && $consent === ''): ?>
<div class="consent" id="consent" role="dialog" aria-label="Cookie">
  <p><?= $t('Разрешить обезличенную аналитику посещений?', 'Ба таҳлили беноми боздидҳо иҷозат медиҳед?') ?></p>
  <button type="button" class="btn" data-consent="yes"><?= $t('Разрешить', 'Иҷозат') ?></button>
  <button type="button" class="btn alt" data-consent="no"><?= $t('Отклонить', 'Рад кардан') ?></button>
</div>
<?php endif; ?>
</body>
</html>
