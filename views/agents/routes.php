<?php
$agentName = trim((string)($agent['display_name'] ?: trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))));
?>
<div class="emp-page">
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" data-autohide><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="module-toolbar">
  <a href="/agents/<?= (int)$agent['id'] ?>" class="btn btn-secondary btn-sm">← <?= htmlspecialchars($agentName) ?></a>
</div>

<?php if ($canManage): ?>
<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Новый маршрут</h3>
  <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/routes">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <input type="date" name="route_date" class="form-control" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required>
    </div>
    <button type="submit" class="btn btn-primary btn-full">Открыть маршрут на дату</button>
  </form>
</div>
<?php endif; ?>

<?php if (empty($routeList)): ?>
<div class="empty-state">
  <div class="empty-text">Маршрутов пока нет</div>
</div>
<?php else: ?>
<div class="mobile-list">
<?php foreach ($routeList as $r): ?>
<a href="/agents/<?= (int)$agent['id'] ?>/routes/<?= (int)$r['id'] ?>" class="list-item">
  <div class="list-item-body">
    <div class="list-item-title"><?= htmlspecialchars(date('d.m.Y', strtotime((string)$r['route_date']))) ?></div>
    <div class="list-item-sub"><?= (int)$r['visits_done'] ?> из <?= (int)$r['visits_count'] ?> визитов завершено</div>
  </div>
  <div class="list-item-right"><span class="chev">›</span></div>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
