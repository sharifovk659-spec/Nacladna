<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent" class="btn btn-secondary btn-sm">← Кабинет</a>
  </div>

  <?php if (empty($items)): ?>
  <div class="empty-state">
    <div class="empty-text">Вам пока не назначены клиенты</div>
    <div class="empty-sub">Обратитесь к владельцу компании.</div>
  </div>
  <?php else: ?>
  <div class="mobile-list">
  <?php foreach ($items as $c): ?>
  <div class="list-item">
    <div class="list-item-icon cl-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($c['name'], 0, 1))) ?></div>
    <div class="list-item-body">
      <div class="list-item-title"><?= htmlspecialchars($c['name']) ?></div>
      <div class="list-item-sub"><?= htmlspecialchars($c['address'] ?: ($c['phone'] ?? '—')) ?></div>
    </div>
  </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
