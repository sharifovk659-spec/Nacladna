<?php require __DIR__ . '/_h.php'; use App\Controllers\Admin\AdminAuthController as AA; ?>
<p class="sub">Скидка на оплату подписки. Одна компания — одно использование.</p>
<div class="card tw"><table data-testid="promos"><tr><th>Код</th><th class="n">Скидка</th><th class="n">Использовано</th><th class="n">Действует до</th><th>Статус</th><th></th></tr>
<?php foreach ($promos as $p): ?><tr><td><b><?= $h($p['code']) ?></b></td><td class="n"><?= (int)$p['percent'] ?>%</td><td class="n"><?= (int)$p['used'] ?> / <?= (int)$p['max_uses'] ?></td><td class="n"><?= $d($p['valid_until']) ?></td>
<td><?= !$p['is_active'] ? 'Отключён' : ($p['valid_until'] < date('Y-m-d') ? 'Истёк' : 'Активен') ?></td>
<td><?php if (AA::can('manage')): ?><form method="POST" action="/admin/promos/<?= (int)$p['id'] ?>/toggle" class="inline"><?= $csrf() ?><button class="btn2" type="submit"><?= $p['is_active'] ? 'Отключить' : 'Включить' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></table>
<?php if (!$promos): ?><p class="sub">Промокодов нет.</p><?php endif; ?></div>
<?php if (AA::can('manage')): ?>
<div class="card" style="max-width:420px"><h2>Новый промокод</h2><form method="POST" action="/admin/promos" data-testid="promo-form"><?= $csrf() ?>
<div class="field"><label for="p_code">Код</label><input id="p_code" name="code" maxlength="40" required></div>
<div class="field"><label for="p_pct">Скидка, %</label><input id="p_pct" type="number" name="percent" min="1" max="100" required></div>
<div class="field"><label for="p_max">Лимит использований</label><input id="p_max" type="number" name="max_uses" min="1" value="100" required></div>
<div class="field"><label for="p_until">Действует до</label><input id="p_until" type="date" name="valid_until" min="<?= date('Y-m-d') ?>" required></div>
<button type="submit">Сохранить</button></form></div>
<?php endif; ?>
