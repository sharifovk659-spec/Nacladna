<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent" class="btn btn-secondary btn-sm">← Кабинет</a>
  </div>

  <?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <?php if (!empty($pending)): ?>
  <div class="card agent-cab-card">
    <h3>Ожидают подтверждения</h3>
    <?php foreach ($pending as $t): ?>
    <div class="list-item">
      <div class="list-item-body">
        <div class="list-item-title">Документ <?= htmlspecialchars($t['doc_number']) ?></div>
        <div class="list-item-sub">Склад: <?= htmlspecialchars($t['warehouse_name']) ?></div>
      </div>
      <form method="POST" action="/agent/handovers/<?= (int)$t['id'] ?>/confirm">
        <?= \App\Helpers\Csrf::field() ?>
        <button type="submit" class="btn btn-primary btn-sm">Подтвердить получение</button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card agent-cab-card">
    <h3>Мой остаток</h3>
    <?php if (empty($balances)): ?>
    <div class="empty-text">У вас пока нет товара</div>
    <?php else: ?>
    <div class="mobile-list">
      <?php foreach ($balances as $b): ?>
      <div class="list-item">
        <div class="list-item-body">
          <div class="list-item-title"><?= htmlspecialchars($b['product_name']) ?></div>
        </div>
        <b><?= rtrim(rtrim(number_format((float)$b['quantity'], 3, '.', ''), '0'), '.') ?> <?= htmlspecialchars($b['unit']) ?></b>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="card agent-cab-card">
    <h3>История</h3>
    <?php if (empty($movements)): ?>
    <div class="empty-text">Движений пока нет</div>
    <?php else: ?>
    <?php $typeLabel = ['handover_in' => 'Получено', 'return_out' => 'Возврат', 'sale_out' => 'Продано']; ?>
    <div class="mobile-list">
      <?php foreach ($movements as $m): ?>
      <div class="list-item">
        <div class="list-item-body">
          <div class="list-item-title"><?= htmlspecialchars($m['product_name']) ?></div>
          <div class="list-item-sub"><?= htmlspecialchars($typeLabel[$m['movement_type']] ?? $m['movement_type']) ?> · <?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$m['created_at']))) ?></div>
        </div>
        <b><?= htmlspecialchars((string)$m['qty_signed']) ?></b>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
