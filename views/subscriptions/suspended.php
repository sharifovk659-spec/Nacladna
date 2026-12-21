<div class="card" style="max-width:420px;margin:40px auto;text-align:center;padding:24px;">
  <h2>Доступ приостановлен</h2>
  <p class="muted">Компания приостановлена администратором платформы. Ваши данные сохранены и не удаляются. Свяжитесь с поддержкой, чтобы восстановить доступ.</p>
  <p><a href="/contacts">Связаться с SAVFIN</a></p>
  <form method="POST" action="/auth/logout"><?= \App\Helpers\Csrf::field() ?><button type="submit" class="btn btn-secondary" style="width:100%;min-height:48px;">Выйти</button></form>
</div>
