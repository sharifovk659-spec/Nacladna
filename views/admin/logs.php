<?php require __DIR__ . '/_h.php'; ?>
<form class="filters" method="GET"><input type="search" name="q" value="<?= $h($q) ?>" placeholder="Действие, админ, компания, текст ошибки" aria-label="Поиск"><button type="submit">Найти</button></form>
<div class="card" data-testid="errors"><h2>Ошибки и предупреждения</h2><p class="sub">Без токенов, паролей и платёжных данных.</p>
<?php if (!$errors): ?><p class="sub">Нет записей.</p><?php endif; ?>
<div style="max-height:260px;overflow:auto;font:12px/1.5 Consolas,monospace"><?php foreach ($errors as $e): ?><div style="border-bottom:1px solid #eef1f0;overflow-wrap:anywhere"><?= $h($e) ?></div><?php endforeach; ?></div></div>
<div class="card tw"><h2>Действия администраторов</h2><table data-testid="audit"><tr><th>Время</th><th>Администратор</th><th>Действие</th><th>Компания</th><th>Детали</th></tr>
<?php foreach ($audit as $l): ?><tr><td><?= $dt($l['created_at']) ?></td><td><?= $h($l['admin_username']) ?> <small><?= $h($l['admin_role']) ?></small></td><td><?= $h($l['action']) ?></td><td><?= $h($l['company_name']) ?></td><td><small><?= $h($l['details']) ?></small></td></tr><?php endforeach; ?></table></div>
<div class="card tw"><h2>Последняя активность клиентов</h2><table><?php foreach ($activity as $a): ?><tr><td><?= $dt($a['created_at']) ?></td><td><?= $h($a['company_name']) ?></td><td><?= $h($a['first_name']) ?></td><td><?= $h($a['action']) ?></td></tr><?php endforeach; ?></table></div>
