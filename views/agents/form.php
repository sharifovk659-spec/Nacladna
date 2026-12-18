<?php

$isEdit = ($mode ?? '') === 'edit';
$error = $_SESSION['agent_error'] ?? null;
unset($_SESSION['agent_error']);
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);

$displayName = $isEdit
    ? trim((string)($agent['display_name'] ?: trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))))
    : '';
$initials = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1) . (mb_strpos($displayName, ' ') !== false ? mb_substr($displayName, (int)mb_strpos($displayName, ' ') + 1, 1) : '')) : '?';
?>
<?php if ($flash): ?><div class="alert alert-success" data-autohide><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" data-autohide><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="emp-form-layout">
  <form method="POST" action="<?= $isEdit ? '/agents/' . (int)$agent['id'] : '/agents' ?>" id="agentForm">
    <?= \App\Helpers\Csrf::field() ?>

    <?php if ($isEdit): ?>
    <div class="card emp-form-card">
      <div class="emp-profile-head">
        <div class="emp-avatar"><?= htmlspecialchars($initials) ?></div>
        <div style="min-width:0;">
          <div class="emp-name"><?= htmlspecialchars($displayName) ?></div>
          <div class="emp-meta">
            <?= !empty($agent['telegram_username']) ? '@' . htmlspecialchars($agent['telegram_username']) : 'Telegram подключён' ?>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="card emp-form-card">
      <div class="form-group">
        <label class="form-label" for="display_name">Имя агента</label>
        <input type="text" name="display_name" id="display_name" class="form-control" required maxlength="200"
          placeholder="Как отображать в списке"
          value="<?= htmlspecialchars($isEdit ? $displayName : '') ?>">
      </div>

      <div class="form-group">
        <span class="form-label">Роль</span>
        <p class="badge badge-role-salesagent" style="margin-top:6px;">Торговый представитель</p>
      </div>
    </div>

    <?php if (!$isEdit): ?>
    <div class="emp-telegram-note">
      <div>
        <strong style="display:block;margin-bottom:4px;">Приглашение через Telegram</strong>
        <span class="muted" style="font-size:13px;line-height:1.45;">
          После создания вы получите ссылку. Агент откроет её в Telegram — аккаунт привяжется автоматически, без пароля.
        </span>
      </div>
    </div>
    <?php endif; ?>

    <div class="emp-form-actions">
      <a href="<?= $isEdit ? '/agents/' . (int)$agent['id'] : '/agents' ?>" class="btn btn-secondary">Назад</a>
      <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить' : 'Создать приглашение' ?></button>
    </div>
  </form>
</div>
