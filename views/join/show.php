<?php
use App\Services\PermissionRegistry;

$roleLabel = PermissionRegistry::ROLE_LABELS[$role] ?? $role;
?>
<div class="join-hero card">
  <div class="join-hero-icon">🤝</div>
  <h1>Приглашение в команду</h1>
  <p class="muted" style="font-size:14px;">Компания</p>
  <p class="join-company"><?= htmlspecialchars($companyName) ?></p>
  <span class="badge badge-role-<?= htmlspecialchars(preg_replace('/[^a-z]/', '', (string)$role)) ?>"><?= htmlspecialchars($roleLabel) ?></span>
  <p class="muted" style="margin-top:12px;font-size:14px;">
    Имя: <strong><?= htmlspecialchars($displayName) ?></strong>
  </p>

  <ol class="join-steps">
    <li>Нажмите кнопку ниже</li>
    <li>Откройте мини-приложение в Telegram</li>
    <li>Войдите под аккаунтом сотрудника — доступ выдастся автоматически</li>
  </ol>

  <a href="/mini-app?invite=1" class="btn btn-primary btn-full">Войти через Telegram</a>
  <p class="muted" style="font-size:12px;margin-top:14px;">Только на телефоне с установленным Telegram</p>
</div>
