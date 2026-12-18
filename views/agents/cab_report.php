<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent" class="btn btn-secondary btn-sm">← Кабинет</a>
  </div>

  <div class="card agent-cab-card">
    <form method="GET" action="/agent/report" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label">С</label>
        <input type="date" name="from" class="form-control" value="<?= htmlspecialchars((string)($report['from'] ?? '')) ?>">
      </div>
      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label">По</label>
        <input type="date" name="to" class="form-control" value="<?= htmlspecialchars((string)($report['to'] ?? '')) ?>">
      </div>
      <button type="submit" class="btn btn-secondary btn-sm">Показать</button>
    </form>
  </div>

  <div class="card agent-cab-card">
    <h3>Отчёт</h3>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Чистые продажи</div></div><b><?= number_format((float)$report['net_sales'], 2, '.', ' ') ?> с.</b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Получено</div></div><b><?= number_format((float)$report['received'], 2, '.', ' ') ?> с.</b></div>
  </div>

  <div class="card agent-cab-card">
    <h3>Сверка</h3>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Долг клиента</div></div><b><?= number_format((float)$report['client_debt'], 2, '.', ' ') ?> с.</b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Товар у агента</div></div><b><?= rtrim(rtrim(number_format((float)$report['stock_units'], 3, '.', ''), '0'), '.') ?> шт.</b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Сдано</div></div><b><?= number_format((float)$report['handed_over'], 2, '.', ' ') ?> с.</b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Остаток денег</div></div><b><?= number_format((float)$report['cash_balance'], 2, '.', ' ') ?> с.</b></div>
  </div>
  <div class="agent-cab-soon">
    <p class="muted">Остатки переносятся на следующий день.</p>
  </div>
</div>
