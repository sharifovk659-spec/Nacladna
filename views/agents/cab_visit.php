<?php
$statusLabel = $visit['status'] === 'done' ? 'Завершён' : ($visit['status'] === 'skipped' ? 'Пропущен' : 'Запланирован');
?>
<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent/route" class="btn btn-secondary btn-sm">← Маршрут</a>
  </div>

  <div class="card agent-cab-card">
    <div class="emp-name"><?= htmlspecialchars($visit['client_name']) ?></div>
    <div class="emp-meta"><?= htmlspecialchars($visit['client_address'] ?: ($visit['client_phone'] ?? '—')) ?></div>
    <div class="emp-badges" style="margin-top:8px;">
      <span class="badge badge-active"><?= htmlspecialchars($statusLabel) ?></span>
    </div>
  </div>

  <?php if ($visit['status'] === 'planned'): ?>
  <div class="card agent-cab-card" style="display:flex; flex-direction:column; gap:10px;">
    <form method="POST" action="/agent/visits/<?= (int)$visit['id'] ?>/status">
      <?= \App\Helpers\Csrf::field() ?>
      <input type="hidden" name="status" value="done">
      <button type="submit" class="btn btn-primary btn-full">Завершить визит</button>
    </form>
    <form method="POST" action="/agent/visits/<?= (int)$visit['id'] ?>/status">
      <?= \App\Helpers\Csrf::field() ?>
      <input type="hidden" name="status" value="skipped">
      <button type="submit" class="btn btn-secondary btn-full">Пропустить визит</button>
    </form>
  </div>
  <?php endif; ?>

  <div class="agent-cab-soon">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" width="28" height="28"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
    <h3>Заказ, оплата и возврат скоро будут доступны</h3>
    <p class="muted">Создание заказа, приём денег и оформление возврата появятся здесь в следующих этапах.</p>
  </div>
</div>
