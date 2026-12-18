<div class="module-toolbar">
  <a href="/agents/<?= (int)$agent['id'] ?>" class="btn btn-secondary btn-sm">← Агент</a>
</div>

<?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<?php if ($canManage): ?>
<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Ставка комиссии</h3>
  <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/commission/rate">
    <?= \App\Helpers\Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Процент от чистых продаж (0–100, пусто = без комиссии)</label>
      <input type="number" step="0.01" min="0" max="100" name="commission_rate" class="form-control" value="<?= $rate !== null ? htmlspecialchars($rate) : '' ?>">
    </div>
    <button type="submit" class="btn btn-primary">Сохранить ставку</button>
  </form>
</div>
<?php endif; ?>

<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Расчёт</h3>
  <div class="form-group"><span>Чистые продажи</span><b style="float:right;"><?= number_format((float)$netSales, 2, '.', ' ') ?> с.</b></div>
  <div class="form-group"><span>Ставка</span><b style="float:right;"><?= $rate !== null ? htmlspecialchars($rate) . '%' : '—' ?></b></div>
  <div class="form-group"><span>Начислено</span><b style="float:right;"><?= number_format((float)$accrued, 2, '.', ' ') ?> с.</b></div>
  <div class="form-group"><span>Выплачено</span><b style="float:right;"><?= number_format((float)$paid, 2, '.', ' ') ?> с.</b></div>
  <div class="form-group"><span>К выплате</span><b style="float:right;"><?= number_format((float)$outstanding, 2, '.', ' ') ?> с.</b></div>
  <p class="muted" style="margin-top:8px;">Начисление комиссии отдельно от выдачи наличных.</p>
</div>

<?php if ($canManage): ?>
<div class="card" style="margin-bottom:12px;">
  <h3 style="margin-bottom:8px;">Выплатить комиссию</h3>
  <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/commission/payout">
    <?= \App\Helpers\Csrf::field() ?>
    <input type="hidden" name="idempotency_key" value="<?= htmlspecialchars(bin2hex(random_bytes(16))) ?>">
    <div class="form-group">
      <label class="form-label">Сумма (доступно: <?= number_format((float)$outstanding, 2, '.', ' ') ?>)</label>
      <input type="number" step="0.01" min="0.01" max="<?= htmlspecialchars((string)$outstanding) ?>" name="amount" class="form-control" required>
    </div>
    <div class="form-group">
      <label class="form-label">Примечание</label>
      <input type="text" name="note" class="form-control">
    </div>
    <button type="submit" class="btn btn-primary">Записать выплату</button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h3 style="margin-bottom:8px;">История выплат</h3>
  <?php if (empty($payouts)): ?>
  <div class="empty-state"><div class="empty-text">Выплат пока нет</div></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Сумма</th><th>Примечание</th><th>Дата</th></tr></thead>
    <tbody>
    <?php foreach ($payouts as $p): ?>
      <tr>
        <td><?= number_format((float)$p['amount'], 2, '.', ' ') ?></td>
        <td><?= htmlspecialchars((string)($p['note'] ?? '')) ?></td>
        <td><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$p['created_at']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
