<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent" class="btn btn-secondary btn-sm">← Кабинет</a>
  </div>
  <h3 style="margin-bottom:4px;"><?= htmlspecialchars(date('d.m.Y')) ?></h3>

  <?php if (!$route || empty($visits)): ?>
  <div class="empty-state">
    <div class="empty-text">На сегодня маршрут не назначен</div>
    <div class="empty-sub">Обратитесь к владельцу компании.</div>
  </div>
  <?php else: ?>
  <div class="mobile-list">
  <?php foreach ($visits as $i => $v): ?>
  <a href="/agent/visits/<?= (int)$v['id'] ?>" class="list-item">
    <div class="list-item-icon cl-avatar"><?= (int)($i + 1) ?></div>
    <div class="list-item-body">
      <div class="list-item-title"><?= htmlspecialchars($v['client_name']) ?></div>
      <div class="list-item-sub">
        <?= $v['planned_time'] ? htmlspecialchars(substr((string)$v['planned_time'], 0, 5)) : 'время не указано' ?>
        · <?= $v['status'] === 'done' ? 'Завершён' : ($v['status'] === 'skipped' ? 'Пропущен' : 'Запланирован') ?>
      </div>
    </div>
    <div class="list-item-right"><span class="chev">›</span></div>
  </a>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
