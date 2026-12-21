<?php require __DIR__ . '/_h.php'; ?>
<form class="filters" method="GET"><input type="search" name="q" value="<?= $h($q) ?>" placeholder="Имя, username, компания" aria-label="Поиск"><button type="submit">Найти</button></form>
<div class="card tw"><table data-testid="users"><tr><th>Пользователь</th><th>Компании и роли</th><th class="n">Регистрация</th></tr>
<?php foreach ($rows as $u): ?><tr><td><?= $h(trim($u['first_name'] . ' ' . $u['last_name'])) ?><br><small><?= $u['telegram_username'] ? '@' . $h($u['telegram_username']) : 'tg ' . $h($u['telegram_id']) ?></small></td>
<td><?php if ($u['company_id']): ?><a href="/admin/companies/<?= (int)$u['company_id'] ?>"><?= $h($u['memberships']) ?></a><?php else: ?>без компании<?php endif; ?></td><td class="n"><?= $d($u['created_at']) ?></td></tr><?php endforeach; ?></table><?php if (!$rows): ?><p class="sub">Ничего не найдено.</p><?php endif; ?></div>
<p class="sub">Отключение доступа — на карточке компании.</p>
