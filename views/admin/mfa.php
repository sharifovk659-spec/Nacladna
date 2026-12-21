<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Второй фактор — SAVFIN Admin</title>
<link rel="stylesheet" href="/assets/css/main.css?v=<?= @filemtime(ROOT_DIR . '/public/assets/css/main.css') ?: time() ?>">
</head>
<body>
<div class="auth-page">
  <div class="auth-box">
    <div class="admin-logo-mark" aria-hidden="true">S</div>
    <h1 class="auth-title"><?= $secret ? 'Настройте второй фактор' : 'Введите код' ?></h1>
    <?php if ($error): ?><div class="alert alert-error" data-testid="mfa-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($secret): ?>
    <p class="auth-sub">Отсканируйте QR в приложении-аутентификаторе (Google Authenticator, Aegis и т. п.) и введите 6 цифр.</p>
    <img src="<?= htmlspecialchars($qr) ?>" alt="QR-код для аутентификатора" width="200" height="200" style="display:block;margin:0 auto 8px">
    <p class="auth-sub" style="overflow-wrap:anywhere">Ключ вручную: <code data-testid="mfa-secret"><?= htmlspecialchars($secret) ?></code></p>
    <?php else: ?>
    <p class="auth-sub">6 цифр из приложения-аутентификатора.</p>
    <?php endif; ?>
    <form method="POST" action="/admin/mfa">
      <?= \App\Helpers\Csrf::field() ?>
      <div class="form-group">
        <label class="form-label" for="code">Код</label>
        <input id="code" type="text" name="code" class="form-control" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" required autofocus>
      </div>
      <button type="submit" class="btn btn-primary btn-full">Подтвердить</button>
    </form>
    <p style="text-align:center"><a href="/admin">Назад ко входу</a></p>
  </div>
</div>
</body>
</html>
