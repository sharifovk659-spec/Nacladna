<?php
$items = $items ?? [];
?>
<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent/orders/<?= (int)$order['id'] ?>" class="btn btn-secondary btn-sm">← Заказ</a>
  </div>

  <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="card agent-cab-card">
    <div class="emp-name">Возврат у агента</div>
    <div class="list-item-sub">Исходная накладная · № <?= (int)$order['invoice_id'] ?></div>
  </div>

  <form method="POST" action="/agent/orders/<?= (int)$order['id'] ?>/return">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= htmlspecialchars(bin2hex(random_bytes(16))) ?>">
    <div class="card agent-cab-card">
      <h3>Товар</h3>
      <?php foreach ($items as $it):
        $returnable = (float)$it['returnable'];
        if ($returnable <= 0) { continue; }
      ?>
      <div class="form-group">
        <label class="form-label"><?= htmlspecialchars($it['product_name']) ?> (доступно к возврату: <?= rtrim(rtrim(number_format($returnable, 3, '.', ''), '0'), '.') ?> <?= htmlspecialchars($it['unit']) ?>)</label>
        <input type="number" step="0.001" min="0" max="<?= htmlspecialchars((string)$returnable) ?>"
               name="qty[<?= (int)$it['id'] ?>]" class="form-control" value="0">
      </div>
      <?php endforeach; ?>
    </div>
    <button type="submit" class="btn btn-primary btn-full">Оформить возврат</button>
  </form>
</div>
