<?= $hero($t('Доступ', 'Дастрасӣ'), $t('Восстановление доступа', 'Барқарор кардани дастрасӣ'), $t('Пароля в SAVFIN нет: вход идёт через Telegram. Если вы потеряли доступ к аккаунту, оставьте заявку.', 'Дар SAVFIN парол нест: воридшавӣ тавассути Telegram аст. Агар ҳисоб аз даст рафта бошад, дархост монед.')) ?>
<section class="sec tight"><div class="wrap form-split">
  <div class="form-side"><?= $img('door', '', true, '(max-width:900px) 80vw, 460px', 'art') ?></div>
  <div class="form-card">
  <?php if ($sent): ?>
    <?php require __DIR__ . '/_form.php'; ?>
    <p data-testid="sent" role="status"><?= $h($thanks) ?></p>
    <p class="hint"><?= $t('Никому не передавайте коды и ссылки.', 'Рамзу пайвандҳоро ба касе надиҳед.') ?></p>
    <div class="actions"><a class="btn" href="/login"><?= $t('К входу', 'Ба воридшавӣ') ?></a></div>
  <?php else: require __DIR__ . '/_form.php'; ?>
    <form method="POST" action="/recover" <?= $formAttrs ?>><?= \App\Helpers\Csrf::field() ?>
      <?= $field('name', $t('Ваше имя', 'Номи шумо'), 'user', 'name', true, 120) ?>
      <?= $field('company', $t('Компания', 'Ширкат'), 'doc', 'organization', false, 200) ?>
      <?= $field('contact', $t('Телефон, e-mail или @username', 'Телефон, e-mail ё @username'), 'at', 'tel', true, 150) ?>
      <?php require __DIR__ . '/_consent.php'; ?>
      <?= $submit($t('Отправить', 'Фиристодан')) ?></form>
  <?php endif; ?>
  </div>
</div></section>
