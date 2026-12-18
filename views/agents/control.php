<div class="module-toolbar">
  <a href="/agents" class="btn btn-secondary btn-sm">← Агенты</a>
</div>

<div class="card">
  <h2>Товар у агентов</h2>
  <?php if (empty($balances)): ?>
  <div class="empty-state"><div class="empty-text">У агентов пока нет товара</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Агент</th><th>Товар</th><th>Количество</th><th>Ед.</th></tr></thead>
    <tbody>
    <?php foreach ($balances as $b): ?>
      <tr>
        <td><a href="/agents/<?= (int)$b['agent_id'] ?>/stock"><?= htmlspecialchars($b['agent_name']) ?></a></td>
        <td><?= htmlspecialchars($b['product_name']) ?></td>
        <td><?= rtrim(rtrim(number_format((float)$b['quantity'], 3, '.', ''), '0'), '.') ?></td>
        <td><?= htmlspecialchars($b['unit']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Касса агентов</h2>
  <?php if (empty($cashBalances)): ?>
  <div class="empty-state"><div class="empty-text">У агентов нет наличных</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Агент</th><th>Наличные</th></tr></thead>
    <tbody>
    <?php foreach ($cashBalances as $c): ?>
      <tr>
        <td><a href="/agents/<?= (int)$c['agent_id'] ?>/cash"><?= htmlspecialchars($c['agent_name']) ?></a></td>
        <td><?= number_format((float)$c['balance'], 2, '.', ' ') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Заказы агентов</h2>
  <?php if (empty($orders)): ?>
  <div class="empty-state"><div class="empty-text">Заказов пока нет</div></div>
  <?php else: ?>
  <?php
    $statusLabels = ['new' => 'Новый', 'confirmed' => 'Подтверждён', 'in_delivery' => 'В доставке', 'delivered' => 'Доставлен', 'cancelled' => 'Отменён'];
  ?>
  <table class="table">
    <thead><tr><th>№</th><th>Агент</th><th>Клиент</th><th>Статус</th><th>Создан</th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td><?= htmlspecialchars($o['order_number']) ?></td>
        <td><?= htmlspecialchars($o['agent_name']) ?></td>
        <td><?= htmlspecialchars($o['client_name']) ?></td>
        <td><span class="badge badge-<?= $o['status'] === 'delivered' ? 'active' : ($o['status'] === 'cancelled' ? 'inactive' : 'partial') ?>"><?= htmlspecialchars($statusLabels[$o['status']] ?? $o['status']) ?></span></td>
        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$o['created_at']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Эффективность агентов</h2>
  <?php if (empty($commissions)): ?>
  <div class="empty-state"><div class="empty-text">Нет агентов для отчёта</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Агент</th><th>Чистые продажи</th><th>Ставка</th><th>Начислено</th><th>Выплачено</th><th>К выплате</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($commissions as $c): ?>
      <tr>
        <td><a href="/agents/<?= (int)$c['agent_id'] ?>/report"><?= htmlspecialchars($c['agent_name']) ?></a></td>
        <td><?= number_format((float)$c['net_sales'], 2, '.', ' ') ?></td>
        <td><?= $c['commission_rate'] !== null ? htmlspecialchars((string)$c['commission_rate']) . '%' : '—' ?></td>
        <td><?= number_format((float)$c['accrued'], 2, '.', ' ') ?></td>
        <td><?= number_format((float)$c['paid'], 2, '.', ' ') ?></td>
        <td><?= number_format((float)$c['outstanding'], 2, '.', ' ') ?></td>
        <td><a href="/agents/<?= (int)$c['agent_id'] ?>/commission" class="btn btn-outline btn-sm">Комиссия</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
