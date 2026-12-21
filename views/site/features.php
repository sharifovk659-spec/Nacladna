<?php $cats = require __DIR__ . '/_data.php'; ?>
<?= $hero($t('Возможности', 'Имкониятҳо'), $t('Всё для оптовой торговли в одной системе', 'Ҳама чиз барои савдои яклухт дар як система'), $t('Только то, что уже работает в SAVFIN.', 'Танҳо он чи дар SAVFIN аллакай кор мекунад.'), $img('laptop', $t('SAVFIN на ноутбуке', 'SAVFIN дар ноутбук'), true), $btn('/demo', $t('Посмотреть демо', 'Дидани намоиш')) . $btn('/pricing', $t('Тарифы', 'Тарифҳо'), 'alt')) ?>
<section class="sec"><div class="wrap"><div class="feature-grid">
<?php foreach ($cats as $slug => $c): ?>
  <article class="feature reveal"><?= $img($c['icon'], '', false, '110px', 'cat-ico') ?><h2><?= $h($c['name']) ?></h2><?= $list(array_slice($c['items'], 0, 4)) ?><a class="more" href="/features/<?= $slug ?>"><?= $t('Подробнее', 'Муфассалтар') ?><?= $icon('arrow') ?></a></article>
<?php endforeach; ?>
</div></div></section>
<?php require __DIR__ . '/_cta.php'; ?>
