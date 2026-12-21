<?php
require __DIR__ . '/_h.php';
use App\Services\SupportService as S;
use App\Services\SupportTelegram;
use App\Controllers\Admin\AdminAuthController as AA;
$v = static fn(string $f): int => (int)@filemtime(ROOT_DIR . '/public/assets/' . $f);
$canReply = AA::can('support');
$id = $t ? (int)$t['id'] : 0;
$ready = [
    'Приветствие' => ['ru' => 'Здравствуйте! Спасибо за обращение. Сейчас посмотрим.', 'tj' => 'Салом! Ташаккур барои муроҷиат. Ҳозир месанҷем.'],
    'Уточнить' => ['ru' => 'Пришлите, пожалуйста, скриншот и опишите, на каком шаге это происходит.', 'tj' => 'Лутфан скриншот фиристед ва нависед, ки дар кадом қадам чунин мешавад.'],
    'Решено' => ['ru' => 'Проблема решена. Проверьте, пожалуйста, и напишите, если что-то ещё не так.', 'tj' => 'Мушкилӣ ҳал шуд. Лутфан санҷед ва агар чизе монда бошад, нависед.'],
];
$lang = $t['lang'] ?? 'ru';
?>
<link rel="stylesheet" href="/assets/css/support-center.css?v=<?= $v('css/support-center.css') ?>">
<div class="sc-bar">
  <span>Непрочитанных: <b data-testid="unread-total" data-unread><?= (int)$unreadTotal ?></b></span>
  <?php if ($canReply): ?>
  <details class="sc-tg"<?= $newLink || !empty($link['pending_chat_id']) ? ' open' : '' ?>>
    <summary>Telegram-уведомления: <?= !empty($link['chat_id']) ? 'подключены' : 'не подключены' ?></summary>
    <div class="sc-pop">
    <?php if (SupportTelegram::botUrl() === ''): ?><p>Бот поддержки не настроен.</p>
    <?php else: ?>
      <?php if (!empty($link['chat_id'])): ?><p>Подключён: <b><?= $h($link['name']) ?></b></p><?php endif; ?>
      <?php if ($newLink): ?><p>1. Откройте одноразовую ссылку и нажмите Start:</p><p><a href="<?= $h($newLink) ?>" target="_blank" rel="noopener" data-testid="tg-link">Открыть бота</a></p><p>2. Вернитесь и обновите страницу для подтверждения.</p><?php endif; ?>
      <?php if (!empty($link['pending_chat_id'])): ?><p>Подключить аккаунт <b data-testid="tg-pending"><?= $h($link['pending_name']) ?></b>?</p>
        <form method="POST" action="/admin/support/telegram/confirm"><?= $csrf() ?><button type="submit" data-testid="tg-confirm">Это я, подтвердить</button></form><?php endif; ?>
      <form method="POST" action="/admin/support/telegram/link"><?= $csrf() ?><button type="submit" class="btn2" data-testid="tg-new">Создать ссылку</button></form>
      <?php if (!empty($link['chat_id'])): ?><form method="POST" action="/admin/support/telegram/unlink"><?= $csrf() ?><button type="submit" class="btn2">Отключить</button></form><?php endif; ?>
    <?php endif; ?>
    </div>
  </details>
  <?php endif; ?>
</div>

<div class="sc<?= $t ? ' has-ticket' : '' ?>" id="sc" data-ticket="<?= $id ?>">
  <section class="sc-left" aria-label="Обращения">
    <form class="sc-filters" method="GET" action="/admin/support">
      <input type="search" name="q" value="<?= $h($f['q']) ?>" placeholder="Поиск: имя, тема, номер" aria-label="Поиск">
      <select name="status" aria-label="Статус"><option value="">Все статусы</option><?php foreach (S::STATUS as $k => $label): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
      <select name="source" aria-label="Источник"><option value="">Все источники</option><?php foreach (S::SOURCES as $k => $label): ?><option value="<?= $k ?>" <?= $f['source'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
      <label><input type="checkbox" name="unread" value="1" <?= $f['unread'] ? 'checked' : '' ?>> Непрочитанные</label>
      <button type="submit">Найти</button>
    </form>
    <div class="sc-list" data-testid="tickets" id="sc-list"><?php require __DIR__ . '/_support_list.php'; ?></div>
  </section>

  <section class="sc-chat" aria-label="Переписка">
  <?php if (!$t): ?><p class="sc-empty">Выберите обращение слева.</p><?php else: ?>
    <header class="sc-head">
      <a class="sc-back" href="/admin/support">←</a>
      <div><b><?= $h($t['contact_name'] !== '' ? $t['contact_name'] : $t['company_name']) ?></b><small><?= $h(S::number($id)) ?> · <?= $h($t['subject']) ?> · <?= S::SOURCES[$t['source']] ?></small></div>
      <?php if ($canReply): ?><form method="POST" action="/admin/support/<?= $id ?>/status" data-testid="status-form"><?= $csrf() ?>
        <select name="status" aria-label="Статус обращения" data-autosubmit><?php foreach (S::STATUS as $k => $label): ?><option value="<?= $k ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select><button type="submit" class="btn2">OK</button></form>
      <?php else: ?><span class="badge"><?= S::STATUS[$t['status']] ?></span><?php endif; ?>
    </header>
    <div class="sc-msgs" id="sc-msgs" aria-live="polite"><?php require __DIR__ . '/_support_messages.php'; ?></div>
    <?php if ($t['source'] === 'site'): ?><p class="sc-note">Обращение с сайта: ответ в чат клиенту не доставляется. Свяжитесь по контакту <b><?= $h($t['contact']) ?></b> и запишите здесь результат.</p><?php endif; ?>
    <?php if ($canReply && $t['status'] !== 'closed'): ?>
    <form class="sc-compose" method="POST" action="/admin/support/<?= $id ?>/reply" enctype="multipart/form-data" data-testid="admin-reply">
      <?= $csrf() ?><input type="hidden" name="client_key" value="<?= bin2hex(random_bytes(16)) ?>">
      <div class="sc-tools">
        <label class="sc-attach">Файл<input type="file" name="file" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx,.mp3,.ogg,.mp4"></label>
        <span class="sc-filename"></span>
        <details class="sc-emoji"><summary>Emoji</summary><div><?php foreach (['🙂', '😊', '👍', '🙏', '✅', '❗', '📌', '📎', '⏳', '🎉', '🤝', '💬'] as $e): ?><button type="button" data-emoji="<?= $e ?>"><?= $e ?></button><?php endforeach; ?></div></details>
        <select data-ready aria-label="Готовые ответы"><option value="">Готовые ответы</option><?php foreach ($ready as $label => $texts): ?><option value="<?= $h($texts[$lang] ?? $texts['ru']) ?>"><?= $h($label) ?></option><?php endforeach; ?></select>
      </div>
      <div class="sc-row"><textarea name="body" rows="2" maxlength="3500" placeholder="Ответ…" aria-label="Ответ"></textarea><button type="submit">Отправить</button></div>
    </form>
    <?php elseif ($t['status'] === 'closed'): ?><p class="sc-note">Обращение закрыто. Чтобы ответить, смените статус.</p><?php endif; ?>
  <?php endif; ?>
  </section>

  <?php if ($t): ?>
  <aside class="sc-info" aria-label="Клиент">
    <h2>Клиент</h2>
    <div class="kv"><span>Имя</span><b><?= $h($t['contact_name'] ?: '—') ?></b></div>
    <?php if ($t['contact_username'] !== ''): ?><div class="kv"><span>Telegram</span><b><a href="https://t.me/<?= $h($t['contact_username']) ?>" target="_blank" rel="noopener">@<?= $h($t['contact_username']) ?></a></b></div><?php endif; ?>
    <?php if ($t['contact'] !== ''): ?><div class="kv"><span>Контакт</span><b><?= $h($t['contact']) ?></b></div><?php endif; ?>
    <div class="kv"><span>Язык</span><b><?= $t['source'] === 'crm' ? 'Русский' : ($t['lang'] === 'tj' ? 'Тоҷикӣ' : 'Русский') ?></b></div>
    <div class="kv"><span>Источник</span><b><?= S::SOURCES[$t['source']] ?></b></div>
    <h2>Компания</h2>
    <?php if (!$companies): ?><p class="sub">Не связана: личность в CRM не подтверждена.</p><?php endif; ?>
    <?php foreach ($companies as $c): ?>
      <div class="kv"><span><a href="/admin/companies/<?= (int)$c['id'] ?>"><?= $h($c['name']) ?></a></span><b><?= $h($c['role']) ?></b></div>
      <?php if (isset($subs[(int)$c['id']])): $s = $subs[(int)$c['id']]; ?><div class="kv" data-testid="tariff"><span>Тариф: <?= $s['plan'] === 'trial' ? 'пробный' : (int)$s['period_months'] . ' мес.' ?></span><b><?= $badge($s['state']) ?> <?= $d($s['ends_at']) ?></b></div><?php endif; ?>
    <?php endforeach; ?>
    <h2>Другие обращения</h2>
    <?php if (!$history): ?><p class="sub">Нет.</p><?php endif; ?>
    <?php foreach ($history as $x): ?><div class="kv"><span><a href="/admin/support/<?= (int)$x['id'] ?>"><?= $h(S::number((int)$x['id'])) ?></a> <?= $h($x['subject']) ?></span><b><?= S::STATUS[$x['status']] ?></b></div><?php endforeach; ?>
    <?php if ($t['company_id']): ?>
    <h2>Временный доступ</h2>
    <p class="sub">Только с согласия владельца. Открываются метаданные, без сумм, документов и паролей.</p>
    <?php foreach ($requests as $r): ?><div class="kv"><span><?= $h($r['admin_username']) ?> · <?= (int)$r['minutes'] ?> мин. · <?= $h($r['reason']) ?></span><b data-testid="access-status"><?= $r['live'] ? 'Открыт до ' . date('H:i', strtotime($r['expires_at'])) : ['pending' => 'Ждёт владельца', 'approved' => 'Истёк', 'denied' => 'Отклонён', 'revoked' => 'Отозван'][$r['status']] ?></b></div><?php endforeach; ?>
    <?php if ($canReply && $t['status'] !== 'closed'): ?>
    <form method="POST" action="/admin/support/<?= $id ?>/access" data-testid="access-form"><?= $csrf() ?><div class="field"><label for="ar">Причина</label><input id="ar" name="reason" maxlength="300" required></div>
      <div class="field"><label for="am">Срок</label><select id="am" name="minutes"><option value="15">15 минут</option><option value="30" selected>30 минут</option><option value="60">60 минут</option></select></div><button type="submit">Запросить доступ</button></form>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($diag): ?>
    <div data-testid="diagnostics"><h2>Диагностика (до <?= date('H:i', strtotime($diag['expires_at'])) ?>)</h2>
      <?php foreach ($diag['members'] as $m): ?><div class="kv"><span><?= $h($m['first_name']) ?> · <?= $h($m['role']) ?> · <?= $h($m['status']) ?></span><b><?= $dt($m['last_seen']) ?></b></div><?php endforeach; ?>
      <h2>Последние действия</h2><?php foreach ($diag['events'] as $e): ?><div class="kv"><span><?= $h($e['action']) ?></span><b><?= $dt($e['created_at']) ?></b></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
  </aside>
  <?php endif; ?>
</div>
<script src="/assets/js/support-center.js?v=<?= $v('js/support-center.js') ?>" defer></script>
