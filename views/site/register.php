<?= $hero($t('Регистрация', 'Бақайдгирӣ'), $t('Регистрация компании', 'Бақайдгирии ширкат'), $t("Первые {$trialDays} дн. бесплатно. Компания создаётся в Telegram, пароль не нужен.", "{$trialDays} рӯзи аввал ройгон. Ширкат дар Telegram сохта мешавад, парол лозим нест.")) ?>
<section class="sec tight"><div class="wrap form-split">
  <div class="form-side"><?= $img('store', '', true, '(max-width:900px) 80vw, 460px', 'art') ?>
    <ol class="steps"><li><b><?= $t('Откройте Telegram', 'Telegram-ро кушоед') ?></b></li><li><b><?= $t('Нажмите «Открыть приложение»', '«Кушодани барнома»-ро пахш кунед') ?></b></li><li><b><?= $t('Заполните данные компании', 'Маълумоти ширкатро пур кунед') ?></b></li></ol>
    <a class="btn alt" href="<?= $h($botUrl) ?>"><?= $icon('send') ?><?= $t('Открыть Telegram', 'Кушодани Telegram') ?></a></div>
  <div class="form-card">
  <?php if ($sent): ?>
    <p class="check-mark" aria-hidden="true"><?= $icon('check') ?></p>
    <?php require __DIR__ . '/_form.php'; ?>
    <p data-testid="sent" role="status"><?= $h($thanks) ?></p>
    <p class="hint"><?= $t('Продолжите в Telegram: там вы создадите компанию и начнёте пробный период.', 'Дар Telegram идома диҳед: он ҷо ширкат месозед ва давраи озмоишӣ оғоз мешавад.') ?></p>
    <div class="actions"><a class="btn" href="<?= $h($botUrl) ?>"><?= $t('Открыть Telegram', 'Кушодани Telegram') ?></a><a class="btn alt" href="/connect-telegram"><?= $t('Как подключить', 'Чӣ тавр пайваст шавем') ?></a></div>
  <?php else: require __DIR__ . '/_form.php'; ?>
    <h2><?= $t('Заявка на подключение', 'Дархост барои пайвастшавӣ') ?></h2>
    <form method="POST" action="/register" <?= $formAttrs ?>><?= \App\Helpers\Csrf::field() ?>
      <?= $field('name', $t('Ваше имя', 'Номи шумо'), 'user', 'name', true, 120) ?>
      <?= $field('company', $t('Компания', 'Ширкат'), 'doc', 'organization', false, 200) ?>
      <?= $field('contact', $t('Телефон, e-mail или @username', 'Телефон, e-mail ё @username'), 'at', 'tel', true, 150) ?>
      <?php require __DIR__ . '/_consent.php'; ?>
      <?= $submit($t('Зарегистрироваться', 'Сабти ном')) ?></form>
  <?php endif; ?>
  </div>
</div></section>
