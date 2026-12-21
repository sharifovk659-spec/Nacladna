<?php require __DIR__ . '/_h.php'; $max = max(1, ...array_values($reg)); $rmax = max(1.0, ...array_map('floatval', array_values($revenue['months']))); ?>
<p class="sub">Реальные данные из базы. Доход SAVFIN — только подтверждённые оплаты подписок.</p>
<div class="kpis">
  <div class="kpi"><a href="/admin/companies"><span>Компании</span><b data-testid="kpi-all"><?= $count['all'] ?></b></a></div>
  <div class="kpi"><a href="/admin/companies?state=active"><span>Активные</span><b data-testid="kpi-active"><?= $count['active'] ?></b></a></div>
  <div class="kpi"><a href="/admin/companies?state=trial"><span>Пробные</span><b data-testid="kpi-trial"><?= $count['trial'] ?></b></a></div>
  <div class="kpi"><a href="/admin/companies?state=expired"><span>Истекли</span><b data-testid="kpi-expired"><?= $count['expired'] ?></b></a></div>
  <div class="kpi"><a href="/admin/companies?state=suspended"><span>Приостановлены</span><b data-testid="kpi-suspended"><?= $count['suspended'] ?></b></a></div>
  <div class="kpi"><a href="/admin/users"><span>Пользователи</span><b><?= $users ?></b></a></div>
  <div class="kpi"><span>Доход SAVFIN за месяц</span><b data-testid="kpi-month"><?= $money($revenue['month']) ?></b></div>
  <div class="kpi"><span>Доход SAVFIN всего</span><b data-testid="kpi-total"><?= $money($revenue['total']) ?></b></div>
</div>
<div class="cols">
  <div class="card"><h2>Доход по месяцам</h2><div class="bars" role="img" aria-label="Доход по месяцам">
    <?php foreach ($revenue['months'] as $m => $v): ?><div title="<?= $h($m . ': ' . $money($v)) ?>"><i style="height:<?= round((float)$v / $rmax * 85) ?>%"></i><?= substr($m, 5) ?></div><?php endforeach; ?></div></div>
  <div class="card"><h2>Новые компании</h2><div class="bars" role="img" aria-label="Новые компании по месяцам">
    <?php foreach ($reg as $m => $v): ?><div title="<?= $h($m . ': ' . $v) ?>"><?= $v ?><i style="height:<?= round($v / $max * 80) ?>%"></i><?= substr($m, 5) ?></div><?php endforeach; ?></div></div>
  <div class="card"><h2>Заявки на оплату</h2><?php if (!$pending): ?><p class="sub">Нет новых заявок.</p><?php else: ?><div class="tw"><table>
    <?php foreach ($pending as $p): ?><tr><td><a href="/admin/companies/<?= (int)$p['company_id'] ?>"><?= $h($p['company_name']) ?></a></td><td><?= $h($p['plan_name']) ?></td><td class="n"><?= $money($p['amount']) ?></td></tr><?php endforeach; ?></table></div>
    <p><a href="/admin/payments?status=pending">Все заявки →</a></p><?php endif; ?></div>
  <div class="card"><h2>Заканчиваются / истекли</h2><?php if (!$expiring): ?><p class="sub">Нет.</p><?php else: ?><div class="tw"><table>
    <?php foreach ($expiring as $c): ?><tr><td><a href="/admin/companies/<?= (int)$c['id'] ?>"><?= $h($c['name']) ?></a></td><td><?= $badge($c['state']) ?></td><td class="n"><?= $d($c['ends_at']) ?></td></tr><?php endforeach; ?></table></div>
    <p><a href="/admin/notifications">Все уведомления →</a></p><?php endif; ?></div>
</div>
