<?php require __DIR__ . '/_h.php'; use App\Controllers\Admin\AdminAuthController as AA; $id = (int)$c['id'];
$lim = fn($used, $col) => $used . ($plan && $plan[$col] !== null ? ' / ' . $plan[$col] : '');
$opts = function () use ($plans, $h, $money) { $o = ''; foreach ($plans as $p) { $o .= '<option value="' . (int)$p['months'] . '">' . $h($p['name']) . ' — ' . $money($p['price_som']) . '</option>'; } return $o; }; ?>
<p class="sub">ID <?= $id ?> · зарегистрирована <?= $d($c['created_at']) ?> · <?= $badge($c['state']) ?> <?= $c['company_status'] === 'suspended' ? $badge('suspended') : '' ?></p>
<div class="cols">
  <div class="card"><h2>Метаданные</h2>
    <div class="kv"><span>Тариф</span><b data-testid="co-plan"><?= $h($plan['name'] ?? ($c['plan'] === 'trial' ? 'Пробный период' : '—')) ?></b></div>
    <div class="kv"><span>Подписка до</span><b data-testid="co-ends"><?= $d($c['ends_at']) ?></b></div>
    <div class="kv"><span>Пользователи</span><b><?= $lim((int)$c['users_count'], 'max_users') ?></b></div>
    <div class="kv"><span>Товары</span><b><?= $lim((int)$usage['p'], 'max_products') ?></b></div>
    <div class="kv"><span>Склады</span><b><?= $lim((int)$usage['w'], 'max_warehouses') ?></b></div>
    <div class="kv"><span>Накладных / оборот клиента</span><b><?= (int)$c['invoice_count'] ?> · <?= $money($c['turnover']) ?></b></div>
    <p class="sub">Оборот клиента — не доход SAVFIN.</p></div>
  <div class="card"><h2>Действия</h2>
    <?php if (AA::can('billing') && $plans): ?>
    <form method="POST" action="/admin/companies/<?= $id ?>/payments" class="inline" data-testid="pay-form"><?= $csrf() ?><input type="hidden" name="idempotency_key" value="<?= bin2hex(random_bytes(16)) ?>">
      <select name="period_months" aria-label="Тариф оплаты"><?= $opts() ?></select>
      <select name="method" aria-label="Способ"><option value="bank">Банк</option><option value="cash">Наличные</option><option value="card">Карта</option><option value="other">Другое</option></select>
      <input name="reference" placeholder="№ платежа" aria-label="Номер платежа" maxlength="100"><button type="submit">Записать оплату</button></form>
    <form method="POST" action="/admin/companies/<?= $id ?>/extend" class="inline" data-testid="extend-form"><?= $csrf() ?><select name="period_months" aria-label="Срок без оплаты"><?= $opts() ?></select><input name="note" placeholder="Основание" aria-label="Основание" required><button class="btn2" type="submit">Продлить без оплаты</button></form>
    <form method="POST" action="/admin/companies/<?= $id ?>/activate" class="inline"><?= $csrf() ?><select name="period_months" aria-label="Срок активации"><?= $opts() ?></select><input name="note" placeholder="Основание" aria-label="Основание активации" required><button class="btn2" type="submit">Активировать с сегодня</button></form>
    <?php endif; ?>
    <?php if (AA::can('manage')): ?>
      <?php if ($c['company_status'] === 'suspended'): ?>
      <form method="POST" action="/admin/companies/<?= $id ?>/restore" class="inline" data-testid="restore-form"><?= $csrf() ?><button type="submit">Восстановить доступ</button></form>
      <?php else: ?>
      <form method="POST" action="/admin/companies/<?= $id ?>/suspend" class="inline" data-testid="suspend-form"><?= $csrf() ?><input name="reason" placeholder="Причина" aria-label="Причина приостановки" required><button class="danger" type="submit">Приостановить</button></form>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (!AA::can('billing')): ?><p class="sub">Только просмотр (роль <?= $h($_SESSION['admin_role']) ?>).</p><?php endif; ?>
  </div>
</div>
<div class="card tw"><h2>Пользователи компании</h2><table data-testid="members"><tr><th>Имя</th><th>Роль</th><th>Статус</th><th></th></tr>
<?php foreach ($members as $m): ?><tr><td><?= $h(trim($m['first_name'] . ' ' . $m['last_name'])) ?> <small><?= $m['telegram_username'] ? '@' . $h($m['telegram_username']) : '' ?></small></td><td><?= $h($m['role']) ?></td><td><?= $m['status'] === 'active' ? 'Активен' : 'Отключён' ?></td><td>
  <?php if (AA::can('manage') && $m['role'] !== 'owner'): ?><form method="POST" action="/admin/companies/<?= $id ?>/members/<?= (int)$m['id'] ?>" class="inline"><?= $csrf() ?><input type="hidden" name="status" value="<?= $m['status'] === 'active' ? 'inactive' : 'active' ?>"><button class="btn2" type="submit"><?= $m['status'] === 'active' ? 'Отключить' : 'Включить' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div>
<div class="card tw"><h2>Платежи платформе</h2><table data-testid="co-payments"><tr><th>№</th><th>Дата</th><th>Тариф</th><th class="n">Сумма</th><th>Статус</th><th>Период</th></tr>
<?php foreach ($payments as $p): ?><tr><td><?= (int)$p['id'] ?></td><td><?= $dt($p['created_at']) ?></td><td><?= $h($p['plan_name']) ?></td><td class="n"><?= $money($p['amount']) ?></td><td><?= $badge($p['status']) ?></td><td><?= $p['period_end'] ? $d($p['period_start']) . ' – ' . $d($p['period_end']) : '—' ?></td></tr><?php endforeach; ?></table><?php if (!$payments): ?><p class="sub">Оплат нет.</p><?php endif; ?></div>
<div class="card tw"><h2>История подписки</h2><table><tr><th>Дата</th><th>Событие</th><th>До</th><th>Примечание</th></tr>
<?php foreach ($history as $x): ?><tr><td><?= $dt($x['created_at']) ?></td><td><?= $h(\App\Models\Subscription::actionLabel($x['action'])) ?></td><td><?= $d($x['ends_at']) ?></td><td><?= $h($x['notes']) ?></td></tr><?php endforeach; ?></table></div>
