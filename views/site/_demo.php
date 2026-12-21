<?php /** Isolated calculator: runs only in the browser, sends nothing, writes nothing. */ ?>
<div class="demo" id="demo" data-testid="demo" data-paid="<?= $h($t('Оплачено', 'Пардохт шуд')) ?>" data-part="<?= $h($t('Частично', 'Қисман')) ?>" data-debt="<?= $h($t('Долг', 'Қарз')) ?>" data-over="<?= $h($t('Получено не может быть больше итога', 'Маблағи гирифта аз ҳамагӣ зиёд буда наметавонад')) ?>">
  <div class="demo-form">
    <div class="demo-shop"><strong><?= $t('Магазин «Мастер»', 'Мағозаи «Мастер»') ?></strong><button type="button" class="link" data-reset><?= $t('Сбросить', 'Аз нав') ?></button></div>
    <?php foreach ([[$t('Радиатор', 'Радиатор'), 4, 500], [$t('Телевизор', 'Телевизор'), 2, 1500]] as [$name, $q, $p]): ?>
    <fieldset class="demo-line" data-line>
      <legend><?= $h($name) ?></legend>
      <label><?= $t('Кол-во', 'Миқдор') ?><input type="number" inputmode="numeric" min="0" max="9999" step="1" value="<?= $q ?>" data-qty></label>
      <label><?= $t('Цена, с.', 'Нарх, с.') ?><input type="number" inputmode="decimal" min="0" max="999999" step="0.01" value="<?= $p ?>" data-price></label>
      <output data-sum><?= number_format($q * $p, 2, ',', ' ') ?></output>
    </fieldset>
    <?php endforeach; ?>
    <label class="demo-paid"><?= $t('Оплачено клиентом, с.', 'Мизоҷ пардохт кард, с.') ?><input type="number" inputmode="decimal" min="0" step="0.01" value="3000" data-paid-input></label>
    <p class="demo-warn" data-warn role="status" hidden></p>
  </div>
  <div class="demo-result" aria-live="polite">
    <div class="panel-top"><strong><?= $t('Накладная', 'Фактура') ?></strong><em data-status><?= $t('Частично', 'Қисман') ?></em></div>
    <div class="kv"><span><?= $t('Итого', 'Ҳамагӣ') ?></span><b data-total data-testid="demo-total">5 000,00 с.</b></div>
    <div class="kv good"><span><?= $t('Оплачено', 'Пардохт шуд') ?></span><b data-got data-testid="demo-paid">3 000,00 с.</b></div>
    <div class="kv hot big"><span><?= $t('Долг', 'Қарз') ?></span><b data-left data-testid="demo-debt">2 000,00 с.</b></div>
    <div class="meter" aria-hidden="true"><i data-bar style="width:60%"></i></div>
    <p class="demo-note"><?= $t('Демонстрация работает только в вашем браузере: ничего не сохраняется и не отправляется.', 'Намоиш танҳо дар браузери шумо кор мекунад: чизе сабт ва фиристода намешавад.') ?></p>
    <a class="btn" href="/register"><?= $t('Попробовать бесплатно', 'Ройгон санҷед') ?></a>
  </div>
</div>
