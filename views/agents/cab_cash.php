<div class="agent-cabinet">
  <div class="module-toolbar">
    <a href="/agent" class="btn btn-secondary btn-sm">← Кабинет</a>
  </div>

  <?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="card agent-cab-card">
    <h3>Наличные</h3>
    <div class="emp-name"><?= number_format((float)$balance, 2, '.', ' ') ?> с.</div>
  </div>

  <div class="card agent-cab-card">
    <h3>Принять платёж от клиента</h3>
    <?php if (empty($clients)): ?>
    <div class="empty-text">Вам не назначены клиенты.</div>
    <?php else: ?>
    <form method="POST" action="/agent/cash/collect">
      <?= \App\Helpers\Csrf::field() ?>
      <input type="hidden" name="idempotency_key" value="<?= htmlspecialchars(bin2hex(random_bytes(16))) ?>">
      <div class="form-group">
        <label class="form-label">Клиент</label>
        <select name="client_id" class="form-control" required>
          <option value="">Выберите клиента</option>
          <?php foreach ($clients as $c): ?>
          <option value="<?= (int)$c['id'] ?>">
            <?= htmlspecialchars($c['name']) ?> — долг <?= number_format((float)$c['current_debt'], 2, '.', ' ') ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Сумма</label>
        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
      </div>
      <div class="form-group">
        <label class="form-label">Способ</label>
        <select name="method" class="form-control">
          <option value="cash">Наличные</option>
          <option value="card">Карта</option>
          <option value="bank">Банк</option>
        </select>
      </div>
      <button type="submit" class="btn btn-primary btn-full">Принять платёж</button>
    </form>
    <?php endif; ?>
  </div>

  <div class="card agent-cab-card">
    <h3>Сдать деньги владельцу</h3>
    <form method="POST" action="/agent/cash/handover">
      <?= \App\Helpers\Csrf::field() ?>
      <input type="hidden" name="idempotency_key" value="<?= htmlspecialchars(bin2hex(random_bytes(16))) ?>">
      <div class="form-group">
        <label class="form-label">Сумма сдачи (доступно: <?= number_format((float)$balance, 2, '.', ' ') ?>)</label>
        <input type="number" step="0.01" min="0.01" max="<?= htmlspecialchars((string)$balance) ?>" name="amount" class="form-control" required>
      </div>
      <button type="submit" class="btn btn-secondary btn-full">Создать запрос на сдачу</button>
    </form>
  </div>

  <?php if (!empty($handovers)): ?>
  <div class="card agent-cab-card">
    <h3>Мои сдачи</h3>
    <div class="mobile-list">
      <?php foreach ($handovers as $h): ?>
      <div class="list-item">
        <div class="list-item-body">
          <div class="list-item-title"><?= htmlspecialchars($h['doc_number']) ?></div>
          <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$h['created_at']))) ?></div>
        </div>
        <span class="badge badge-<?= $h['status'] === 'confirmed' ? 'active' : ($h['status'] === 'cancelled' ? 'inactive' : 'partial') ?>"><?= number_format((float)$h['amount'], 2, '.', ' ') ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="card agent-cab-card">
    <h3>История</h3>
    <?php if (empty($movements)): ?>
    <div class="empty-text">Движений пока нет</div>
    <?php else: ?>
    <?php $typeLabel = ['collected_in' => 'Принята оплата', 'handover_out' => 'Сдано владельцу']; ?>
    <div class="mobile-list">
      <?php foreach ($movements as $m): ?>
      <div class="list-item">
        <div class="list-item-body">
          <div class="list-item-title"><?= htmlspecialchars($typeLabel[$m['movement_type']] ?? $m['movement_type']) ?></div>
          <div class="list-item-sub"><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$m['created_at']))) ?></div>
        </div>
        <b><?= htmlspecialchars((string)$m['amount_signed']) ?></b>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
