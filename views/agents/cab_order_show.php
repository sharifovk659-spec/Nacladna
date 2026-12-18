<?php
$statusLabels = ['new' => 'Новый', 'confirmed' => 'Подтверждён', 'in_delivery' => 'В доставке', 'delivered' => 'Доставлен', 'cancelled' => 'Отменён'];
$items = $items ?? [];
?>
<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent/orders" class="btn btn-secondary btn-sm">← Заказы</a>
  </div>

  <?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="card agent-cab-card">
    <div class="emp-name"><?= htmlspecialchars($order['order_number']) ?></div>
    <div class="emp-badges" style="margin-top:8px;">
      <span class="badge badge-<?= $order['status'] === 'delivered' ? 'active' : ($order['status'] === 'cancelled' ? 'inactive' : 'partial') ?>"><?= htmlspecialchars($statusLabels[$order['status']] ?? $order['status']) ?></span>
    </div>
  </div>

  <div class="card agent-cab-card">
    <h3>Состав заказа</h3>
    <table class="table">
      <thead><tr><th>Товар</th><th>Заказано</th><th>Доставлено</th><th>Цена</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= htmlspecialchars($it['product_name']) ?></td>
          <td><?= rtrim(rtrim(number_format((float)$it['quantity'], 3, '.', ''), '0'), '.') ?> <?= htmlspecialchars($it['unit']) ?></td>
          <td><?= rtrim(rtrim(number_format((float)$it['delivered_quantity'], 3, '.', ''), '0'), '.') ?></td>
          <td><?= number_format((float)$it['unit_price'], 2) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($order['status'] === 'new'): ?>
  <form method="POST" action="/agent/orders/<?= (int)$order['id'] ?>/confirm">
    <?= \App\Helpers\Csrf::field() ?>
    <button type="submit" class="btn btn-primary btn-full">Подтвердить заказ</button>
  </form>
  <?php endif; ?>

  <?php if ($order['status'] === 'confirmed'): ?>
  <form method="POST" action="/agent/orders/<?= (int)$order['id'] ?>/start-delivery">
    <?= \App\Helpers\Csrf::field() ?>
    <button type="submit" class="btn btn-primary btn-full">Начать доставку</button>
  </form>
  <?php endif; ?>

  <?php if ($order['status'] === 'in_delivery'): ?>
  <div class="card agent-cab-card">
    <h3>Подтвердить доставку</h3>
    <form method="POST" action="/agent/orders/<?= (int)$order['id'] ?>/deliver">
      <?= \App\Helpers\Csrf::field() ?>
      <?php foreach ($items as $it):
        $remaining = round((float)$it['quantity'] - (float)$it['delivered_quantity'], 3);
        $bal = $balances[(int)$it['product_id']] ?? '0';
      ?>
      <div class="form-group">
        <label class="form-label"><?= htmlspecialchars($it['product_name']) ?> (остаток у вас: <?= htmlspecialchars((string)$bal) ?>)</label>
        <input type="number" step="0.001" min="0" max="<?= htmlspecialchars((string)$remaining) ?>"
               name="delivered[<?= (int)$it['product_id'] ?>]" class="form-control" value="<?= htmlspecialchars((string)$remaining) ?>">
      </div>
      <?php endforeach; ?>
      <button type="submit" class="btn btn-primary btn-full">Подтвердить доставку</button>
    </form>
  </div>
  <?php endif; ?>

  <?php if (in_array($order['status'], ['new', 'confirmed', 'in_delivery'], true)): ?>
  <form method="POST" action="/agent/orders/<?= (int)$order['id'] ?>/cancel">
    <?= \App\Helpers\Csrf::field() ?>
    <button type="submit" class="btn btn-secondary btn-full">Отменить заказ</button>
  </form>
  <?php endif; ?>

  <?php if ($order['status'] === 'delivered' && $order['invoice_id']): ?>
  <div class="card agent-cab-card">
    <div class="empty-text">Накладная № <?= (int)$order['invoice_id'] ?> создана.</div>
  </div>
  <a href="/agent/orders/<?= (int)$order['id'] ?>/return" class="btn btn-secondary btn-full">Возврат товара от клиента</a>
  <?php endif; ?>
</div>
