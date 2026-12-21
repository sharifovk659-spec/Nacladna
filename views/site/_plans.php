<?php
/** Tariffs come from the billing tables; the saving is computed from the one-month price. */
$lim = static fn($v) => $v === null ? $t('без ограничения', 'бе маҳдудият') : (int)$v;
$month = null;
foreach ($plans as $p) { if ((int)$p['months'] === 1) { $month = (float)$p['price_som']; } }
?>
<div class="plans" data-testid="plans">
<?php foreach ($plans as $p): $save = $month !== null ? $month * (int)$p['months'] - (float)$p['price_som'] : 0; ?>
  <article class="plan reveal<?= $p['badge'] ? ' best' : '' ?>">
    <?php if ($p['badge']): ?><span class="badge"><?= $h($p['badge']) ?></span><?php endif; ?>
    <h3><?= $h($p['name']) ?></h3>
    <p class="price" data-testid="price-<?= (int)$p['months'] ?>"><?= $h(\App\Models\Subscription::formatPriceSom((float)$p['price_som'])) ?></p>
    <p class="save"><?= $save > 0 ? $h($t('Экономия ', 'Сарфа ') . \App\Models\Subscription::formatPriceSom($save)) : '&nbsp;' ?></p>
    <p class="limits"><?= $h($p['max_users'] === null && $p['max_warehouses'] === null ? $t('Сотрудники и склады без ограничения', 'Корманд ва анбор бе маҳдудият') : $t('Сотрудники: ', 'Кормандон: ') . $lim($p['max_users']) . ' · ' . $t('склады: ', 'анборҳо: ') . $lim($p['max_warehouses'])) ?></p>
    <a class="btn <?= $p['badge'] ? '' : 'alt' ?>" href="/register"><?= $t('Начать', 'Оғоз') ?></a>
  </article>
<?php endforeach; ?>
</div>
<p class="enterprise"><b>Enterprise</b> — <?= $t('особые условия по договору.', 'шартҳои махсус бо шартнома.') ?> <a href="/contacts"><?= $t('Обсудить условия', 'Муҳокимаи шартҳо') ?></a></p>
