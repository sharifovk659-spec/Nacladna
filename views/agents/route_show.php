<?php
$agentName = trim((string)($agent['display_name'] ?: trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))));
$assignedIds = array_column($visits, 'client_id');
$pickable = array_filter($assignedClients, fn ($c) => !in_array((int)$c['id'], $assignedIds, true));
?>
<div class="emp-page">
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/agents/<?= (int)$agent['id'] ?>/routes" class="btn btn-secondary btn-sm">← Маршруты <?= htmlspecialchars($agentName) ?></a>
</div>
<h3 style="margin-bottom:12px;"><?= htmlspecialchars(date('d.m.Y', strtotime((string)$route['route_date']))) ?></h3>

<?php if ($canManage && !empty($pickable)): ?>
<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Добавить визит</h3>
  <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/routes/<?= (int)$route['id'] ?>/visits" style="display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end;">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group" style="flex:1; min-width:160px;">
      <label class="form-label">Клиент</label>
      <select name="client_id" class="form-control" required>
        <?php foreach ($pickable as $c): ?>
        <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="min-width:120px;">
      <label class="form-label">Время</label>
      <input type="time" name="planned_time" class="form-control">
    </div>
    <button type="submit" class="btn btn-primary">Добавить</button>
  </form>
</div>
<?php endif; ?>

<?php if (empty($visits)): ?>
<div class="empty-state">
  <div class="empty-text">Визиты ещё не добавлены</div>
  <?php if (empty($assignedClients)): ?>
  <div class="empty-sub">Сначала назначьте клиентов агенту.</div>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($visits as $i => $v): ?>
<div class="list-item">
  <div class="list-item-icon cl-avatar"><?= (int)($i + 1) ?></div>
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars($v['client_name']) ?></div>
    <div class="list-item-sub">
      <?= $v['planned_time'] ? htmlspecialchars(substr((string)$v['planned_time'], 0, 5)) : 'время не указано' ?>
      · <?= $v['status'] === 'done' ? 'Завершён' : ($v['status'] === 'skipped' ? 'Пропущен' : 'Запланирован') ?>
    </div>
  </div>
  <?php if ($canManage): ?>
  <div class="list-item-right">
    <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/routes/<?= (int)$route['id'] ?>/visits/<?= (int)$v['id'] ?>/remove" onsubmit="return confirm('Удалить визит из маршрута?');">
      <?= \App\Helpers\Csrf::field() ?>
      <button type="submit" class="btn btn-sm btn-secondary">Удалить</button>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
