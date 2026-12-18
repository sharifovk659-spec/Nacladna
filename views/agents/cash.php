<div class="module-toolbar">
  <a href="/agents/<?= (int)$agent['id'] ?>" class="btn btn-secondary btn-sm">← Агент</a>
</div>

<?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Касса агента: <?= htmlspecialchars($agent['display_name'] ?? '') ?></h3>
  <div><b>Наличные у агента:</b> <?= number_format((float)$balance, 2, '.', ' ') ?></div>
</div>

<?php if ($canManage && !empty($handovers)): ?>
<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Запросы на сдачу денег</h3>
  <table class="table">
    <thead><tr><th>№</th><th>Сумма</th><th>Статус</th><th>Создан</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($handovers as $h): ?>
      <tr>
        <td><?= htmlspecialchars($h['doc_number']) ?></td>
        <td><?= number_format((float)$h['amount'], 2, '.', ' ') ?></td>
        <td><span class="badge badge-<?= $h['status'] === 'confirmed' ? 'active' : ($h['status'] === 'cancelled' ? 'inactive' : 'partial') ?>"><?= htmlspecialchars($h['status']) ?></span></td>
        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$h['created_at']))) ?></td>
        <td>
        <?php if ($h['status'] === 'pending'): ?>
          <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/cash/handovers/<?= (int)$h['id'] ?>/confirm">
            <?= \App\Helpers\Csrf::field() ?>
            <button type="submit" class="btn btn-primary btn-sm">Подтвердить получение</button>
          </form>
        <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:8px;">История операций</h3>
  <?php if (empty($movements)): ?>
  <div class="empty-state"><div class="empty-text">Движений пока нет</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Тип</th><th>Сумма</th><th>Остаток после</th><th>Дата</th></tr></thead>
    <tbody>
    <?php $typeLabel = ['collected_in' => 'Принята оплата', 'handover_out' => 'Сдано владельцу']; ?>
    <?php foreach ($movements as $m): ?>
      <tr>
        <td><?= htmlspecialchars($typeLabel[$m['movement_type']] ?? $m['movement_type']) ?></td>
        <td><?= htmlspecialchars((string)$m['amount_signed']) ?></td>
        <td><?= htmlspecialchars((string)$m['balance_after']) ?></td>
        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$m['created_at']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
