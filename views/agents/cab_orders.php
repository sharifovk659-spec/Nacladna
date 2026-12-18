<?php
$statusLabels = ['new' => 'Новый', 'confirmed' => 'Подтверждён', 'in_delivery' => 'В доставке', 'delivered' => 'Доставлен', 'cancelled' => 'Отменён'];
?>
<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent" class="btn btn-secondary btn-sm">← Кабинет</a>
  </div>

  <a href="/agent/orders/new" class="btn btn-primary btn-full">+ Новый заказ</a>

  <div class="card agent-cab-card">
    <?php if (empty($list)): ?>
    <div class="empty-text">Заказов пока нет</div>
    <?php else: ?>
    <div class="mobile-list">
      <?php foreach ($list as $o): ?>
      <a class="list-item" href="/agent/orders/<?= (int)$o['id'] ?>" style="text-decoration:none;color:inherit;">
        <div class="list-item-body">
          <div class="list-item-title"><?= htmlspecialchars($o['order_number']) ?> · <?= htmlspecialchars($o['client_name']) ?></div>
          <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$o['created_at']))) ?></div>
        </div>
        <span class="badge badge-<?= $o['status'] === 'delivered' ? 'active' : ($o['status'] === 'cancelled' ? 'inactive' : 'partial') ?>"><?= htmlspecialchars($statusLabels[$o['status']] ?? $o['status']) ?></span>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
