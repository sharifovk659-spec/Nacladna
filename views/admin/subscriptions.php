<?php require __DIR__ . '/_h.php'; ?>
<div class="kpis">
<?php foreach (['active' => 'Активные', 'trial' => 'Пробные', 'expired' => 'Истекли'] as $k => $label): ?>
<div class="kpi" <?= $state === $k ? 'style="border-color:#16845B"' : '' ?>><a href="/admin/subscriptions?state=<?= $k ?>" data-testid="tab-<?= $k ?>"><span><?= $label ?></span><b data-testid="subs-<?= $k ?>"><?= $counts[$k] ?></b></a></div>
<?php endforeach; ?></div>
<?php if ($state === 'expired'): ?><p class="sub">Доступ только к чтению и продлению. Данные сохраняются.</p><?php endif; ?>
<div class="card tw"><table data-testid="subs"><tr><th>Компания</th><th>Тариф</th><th class="n">Цена</th><th class="n">До</th><th class="n">Осталось дн.</th></tr>
<?php foreach ($rows as $c): $p = $c['state'] === 'trial' ? null : ($prices[(int)$c['period_months']] ?? null); ?><tr>
<td><a href="/admin/companies/<?= (int)$c['id'] ?>"><?= $h($c['name']) ?></a></td><td><?= $h($c['state'] === 'trial' ? 'Пробный' : ($p['name'] ?? '—')) ?></td><td class="n"><?= $p ? $money($p['price_som']) : '—' ?></td><td class="n"><?= $d($c['ends_at']) ?></td><td class="n"><?= $c['days_left'] === null ? '—' : max(0, $c['days_left']) ?></td></tr><?php endforeach; ?></table>
<?php if (!$rows): ?><p class="sub">Нет компаний в этом состоянии.</p><?php endif; ?></div>
