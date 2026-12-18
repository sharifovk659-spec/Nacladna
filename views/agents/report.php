<div class="module-toolbar">
  <a href="/agents/<?= (int)$agent['id'] ?>" class="btn btn-secondary btn-sm">← Агент</a>
</div>

<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Период</h3>
  <form method="GET" action="/agents/<?= (int)$agent['id'] ?>/report" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
    <div class="form-group" style="margin-bottom:0;">
      <label class="form-label">С</label>
      <input type="date" name="from" class="form-control" value="<?= htmlspecialchars((string)($report['from'] ?? '')) ?>">
    </div>
    <div class="form-group" style="margin-bottom:0;">
      <label class="form-label">По</label>
      <input type="date" name="to" class="form-control" value="<?= htmlspecialchars((string)($report['to'] ?? '')) ?>">
    </div>
    <button type="submit" class="btn btn-secondary">Показать</button>
  </form>
</div>

<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Отчёт агента</h3>
  <div class="form-group"><span>Чистые продажи</span><b style="float:right;"><?= number_format((float)$report['net_sales'], 2, '.', ' ') ?> с.</b></div>
  <div class="form-group"><span>Получено (оплаты от клиентов)</span><b style="float:right;"><?= number_format((float)$report['received'], 2, '.', ' ') ?> с.</b></div>
  <div class="form-group"><span>Сдано владельцу</span><b style="float:right;"><?= number_format((float)$report['handed_over'], 2, '.', ' ') ?> с.</b></div>
  <?php if ($report['commission_rate'] !== null): ?>
  <div class="form-group"><span>Начислено комиссии (за период)</span><b style="float:right;"><?= number_format((float)$report['commission_accrued'], 2, '.', ' ') ?> с.</b></div>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="margin-bottom:8px;">Сверка (на текущий момент)</h3>
  <div class="form-group"><span>Долг клиентов агента</span><b style="float:right;"><?= number_format((float)$report['client_debt'], 2, '.', ' ') ?> с.</b></div>
  <div class="form-group"><span>Товар у агента</span><b style="float:right;"><?= rtrim(rtrim(number_format((float)$report['stock_units'], 3, '.', ''), '0'), '.') ?> шт.</b></div>
  <div class="form-group"><span>Остаток денег у агента</span><b style="float:right;"><?= number_format((float)$report['cash_balance'], 2, '.', ' ') ?> с.</b></div>
  <div class="form-group"><span>Расхождение</span><b style="float:right;">0</b></div>
  <p class="muted" style="margin-top:8px;">Остаток товара и денег переносится на следующий период — отдельного «закрытия дня» с ручным пересчётом факта в системе нет: товар и касса агента — это сами ведущиеся регистры, а не вводимые вручную данные, поэтому расхождение всегда 0.</p>
</div>
