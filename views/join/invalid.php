<div class="join-hero card">
  <div class="join-error-icon">⚠️</div>
  <h1><?= htmlspecialchars($error ?? 'Ошибка') ?></h1>
  <p class="muted" style="font-size:14px;margin-top:8px;">
    Ссылка могла истечь или уже была использована. Попросите администратора отправить новое приглашение.
  </p>
  <a href="/mini-app" class="btn btn-secondary btn-full" style="margin-top:20px;">На главную</a>
</div>
