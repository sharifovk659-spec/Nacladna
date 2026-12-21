<?php
$channels = \App\Controllers\SiteController::contactChannels($_ENV, (string)$supportContact);
$names = ['telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'phone' => $t('Телефон', 'Телефон'), 'email' => $t('Электронная почта', 'Почтаи электронӣ')];
$icons = ['telegram' => 'send', 'whatsapp' => 'whatsapp', 'phone' => 'phone', 'email' => 'mail'];
$cards = $channels;
if (!$channels) {
    $names += ['help' => $t('Поддержка', 'Дастгирӣ'), 'faq' => $t('Вопросы и ответы', 'Саволу ҷавоб')];
    $icons += ['help' => 'help', 'faq' => 'chat'];
    $cards = [['type' => 'help', 'value' => $t('Инструкции по работе', 'Дастурҳои кор'), 'href' => '/help'],
        ['type' => 'faq', 'value' => $t('Частые вопросы', 'Саволҳои маъмул'), 'href' => '/faq']];
}
// A support channel written as free text cannot be a link, so it is shown as it is.
$note = $supportContact !== '' && !\App\Controllers\SiteController::contactChannels([], (string)$supportContact) ? $supportContact : '';
?>
<section class="contact"><div class="wrap contact-grid">
  <div class="contact-info">
    <p class="kicker"><?= $t('Контакты', 'Тамос') ?></p>
    <h1><?= $t('Свяжитесь с нами', 'Бо мо дар тамос бошед') ?></h1>
    <p class="lead"><?= $t('Есть вопрос или хотите ближе познакомиться с возможностями SAVFIN? Мы готовы помочь.', 'Савол доред ё мехоҳед бо имкониятҳои SAVFIN бештар шинос шавед? Мо барои кӯмак омодаем.') ?></p>
    <ul class="channels">
    <?php foreach ($cards as $c): $external = str_starts_with($c['href'], 'https://'); ?>
      <li><a class="channel" data-testid="channel-<?= $c['type'] ?>" href="<?= $h($c['href']) ?>"<?= $external ? ' target="_blank" rel="noopener"' : '' ?>>
        <span class="ico3d ic-<?= $c['type'] ?>"><?= $icon($icons[$c['type']]) ?></span>
        <span class="channel-text"><strong><?= $h($names[$c['type']]) ?></strong><small><?= $h($c['value']) ?></small></span>
        <?= $icon('arrow') ?></a></li>
    <?php endforeach; ?>
    </ul>
    <?php if ($note !== ''): ?><p class="hint"><?= $h($note) ?></p><?php endif; ?>
  </div>
  <div class="form-card">
  <?php if ($sent): ?>
    <p class="check-mark" aria-hidden="true"><?= $icon('check') ?></p>
    <?php require __DIR__ . '/_form.php'; ?>
    <p data-testid="sent" role="status"><?= $h($thanks) ?></p>
    <div class="actions"><a class="btn" href="/site"><?= $t('На главную', 'Ба саҳифаи асосӣ') ?></a></div>
  <?php else: ?>
    <h2><?= $t('Напишите нам', 'Ба мо нависед') ?></h2>
    <?php require __DIR__ . '/_form.php'; ?>
    <form method="POST" action="/contacts" <?= $formAttrs ?>><?= \App\Helpers\Csrf::field() ?>
      <?= $field('name', $t('Ваше имя', 'Номи шумо'), 'user', 'name', true, 120) ?>
      <?= $field('contact', $t('Телефон, e-mail или @username', 'Телефон, e-mail ё @username'), 'at', 'tel', true, 150) ?>
      <?= $field('message', $t('Ваше сообщение...', 'Паёми шумо...'), 'chat', 'off', false, 1000, true) ?>
      <?php require __DIR__ . '/_consent.php'; ?>
      <?= $submit($t('Отправить сообщение', 'Фиристодани паём')) ?></form>
  <?php endif; ?>
  </div>
</div></section>
