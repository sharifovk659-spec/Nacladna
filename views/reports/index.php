<?php
$f = ['date_from' => $filters['date_from'] ?: $sales['from'], 'date_to' => $filters['date_to'] ?: $sales['to'],
      'client_id' => (int)($filters['client_id'] ?? 0), 'status' => $filters['status'] ?? ''];
?>
<div class="rep-head">
  <h2 style="margin:0 0 10px;">Отчёты</h2>
  <form method="GET" action="/reports" class="rep-filters" id="repFilters">
    <input type="date" name="date_from" aria-label="С даты" class="form-control" value="<?= htmlspecialchars($f['date_from']) ?>">
    <input type="date" name="date_to" aria-label="По дату" class="form-control" value="<?= htmlspecialchars($f['date_to']) ?>">
    <select name="client_id" aria-label="Клиент" class="form-control">
      <option value="">Все клиенты</option>
      <?php foreach ($clients as $c): ?>
        <option value="<?= $c['id'] ?>" <?= $f['client_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status" aria-label="Статус" class="form-control">
      <option value="">Любой статус</option>
      <?php foreach (['unpaid'=>'Не оплачено','partial'=>'Частично','paid'=>'Оплачено','returned'=>'Возвращено'] as $v=>$l): ?>
        <option value="<?= $v ?>" <?= $f['status'] === $v ? 'selected' : '' ?>><?= $l ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Применить</button>
  </form>
</div>

<!-- Cash split -->
<div class="rep-grid">
  <div class="rep-tile"><div class="rep-tile-label">Продажи</div><div class="rep-tile-val"><?= number_format((float)$sales['totals']['total_sales'],2) ?> с.</div></div>
  <div class="rep-tile"><div class="rep-tile-label">Приход (cash_in)</div><div class="rep-tile-val text-green"><?= number_format((float)$sales['totals']['cash_in'],2) ?> с.</div></div>
  <div class="rep-tile"><div class="rep-tile-label">Расход (cash_out)</div><div class="rep-tile-val text-red"><?= number_format((float)$sales['totals']['cash_out'],2) ?> с.</div></div>
  <div class="rep-tile"><div class="rep-tile-label">Чистый кэш (net_cash)</div><div class="rep-tile-val"><?= number_format((float)$sales['totals']['net_cash'],2) ?> с.</div></div>
  <div class="rep-tile"><div class="rep-tile-label">Кредит по возвратам</div><div class="rep-tile-val"><?= number_format((float)$sales['totals']['return_credit'],2) ?> с.</div></div>
  <div class="rep-tile"><div class="rep-tile-label">Использовано авансов</div><div class="rep-tile-val"><?= number_format((float)$sales['totals']['advance_use'],2) ?> с.</div></div>
  <div class="rep-tile"><div class="rep-tile-label">Остаток долга</div><div class="rep-tile-val text-red"><?= number_format((float)$sales['totals']['total_debt'],2) ?> с.</div></div>
  <div class="rep-tile"><div class="rep-tile-label">Активные авансы</div><div class="rep-tile-val"><?= number_format((float)$advances['total_remaining_active'],2) ?> с.</div></div>
</div>

<?php if ($profit !== null): ?>
<!-- Profit (G02 — WAC-based gross profit, Phase 08.4) -->
<div class="section-heading mt-16"><h3>Отчёт по прибыли</h3></div>
<div class="profit-card">
  <div class="profit-row"><span>Чистые продажи</span><strong><?= number_format((float)$profit['net_sales'],2) ?> с.</strong></div>
  <div class="profit-row"><span>Себестоимость (WAC)</span><strong class="text-red">−<?= number_format((float)$profit['net_cogs'],2) ?> с.</strong></div>
  <div class="profit-row profit-highlight"><span>Валовая прибыль</span><strong><?= number_format((float)$profit['gross_profit'],2) ?> с.</strong></div>
  <div class="profit-row"><span>Валовая маржа</span><strong><?= number_format((float)$profit['gross_margin_pct'],1) ?> %</strong></div>
</div>
<?php if ($profit['has_unknown_cost']): ?>
<div class="alert alert-warning mt-8">
  Из отчёта исключены документы на <?= number_format((float)$profit['excluded_sales'],2) ?> с.
  (<?= (int)$profit['excluded_count'] ?> шт.) — себестоимость неизвестна. Прибыль не показывается без подтверждённой себестоимости.
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Sales -->
<div class="section-heading mt-16"><h3>Продажи (<?= $sales['totals']['invoice_count'] ?>)</h3></div>
<?php if (empty($sales['invoices'])): ?><div class="alert alert-success">Нет накладных за период.</div><?php else: ?>
<div class="rep-table-wrap">
<table class="rep-table">
  <thead><tr><th>№</th><th>Дата</th><th>Клиент</th><th class="num">Сумма</th><th class="num">Оплачено</th><th class="num">Долг</th><th>Статус</th></tr></thead>
  <tbody>
  <?php foreach ($sales['invoices'] as $i): ?>
    <tr>
      <td><a href="/invoices/<?= $i['id'] ?>"><?= htmlspecialchars($i['invoice_number']) ?></a></td>
      <td><?= date('d.m.Y', strtotime($i['invoice_date'])) ?></td>
      <td><?= htmlspecialchars($i['client_name'] ?? '—') ?></td>
      <td class="num"><?= number_format((float)$i['total'],2) ?></td>
      <td class="num"><?= number_format((float)$i['paid_amount'],2) ?></td>
      <td class="num"><?= number_format((float)$i['debt_amount'],2) ?></td>
      <td><?= htmlspecialchars(['draft'=>'Черновик','unpaid'=>'Не оплачено','partial'=>'Частично','paid'=>'Оплачено','returned'=>'Возвращено','cancelled'=>'Отменено'][$i['status']] ?? $i['status']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<!-- Returns -->
<div class="section-heading mt-16"><h3>Возвраты (<?= count($returns['returns']) ?>) — <?= number_format((float)$returns['total_credit'],2) ?> с.</h3></div>
<?php if (!empty($returns['returns'])): ?>
<div class="rep-table-wrap">
<table class="rep-table">
  <thead><tr><th>№</th><th>Дата</th><th>Накладная</th><th>Клиент</th><th class="num">Кредит</th></tr></thead>
  <tbody>
  <?php foreach ($returns['returns'] as $r): ?>
    <tr>
      <td><?= htmlspecialchars($r['return_number']) ?></td>
      <td><?= date('d.m.Y', strtotime($r['return_date'])) ?></td>
      <td><a href="/invoices/<?= $r['source_invoice_id'] ?>"><?= htmlspecialchars($r['invoice_number']) ?></a></td>
      <td><?= htmlspecialchars($r['client_name'] ?? '—') ?></td>
      <td class="num"><?= number_format((float)$r['total_credit'],2) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<!-- Debts -->
<div class="section-heading mt-16"><h3>Должники (<?= count($debts['debtors']) ?>) — <?= number_format((float)$debts['total_debt'],2) ?> с.</h3></div>
<?php if (!empty($debts['debtors'])): ?>
<div class="rep-table-wrap">
<table class="rep-table">
  <thead><tr><th>Клиент</th><th class="num">Долг</th><th>Сверка</th></tr></thead>
  <tbody>
  <?php foreach ($debts['debtors'] as $d): ?>
    <tr>
      <td><?= htmlspecialchars($d['name']) ?></td>
      <td class="num text-red"><?= number_format((float)$d['total_debt'],2) ?></td>
      <td>
        <a href="/reports/reconciliation/<?= $d['client_id'] ?>/pdf?date_from=<?= htmlspecialchars($f['date_from']) ?>&date_to=<?= htmlspecialchars($f['date_to']) ?>" target="_blank" class="btn btn-secondary btn-sm">PDF акт</a>
        <button type="button" class="btn btn-secondary btn-sm" onclick="loadRecon(<?= $d['client_id'] ?>)">Показать</button>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<div id="reconBox" style="display:none;" class="mt-16"></div>

<!-- Advances -->
<div class="section-heading mt-16"><h3>Авансы (<?= count($advances['advances']) ?>)</h3></div>
<?php if (!empty($advances['advances'])): ?>
<div class="rep-table-wrap">
<table class="rep-table">
  <thead><tr><th>Клиент</th><th class="num">Внесено</th><th class="num">Остаток</th><th>Статус</th><th>Создан</th></tr></thead>
  <tbody>
  <?php foreach ($advances['advances'] as $a): ?>
    <tr>
      <td><?= htmlspecialchars($a['client_name'] ?? '—') ?></td>
      <td class="num"><?= number_format((float)$a['amount_initial'],2) ?></td>
      <td class="num"><?= number_format((float)$a['remaining'],2) ?></td>
      <td><?= htmlspecialchars($a['status']) ?></td>
      <td><?= date('d.m.Y', strtotime($a['created_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<style>
.rep-filters{ display:flex; flex-wrap:wrap; gap:8px; margin-bottom:12px; }
.rep-filters .form-control{ flex:1 1 140px; min-width:110px; }
.rep-grid{ display:grid; grid-template-columns:repeat(2,1fr); gap:10px; margin-bottom:8px; }
.rep-tile{ background:#fff; border-radius:12px; padding:12px; box-shadow:0 1px 4px rgba(0,0,0,.05); }
.rep-tile-label{ font-size:12px; color:#6b7280; }
.rep-tile-val{ font-size:17px; font-weight:700; margin-top:2px; }
.rep-table-wrap{ overflow-x:auto; background:#fff; border-radius:12px; box-shadow:0 1px 4px rgba(0,0,0,.05); }
.rep-table{ width:100%; border-collapse:collapse; font-size:13px; white-space:nowrap; }
.rep-table th,.rep-table td{ padding:8px 10px; border-bottom:1px solid #f3f4f6; text-align:left; }
.rep-table .num{ text-align:right; }
.recon-table{ width:100%; border-collapse:collapse; font-size:13px; }
.recon-table th,.recon-table td{ padding:6px 8px; border-bottom:1px solid #f3f4f6; }
.profit-card{ background:#fff; border-radius:12px; padding:14px; box-shadow:0 1px 4px rgba(0,0,0,.05); }
.profit-row{ display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid #f3f4f6; font-size:14px; }
.profit-row:last-child{ border-bottom:0; }
.profit-row.profit-highlight{ background:#e4f3ec; border-radius:10px; padding:10px 12px; margin:4px 0; border-bottom:0; font-size:16px; color:#16845B; }
</style>
<script>
async function loadRecon(clientId) {
  const box = document.getElementById('reconBox');
  box.style.display = 'block';
  box.innerHTML = 'Загрузка...';
  const params = new URLSearchParams(window.location.search);
  const qs = new URLSearchParams({ date_from: params.get('date_from') || '', date_to: params.get('date_to') || '' });
  const r = await fetch('/api/reports/reconciliation/' + clientId + '?' + qs.toString(), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
  const data = await r.json().catch(() => ({}));
  if (!r.ok) { box.innerHTML = '<div class="alert alert-error">' + String(data.error || 'Ошибка').replace(/</g, '&lt;') + '</div>'; return; }
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (ch) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
  let html = '<div class="section-heading"><h3>Акт сверки: ' + esc(data.client.name) + '</h3></div>';
  html += '<div class="rep-table-wrap"><table class="recon-table" id="reconTable" data-client="' + clientId + '">';
  html += '<thead><tr><th>Дата</th><th>Операция</th><th>Документ</th><th>Дебет</th><th>Кредит</th><th>Баланс</th></tr></thead><tbody>';
  html += '<tr><td colspan="5"><strong>Остаток на начало</strong></td><td><strong>' + Number(data.opening_balance).toFixed(2) + '</strong></td></tr>';
  for (const e of data.entries) {
    html += '<tr><td>' + esc(e.date) + '</td><td>' + esc(e.type) + '</td><td>' + esc(e.doc) + '</td><td>' + Number(e.debit).toFixed(2) + '</td><td>' + Number(e.credit).toFixed(2) + '</td><td>' + Number(e.balance).toFixed(2) + '</td></tr>';
  }
  html += '<tr><td colspan="5"><strong>Остаток на конец</strong></td><td><strong>' + Number(data.closing_balance).toFixed(2) + '</strong></td></tr>';
  html += '</tbody></table></div>';
  box.innerHTML = html;
}
</script>
