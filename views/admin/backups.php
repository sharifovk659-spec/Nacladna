<?php require __DIR__ . '/_h.php'; ?>
<p class="sub">Копии создаёт <code>php bin/backup.php</code> (cron), проверку восстановления — <code>php bin/restore_drill.php</code> в изолированную базу. Из браузера копии не скачиваются и не восстанавливаются: см. docs/DR-RUNBOOK.md.</p>
<div class="card" data-testid="drill"><h2>Проверка восстановления</h2>
<?php if (!$drill): ?><p class="sub">Ещё не выполнялась.</p><?php else: ?>
<div class="kv"><span>Результат</span><b><?= $drill['ok'] ? '<span class="badge b-active">Успешно</span>' : '<span class="badge b-expired">Ошибка</span>' ?></b></div>
<div class="kv"><span>Когда</span><b><?= $dt($drill['finished_at']) ?></b></div>
<div class="kv"><span>Копия</span><b><?= $h($drill['file']) ?></b></div>
<div class="kv"><span>Длительность</span><b><?= $h($drill['seconds']) ?> с (цель ≤ 3600)</b></div>
<div class="kv"><span>Сверено таблиц</span><b><?= (int)$drill['tables'] ?></b></div>
<div class="kv"><span>Production</span><b>Не изменяется</b></div>
<?php endif; ?></div>
<div class="card tw"><h2>Копии</h2><table data-testid="backups"><tr><th>Дата</th><th>Файл</th><th class="n">Размер</th><th class="n">Таблиц</th><th>Контрольная сумма</th></tr>
<?php foreach ($copies as $c): ?><tr><td><?= $dt($c['created_at']) ?></td><td style="overflow-wrap:anywhere"><?= $h($c['name']) ?></td><td class="n"><?= number_format($c['size'] / 1024, 0, '.', ' ') ?> КБ</td><td class="n"><?= $c['tables'] ?></td><td><?= $c['verified'] ? '<span class="badge b-active">совпадает</span>' : '<span class="badge b-expired">НЕ совпадает</span>' ?></td></tr><?php endforeach; ?></table>
<?php if (!$copies): ?><p class="sub">Копий нет.</p><?php endif; ?></div>
