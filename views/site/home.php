<?php $cats = require __DIR__ . '/_data.php'; $panels = require __DIR__ . '/_panels.php'; ?>
<section class="hero">
  <div class="wrap hero-grid">
    <div class="hero-text">
      <p class="pill"><?= $icon('doc') ?><?= $t('CRM для оптовой торговли', 'CRM барои савдои яклухт') ?></p>
      <h1><?= $t('Вся оптовая торговля', 'Тамоми савдои яклухт') ?> <span><?= $t('под контролем', 'зери назорат') ?></span></h1>
      <p class="lead"><?= $t('Накладные, долги, склад, агенты и касса — в одной системе. Работает в Telegram и в браузере.', 'Фактура, қарз, анбор, агентҳо ва касса — дар як система. Дар Telegram ва браузер кор мекунад.') ?></p>
      <div class="actions"><a class="btn lg" href="/register"><?= $t('Попробовать бесплатно', 'Ройгон санҷед') ?></a><a class="btn alt lg" href="/demo"><?= $t('Посмотреть демо', 'Дидани намоиш') ?></a></div>
      <p class="trust"><?= $icon('shield') ?><?= $h($t("Пробный период {$trialDays} дн. без автоматического списания", "Давраи озмоишӣ {$trialDays} рӯз бе гирифтани худкори пул")) ?></p>
    </div>
    <div class="hero-art"><?= $img('hero-devices', $t('SAVFIN на ноутбуке и смартфоне: продажи, долг и накладная', 'SAVFIN дар ноутбук ва телефон: фурӯш, қарз ва фактура'), true, '(max-width:900px) 96vw, 680px') ?></div>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <?= $head($t('Проблемы и решения', 'Мушкилот ва ҳал'), $t('Что меняется с SAVFIN', 'Бо SAVFIN чӣ тағйир меёбад')) ?>
    <div class="compare">
      <?php foreach ([
        [$t('Накладные заполняются вручную', 'Фактураҳо дастӣ пур мешаванд'), $t('Сумма, долг и остаток считаются сами', 'Маблағ, қарз ва бақия худ ҳисоб мешаванд')],
        [$t('Оплаты ищут в переписке', 'Пардохтҳоро дар мукотиба меҷӯянд'), $t('Все платежи в карточке клиента', 'Ҳамаи пардохтҳо дар корти мизоҷ')],
        [$t('Чтобы узнать остаток, звонят на склад', 'Барои донистани бақия ба анбор занг мезананд'), $t('Остатки по каждому складу на экране', 'Бақияи ҳар анбор дар экран')],
        [$t('Записи агента сверяют по памяти', 'Сабтҳои агентро аз ёд месанҷанд'), $t('Товар и деньги агента в его кабинете', 'Мол ва пули агент дар кабинети ӯ')],
      ] as [$bad, $good]): ?>
      <div class="cmp reveal"><p class="bad"><?= $icon('x') ?><span><?= $h($bad) ?></span></p><span class="to"><?= $icon('arrow') ?></span><p class="ok"><?= $icon('check') ?><span><?= $h($good) ?></span></p></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="sec tint">
  <div class="wrap">
    <?= $head($t('Возможности', 'Имкониятҳо'), $t('Шесть задач бизнеса — одна система', 'Шаш вазифаи тиҷорат — як система')) ?>
    <div class="cats">
      <?php foreach ($cats as $slug => $c): ?>
      <a class="cat reveal" href="/features/<?= $slug ?>"><?= $img($c['icon'], '', false, '120px', 'cat-ico') ?><span><strong><?= $h($c['name']) ?></strong><small><?= $h($c['short']) ?></small></span><?= $icon('arrow') ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="sec" id="invoices">
  <div class="wrap split">
    <div>
      <?= $head($t('Накладные и PDF', 'Фактура ва PDF'), $t('Накладная за пару минут', 'Фактура дар чанд дақиқа'), $cats['sales']['lead']) ?>
      <?= $list([$cats['sales']['items'][0], $cats['sales']['items'][4], $cats['sales']['items'][5]]) ?>
      <?= $btn('/features/sales', $t('Подробнее о продажах', 'Муфассал дар бораи фурӯш'), 'alt') ?>
    </div>
    <div class="stack"><?= $img('printer', $t('Накладная на листе A4 с QR-кодом', 'Фактура дар варақи A4 бо QR-код'), false, '(max-width:900px) 92vw, 520px', 'art') ?><?= $panels['sales'] ?></div>
  </div>
</section>

<section class="sec tint" id="debts">
  <div class="wrap split flip">
    <div>
      <?= $head($t('Долги и оплаты', 'Қарз ва пардохт'), $t('Каждая оплата уменьшает долг', 'Ҳар пардохт қарзро кам мекунад'), $cats['clients']['lead']) ?>
      <?= $list(array_slice($cats['clients']['items'], 0, 4)) ?>
      <?= $btn('/features/clients', $t('Подробнее о долгах', 'Муфассал дар бораи қарз'), 'alt') ?>
    </div>
    <div class="solo-panel"><?= $panels['clients'] ?></div>
  </div>
</section>

<section class="sec" id="stock">
  <div class="wrap split">
    <div>
      <?= $head($t('Склад', 'Анбор'), $t('Остатки и движение товара', 'Бақия ва ҳаракати мол'), $cats['warehouse']['lead']) ?>
      <?= $list(array_slice($cats['warehouse']['items'], 0, 4)) ?>
      <?= $btn('/features/warehouse', $t('Подробнее о складе', 'Муфассал дар бораи анбор'), 'alt') ?>
    </div>
    <div class="stack"><?= $img('shelves', $t('Стеллажи с цементом на складе', 'Рафҳои семент дар анбор'), false, '(max-width:900px) 92vw, 520px', 'art') ?><?= $panels['warehouse'] ?></div>
  </div>
</section>

<section class="sec tint" id="agents">
  <div class="wrap split flip">
    <div>
      <?= $head($t('Торговые агенты', 'Агентҳои савдо'), $t('Товар и деньги агента под контролем', 'Мол ва пули агент зери назорат'), $cats['agents']['lead']) ?>
      <?= $list(array_slice($cats['agents']['items'], 1, 4)) ?>
      <?= $btn('/features/agents', $t('Подробнее об агентах', 'Муфассал дар бораи агентҳо'), 'alt') ?>
    </div>
    <div class="stack photo"><?= $img('photo-agent', $t('Торговый агент с телефоном на складе', 'Агенти савдо бо телефон дар анбор'), false, '(max-width:900px) 92vw, 460px', 'art') ?><?= $panels['agents'] ?></div>
  </div>
</section>

<section class="sec" id="finance">
  <div class="wrap split">
    <div>
      <?= $head($t('Финансы и аналитика', 'Молия ва таҳлил'), $t('Прибыль без ручных таблиц', 'Фоида бе ҷадвалҳои дастӣ'), $cats['finance']['lead']) ?>
      <?= $list(array_slice($cats['finance']['items'], 0, 4)) ?>
      <?= $btn('/features/finance', $t('Подробнее о финансах', 'Муфассал дар бораи молия'), 'alt') ?>
    </div>
    <div class="stack"><?= $img('chart-3d', '', false, '(max-width:900px) 92vw, 520px', 'art') ?><?= $panels['finance'] ?></div>
  </div>
</section>

<section class="sec dark" id="telegram">
  <div class="wrap split">
    <div>
      <?= $head('Telegram Mini App', $t('CRM прямо в Telegram', 'CRM бевосита дар Telegram'), $t('Вход без пароля: откройте бота и нажмите «Открыть приложение».', 'Воридшавӣ бе парол: ботро кушоед ва «Кушодани барнома»-ро пахш кунед.')) ?>
      <?= $list([$t('Та же CRM на телефоне', 'Ҳамон CRM дар телефон'), $t('PDF накладной приходит в ваш чат', 'PDF-и фактура ба чати шумо меояд'), $t('Интерфейс CRM — на русском языке', 'Интерфейси CRM — бо забони русӣ')]) ?>
      <a class="btn light" href="<?= $h($botUrl) ?>"><?= $icon('send') ?><?= $t('Открыть Telegram', 'Кушодани Telegram') ?></a>
    </div>
    <div class="phone-scene">
      <div class="phone reveal" role="img" aria-label="<?= $t('Главный экран CRM в Telegram (пример)', 'Экрани асосии CRM дар Telegram (намуна)') ?>">
        <div class="ph-bar">SAVFIN · mini app</div><p class="ph-h">Главная</p>
        <div class="ph-cards"><span><small>Продажи</small><b>8 500 с.</b></span><span><small>Долг</small><b>2 000 с.</b></span><span><small>Накладные</small><b>1</b></span><span><small>Клиенты</small><b>1</b></span></div>
        <span class="ph-btn">+ Создать накладную</span>
        <div class="ph-nav"><i>Главная</i><i>Клиенты</i><i>Накладные</i><i>Отчёты</i><i>Ещё</i></div>
      </div>
      <?= $img('telegram', '', false, '(max-width:900px) 45vw, 260px', 'tg-art') ?>
    </div>
  </div>
</section>

<section class="sec" id="demo-section">
  <div class="wrap">
    <?= $head($t('Интерактивное демо', 'Намоиши интерактивӣ'), $t('Попробуйте без регистрации', 'Бе бақайдгирӣ санҷед'), $t('Измените количество, цену или оплату — долг пересчитается сразу.', 'Миқдор, нарх ё пардохтро иваз кунед — қарз дарҳол аз нав ҳисоб мешавад.')) ?>
    <?php require __DIR__ . '/_demo.php'; ?>
  </div>
</section>

<section class="sec tint" id="pricing">
  <div class="wrap">
    <?= $head($t('Тарифы', 'Тарифҳо'), $t('Простые цены в сомони', 'Нархҳои оддӣ бо сомонӣ'), $t('Оплата подтверждается вручную, автоматических списаний нет.', 'Пардохт дастӣ тасдиқ мешавад, гирифтани худкори пул нест.')) ?>
    <?php require __DIR__ . '/_plans.php'; ?>
  </div>
</section>

<section class="sec" id="learn">
  <div class="wrap split">
    <div>
      <?= $head($t('Обучение', 'Омӯзиш'), $t('Начните работу за три шага', 'Дар се қадам ба кор оғоз кунед')) ?>
      <ol class="steps"><li><b><?= $t('Войдите через Telegram', 'Тавассути Telegram ворид шавед') ?></b><span><?= $t('Откройте бота SAVFIN.', 'Боти SAVFIN-ро кушоед.') ?></span></li><li><b><?= $t('Создайте компанию', 'Ширкат созед') ?></b><span><?= $t('Название, телефон, логотип.', 'Ном, телефон, логотип.') ?></span></li><li><b><?= $t('Оформите накладную', 'Фактура созед') ?></b><span><?= $t('Клиент, товары, оплата.', 'Мизоҷ, мол, пардохт.') ?></span></li></ol>
      <?= $btn('/academy', $t('Все уроки', 'Ҳамаи дарсҳо'), 'alt') ?>
    </div>
    <div><?= $img('academy', '', false, '(max-width:900px) 80vw, 480px', 'art float') ?></div>
  </div>
</section>

<section class="sec tint">
  <div class="wrap faq-wrap">
    <?= $head('FAQ', $t('Вопросы предпринимателей', 'Саволҳои соҳибкорон')) ?>
    <div class="faqs reveal">
      <?= $faqItem($t('Можно попробовать бесплатно?', 'Ройгон санҷидан мумкин?'), $t("Да. Пробный период {$trialDays} дн., без автоматического списания.", "Бале. Давраи озмоишӣ {$trialDays} рӯз, бе гирифтани худкори пул.")) ?>
      <?= $faqItem($t('Нужно ли устанавливать программу?', 'Барнома насб кардан лозим?'), $t('Нет. SAVFIN открывается в Telegram и в браузере. Нужен интернет.', 'Не. SAVFIN дар Telegram ва браузер кушода мешавад. Интернет лозим аст.')) ?>
      <?= $faqItem($t('Как клиент получит накладную?', 'Мизоҷ фактураро чӣ тавр мегирад?'), $t('Отправьте PDF себе в Telegram и перешлите клиенту, поделитесь QR-ссылкой или распечатайте.', 'PDF-ро ба Telegram-и худ фиристода ба мизоҷ расонед, пайванди QR диҳед ё чоп кунед.')) ?>
      <?= $faqItem($t('Это кассовый аппарат?', 'Ин дастгоҳи кассавӣ аст?'), $t('Нет. SAVFIN не фискализирует чеки и не принимает онлайн-платежи — он ведёт учёт.', 'Не. SAVFIN чеки фискалӣ намебарорад ва пардохти онлайн қабул намекунад — танҳо ҳисоб мебарад.')) ?>
      <?= $faqItem($t('Что будет после окончания подписки?', 'Пас аз тамом шудани обуна чӣ мешавад?'), $t('Данные сохраняются и доступны для просмотра. Новые операции — после продления.', 'Маълумот нигоҳ дошта ва дида мешавад. Амалиёти нав — пас аз дароз кардан.')) ?>
    </div>
    <p class="center"><a href="/faq"><?= $t('Все вопросы', 'Ҳамаи саволҳо') ?></a></p>
  </div>
</section>
<?php require __DIR__ . '/_cta.php'; ?>
