<?php require __DIR__ . '/_h.php'; ?>
<div class="kpis">
<div class="kpi"><span>Открытые временные доступы</span><b data-testid="open-grants"><?= $openGrants ?></b></div>
<div class="kpi"><span>Неудачные входы админов за 24 ч</span><b data-testid="failed-logins"><?= $failed ?></b></div>
<div class="kpi"><span>MFA обязательна</span><b><?= $mfaRequired ? 'Да' : 'Нет' ?></b></div>
</div>
<div class="cols">
<div class="card tw"><h2>MFA администраторов</h2><table data-testid="mfa"><?php foreach ($mfaUsers as $u): ?><tr><td><?= $h($u['username']) ?></td><td><?= $dt($u['enabled_at']) ?></td><td><?php if ($u['username'] !== ($_SESSION['admin_username'] ?? '')): ?><form method="POST" action="/admin/security/mfa-reset" class="inline"><?= $csrf() ?><input type="hidden" name="username" value="<?= $h($u['username']) ?>"><button class="btn2" type="submit">Сбросить</button></form><?php endif; ?></td></tr><?php endforeach; ?></table><?php if (!$mfaUsers): ?><p class="sub">Никто не настроил MFA.</p><?php endif; ?></div>
<div class="card tw"><h2>Запросы доступа поддержки</h2><table><?php foreach (array_slice($requests, 0, 15) as $r): ?><tr><td><a href="/admin/support/<?= (int)$r['ticket_id'] ?>"><?= $h($r['company_name']) ?></a></td><td><?= $h($r['admin_username']) ?></td><td><?= $r['live'] ? 'Открыт' : $h(['pending' => 'Ждёт', 'approved' => 'Истёк', 'denied' => 'Отклонён', 'revoked' => 'Отозван'][$r['status']]) ?></td><td><?= $dt($r['created_at']) ?></td></tr><?php endforeach; ?></table><?php if (!$requests): ?><p class="sub">Запросов нет.</p><?php endif; ?></div>
<div class="card"><h2>Контроль</h2><p><a href="/admin/logs">Журнал доступа и ошибки</a></p><p><a href="/admin/backups">Резервные копии и восстановление</a></p><p><a href="/admin/settings">Настройки и режим обслуживания</a></p></div>
</div>
