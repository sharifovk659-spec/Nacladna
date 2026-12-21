<?php require __DIR__ . '/_h.php';
$per = 50; $total = count($rows); $pages = max(1, (int)ceil($total / $per)); $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$rows = array_slice($rows, ($page - 1) * $per, $per); $link = fn($n) => '/admin/companies?' . $h(http_build_query(['q' => $f['q'], 'state' => $f['state'], 'page' => $n])); ?>
<form class="filters" method="GET" action="/admin/companies">
  <input type="search" name="q" value="<?= $h($f['q']) ?>" placeholder="Компания, владелец, телефон" aria-label="Поиск">
  <select name="state" aria-label="Состояние"><option value="">Все состояния</option><?php foreach (['trial', 'active', 'expired', 'suspended'] as $s): ?><option value="<?= $s ?>" <?= $f['state'] === $s ? 'selected' : '' ?>><?= $states[$s] ?></option><?php endforeach; ?></select>
  <button type="submit">Найти</button>
  <?php if (\App\Controllers\Admin\AdminAuthController::can('manage')): ?><a class="btn" href="/admin/register">Регистрация</a><?php endif; ?>
</form>
<div class="card tw"><table data-testid="companies"><tr><th>Компания</th><th>Владелец</th><th>Подписка</th><th class="n">До</th><th class="n">Польз.</th><th class="n">Накладных</th></tr>
<?php foreach ($rows as $c): ?><tr>
  <td><a href="/admin/companies/<?= (int)$c['id'] ?>"><?= $h($c['name']) ?></a><br><small><?= $h($c['phone']) ?></small></td>
  <td><?= $h(trim($c['first_name'] . ' ' . $c['last_name']) ?: $c['owner_name']) ?><br><small><?= $c['telegram_username'] ? '@' . $h($c['telegram_username']) : '' ?></small></td>
  <td><?= $badge($c['state']) ?> <?= $c['company_status'] === 'suspended' ? $badge('suspended') : '' ?></td>
  <td class="n"><?= $d($c['ends_at']) ?></td><td class="n"><?= (int)$c['users_count'] ?></td><td class="n"><?= (int)$c['invoice_count'] ?></td>
</tr><?php endforeach; ?></table><?php if (!$rows): ?><p class="sub">Ничего не найдено.</p><?php endif; ?></div>
<p data-testid="pager">Найдено: <?= $total ?> · стр. <?= $page ?> из <?= $pages ?> <?php if ($page > 1): ?><a class="btn btn2" href="<?= $link($page - 1) ?>">Назад</a><?php endif; ?> <?php if ($page < $pages): ?><a class="btn btn2" href="<?= $link($page + 1) ?>">Далее</a><?php endif; ?></p>
