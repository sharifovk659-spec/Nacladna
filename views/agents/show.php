<?php

$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);
$error = $_SESSION['agent_error'] ?? null;
unset($_SESSION['agent_error']);

$displayName = trim((string)($agent['display_name'] ?: trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))));
$initials = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1) . (mb_strpos($displayName, ' ') !== false ? mb_substr($displayName, (int)mb_strpos($displayName, ' ') + 1, 1) : '')) : '?';
$active = ($agent['status'] ?? '') === 'active';
$joined = !empty($agent['created_at']) ? date('d.m.Y', strtotime((string)$agent['created_at'])) : '—';
$activityTs = ($agent['last_activity_at'] ?? null) ?: ($agent['last_login_at'] ?? null);
$activityStr = $activityTs ? date('d.m.Y H:i', strtotime((string)$activityTs)) : '—';
?>
<div class="emp-page">
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" data-autohide><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="emp-form-layout">
  <div class="card emp-form-card">
    <div class="emp-profile-head">
      <div class="emp-avatar emp-avatar-lg"><?= htmlspecialchars($initials) ?></div>
      <div style="min-width:0;">
        <div class="emp-name"><?= htmlspecialchars($displayName) ?></div>
        <div class="emp-meta">
          <?= !empty($agent['telegram_username']) ? '@' . htmlspecialchars($agent['telegram_username']) : 'Telegram подключён' ?>
        </div>
        <div class="emp-badges" style="margin-top:8px;">
          <span class="badge badge-role-salesagent">Торговый представитель</span>
          <span class="badge badge-<?= $active ? 'active' : 'inactive' ?>"><?= $active ? 'Активен' : 'Заблокирован' ?></span>
        </div>
      </div>
    </div>
  </div>

  <div class="card emp-form-card">
    <div class="emp-activity-row"><span>Подключён: <strong><?= htmlspecialchars($joined) ?></strong></span></div>
    <div class="emp-activity-row"><span>Последняя активность: <strong><?= htmlspecialchars($activityStr) ?></strong></span></div>
  </div>

  <div class="emp-form-actions">
    <a href="/agents" class="btn btn-secondary">К списку</a>
    <a href="/agents/<?= (int)$agent['id'] ?>/clients" class="btn btn-outline">Клиенты</a>
    <a href="/agents/<?= (int)$agent['id'] ?>/routes" class="btn btn-outline">Маршруты</a>
    <a href="/agents/<?= (int)$agent['id'] ?>/stock" class="btn btn-outline">Товар у агента</a>
    <a href="/agents/<?= (int)$agent['id'] ?>/cash" class="btn btn-outline">Касса агента</a>
    <a href="/agents/<?= (int)$agent['id'] ?>/commission" class="btn btn-outline">Комиссия</a>
    <a href="/agents/<?= (int)$agent['id'] ?>/report" class="btn btn-outline">Отчёт</a>
    <?php if ($canEdit): ?>
    <a href="/agents/<?= (int)$agent['id'] ?>/edit" class="btn btn-outline">Изменить</a>
    <?php endif; ?>
    <?php if ($canBlock): ?>
    <form method="POST" action="/agents/<?= (int)$agent['id'] ?>/status" style="display:inline;">
      <?= \App\Helpers\Csrf::field() ?>
      <input type="hidden" name="status" value="<?= $active ? 'inactive' : 'active' ?>">
      <button type="submit" class="btn <?= $active ? 'btn-danger' : 'btn-primary' ?>">
        <?= $active ? 'Заблокировать' : 'Активировать' ?>
      </button>
    </form>
    <?php endif; ?>
  </div>
</div>
</div>
