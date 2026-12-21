<?php $cats = require __DIR__ . '/_data.php'; $panels = require __DIR__ . '/_panels.php'; $c = $cats[$slug]; ?>
<?= $hero($t('Возможности', 'Имкониятҳо'), $c['name'], $c['lead'], $img($c['art'], '', true, '(max-width:900px) 80vw, 480px', str_starts_with($c['art'], 'icon-') ? 'icon-art' : ''), $btn('/register', $t('Попробовать бесплатно', 'Ройгон санҷед')) . $btn('/demo', $t('Посмотреть демо', 'Дидани намоиш'), 'alt')) ?>
<section class="sec"><div class="wrap split top">
  <div><?= $head($t('Что входит', 'Чӣ дохил мешавад'), $c['short']) ?><?= $list($c['items']) ?></div>
  <div class="solo-panel"><?= $panels[$slug] ?></div>
</div></section>
<section class="sec tint"><div class="wrap"><nav class="chips" aria-label="<?= $t('Другие возможности', 'Имкониятҳои дигар') ?>">
<?php foreach ($cats as $s => $other): ?><a href="/features/<?= $s ?>"<?= $s === $slug ? ' aria-current="page"' : '' ?>><?= $h($other['name']) ?></a><?php endforeach; ?>
</nav></div></section>
<?php require __DIR__ . '/_cta.php'; ?>
