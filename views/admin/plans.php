<?php require __DIR__ . '/_h.php'; use App\Controllers\Admin\AdminAuthController as AA; $e = $edit ?? []; ?>
<p class="sub">Цены, сроки и лимиты берутся отсюда — без изменения кода. Пустой лимит = без ограничения. Уже оплаченные периоды не меняются.</p>
<div class="card tw"><table data-testid="plans"><tr><th>Тариф</th><th class="n">Мес.</th><th class="n">Цена</th><th class="n">Польз.</th><th class="n">Товары</th><th class="n">Склады</th><th>Статус</th><th></th></tr>
<?php foreach ($plans as $p): ?><tr><td><?= $h($p['name']) ?> <?= $p['badge'] ? '<span class="badge">' . $h($p['badge']) . '</span>' : '' ?></td><td class="n"><?= (int)$p['months'] ?></td><td class="n"><?= $money($p['price_som']) ?></td>
<td class="n"><?= $p['max_users'] ?? '∞' ?></td><td class="n"><?= $p['max_products'] ?? '∞' ?></td><td class="n"><?= $p['max_warehouses'] ?? '∞' ?></td><td><?= $p['is_active'] ? 'Активен' : 'Отключён' ?></td>
<td><?php if (AA::can('manage')): ?><a href="/admin/plans?edit=<?= (int)$p['id'] ?>">Изменить</a><?php endif; ?></td></tr><?php endforeach; ?></table></div>
<?php if (AA::can('manage')): ?>
<div class="card" style="max-width:560px"><h2><?= $e ? 'Изменить тариф' : 'Новый тариф' ?></h2>
<form method="POST" action="/admin/plans" data-testid="plan-form"><?= $csrf() ?><input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
  <?php foreach (['name' => ['Название', 'text'], 'months' => ['Срок, месяцев', 'number'], 'price_som' => ['Цена, сомони', 'text'], 'max_users' => ['Лимит пользователей', 'number'], 'max_products' => ['Лимит товаров', 'number'], 'max_warehouses' => ['Лимит складов', 'number'], 'badge' => ['Метка (например «Выгодно»)', 'text']] as $k => [$label, $type]): ?>
  <div class="field"><label for="f_<?= $k ?>"><?= $label ?></label><input id="f_<?= $k ?>" type="<?= $type ?>" name="<?= $k ?>" value="<?= $h($e[$k] ?? '') ?>" <?= in_array($k, ['name', 'months', 'price_som'], true) ? 'required' : '' ?>></div>
  <?php endforeach; ?>
  <div class="field"><label for="f_features">Возможности (по строке)</label><textarea id="f_features" name="features" rows="4"><?= $h($e['features'] ?? '') ?></textarea></div>
  <label><input type="checkbox" name="is_active" value="1" <?= !$e || $e['is_active'] ? 'checked' : '' ?>> Активен</label><br><br>
  <button type="submit">Сохранить</button> <?php if ($e): ?><a class="btn btn2" href="/admin/plans">Отмена</a><?php endif; ?>
</form></div>
<?php endif; ?>
