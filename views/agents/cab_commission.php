<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent" class="btn btn-secondary btn-sm">← Кабинет</a>
  </div>

  <div class="card agent-cab-card">
    <h3>Расчёт</h3>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Чистые продажи</div></div><b><?= number_format((float)$netSales, 2, '.', ' ') ?> с.</b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Ставка</div></div><b><?= $rate !== null ? htmlspecialchars($rate) . '%' : '—' ?></b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Начислено</div></div><b><?= number_format((float)$accrued, 2, '.', ' ') ?> с.</b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">Выплачено</div></div><b><?= number_format((float)$paid, 2, '.', ' ') ?> с.</b></div>
    <div class="list-item"><div class="list-item-body"><div class="list-item-title">К выплате</div></div><b><?= number_format((float)$outstanding, 2, '.', ' ') ?> с.</b></div>
  </div>
  <div class="agent-cab-soon">
    <p class="muted">Начисление комиссии отдельно от выдачи наличных.</p>
  </div>

  <?php if (!empty($payouts)): ?>
  <div class="card agent-cab-card">
    <h3>История выплат</h3>
    <div class="mobile-list">
      <?php foreach ($payouts as $p): ?>
      <div class="list-item">
        <div class="list-item-body">
          <div class="list-item-title"><?= htmlspecialchars((string)($p['note'] ?? 'Выплата')) ?></div>
          <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$p['created_at']))) ?></div>
        </div>
        <b><?= number_format((float)$p['amount'], 2, '.', ' ') ?></b>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
