<?php require __DIR__ . '/_h.php'; ?>
<p class="sub">Пароль администратор не задаёт: владелец получает одноразовую ссылку (7 дней) и входит через Telegram. Компания и пробный период создаются после его входа.</p>
<?php if ($link): ?><div class="card" data-testid="invite-link"><h2>Ссылка приглашения</h2><input readonly value="<?= $h($link) ?>" style="width:100%" onfocus="this.select()" aria-label="Ссылка приглашения"></div><?php endif; ?>
<div class="card" style="max-width:460px"><form method="POST" action="/admin/invites" data-testid="invite-form"><?= $csrf() ?>
<div class="field"><label for="ic">Компания</label><input id="ic" name="company" maxlength="200" required></div>
<div class="field"><label for="io">Контакт владельца</label><input id="io" name="contact" maxlength="150"></div>
<button type="submit">Создать приглашение</button></form></div>
<div class="card tw"><h2>Последние приглашения</h2><table><tr><th>Компания</th><th>Контакт</th><th>Создано</th><th>Статус</th></tr>
<?php foreach ($invites as $i): ?><tr><td><?= $h($i['company_name']) ?></td><td><?= $h($i['contact']) ?></td><td><?= $dt($i['created_at']) ?></td><td><?= $i['used_at'] ? '<a href="/admin/companies/' . (int)$i['company_id'] . '">Использовано</a>' : ($i['pending'] ? 'Ожидает' : 'Истекло') ?></td></tr><?php endforeach; ?></table></div>
