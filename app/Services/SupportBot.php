<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;

/** SAVFIN Support bot: one update in, replies out. Private chats only. Used by the webhook and by long polling. */
class SupportBot
{
    private const MENU = [
        'operator' => ['ru' => '💬 Написать оператору', 'tj' => '💬 Навиштан ба оператор'],
        'tech' => ['ru' => '🛠 Техническая проблема', 'tj' => '🛠 Мушкилии техникӣ'],
        'billing' => ['ru' => '💳 Тарифы и оплата', 'tj' => '💳 Тарифҳо ва пардохт'],
        'lessons' => ['ru' => '📚 Уроки', 'tj' => '📚 Дарсҳои истифода'],
        'faq' => ['ru' => '❓ Частые вопросы', 'tj' => '❓ Саволҳои маъмул'],
        'tickets' => ['ru' => '📋 Мои обращения', 'tj' => '📋 Муроҷиатҳои ман'],
        'language' => ['ru' => '🌐 Сменить язык', 'tj' => '🌐 Иваз кардани забон'],
    ];

    private const T = [
        'choose' => ['ru' => 'Выберите действие в меню ниже.', 'tj' => 'Амалро аз менюи поён интихоб кунед.'],
        'subject' => ['ru' => 'Напишите коротко тему обращения.', 'tj' => 'Мавзӯи муроҷиатро мухтасар нависед.'],
        'message' => ['ru' => 'Опишите вопрос одним или несколькими сообщениями. Можно отправить фото, скриншот, голосовое, видео или документ.',
            'tj' => 'Саволро бо як ё якчанд паём баён кунед. Сурат, скриншот, паёми овозӣ, видео ё ҳуҷҷат фиристодан мумкин аст.'],
        'created' => ['ru' => "Обращение №%s принято.\nНаш специалист ответит вам.", 'tj' => "Муроҷиати №%s қабул шуд.\nМутахассиси мо ба шумо ҷавоб медиҳад."],
        'continue' => ['ru' => 'Напишите сообщение — оно добавится в обращение №%s.', 'tj' => 'Паём нависед — он ба муроҷиати №%s илова мешавад.'],
        'added' => ['ru' => '✓ Добавлено в обращение №%s', 'tj' => '✓ Ба муроҷиати №%s илова шуд'],
        'menu_hint' => ['ru' => 'Чтобы написать нам, нажмите «💬 Написать оператору».', 'tj' => 'Барои навиштан ба мо «💬 Навиштан ба оператор»-ро пахш кунед.'],
        'slow' => ['ru' => 'Слишком много сообщений. Подождите минуту.', 'tj' => 'Паёмҳо аз ҳад зиёданд. Як дақиқа интизор шавед.'],
        'too_many' => ['ru' => 'Слишком много новых обращений. Повторите позже.', 'tj' => 'Муроҷиатҳои нав зиёданд. Дертар такрор кунед.'],
        'f_size' => ['ru' => 'Файл слишком большой (до 20 МБ).', 'tj' => 'Файл аз ҳад калон аст (то 20 МБ).'],
        'f_type' => ['ru' => 'Этот формат не поддерживается. Отправьте фото, голосовое, видео, PDF, Word, Excel, TXT или ZIP.', 'tj' => 'Ин формат дастгирӣ намешавад. Сурат, паёми овозӣ, видео, PDF, Word, Excel, TXT ё ZIP фиристед.'],
        'f_download' => ['ru' => 'Не удалось получить файл. Отправьте ещё раз.', 'tj' => 'Файл қабул нашуд. Бори дигар фиристед.'],
        'none' => ['ru' => 'У вас пока нет обращений.', 'tj' => 'Шумо ҳоло муроҷиат надоред.'],
        'your' => ['ru' => 'Ваши обращения:', 'tj' => 'Муроҷиатҳои шумо:'],
        'reopen' => ['ru' => 'Открыть снова', 'tj' => 'Аз нав кушодан'],
        'close' => ['ru' => 'Закрыть обращение', 'tj' => 'Пӯшидани муроҷиат'],
        'closed' => ['ru' => 'Обращение №%s закрыто. Спасибо!', 'tj' => 'Муроҷиати №%s пӯшида шуд. Ташаккур!'],
        'write_billing' => ['ru' => 'Задать вопрос об оплате', 'tj' => 'Савол дар бораи пардохт'],
        'more' => ['ru' => 'Открыть на сайте', 'tj' => 'Кушодан дар сайт'],
    ];

    private const STATUS_TJ = ['open' => 'Нав', 'in_progress' => 'Дар кор', 'answered' => 'Ҷавоб дода шуд', 'resolved' => 'Ҳал шуд', 'closed' => 'Пӯшида'];
    private const STATUS_RU = ['open' => 'Новое', 'in_progress' => 'В работе', 'answered' => 'Есть ответ', 'resolved' => 'Решено', 'closed' => 'Закрыто'];

    private const FAQ = [
        ['q' => ['ru' => 'Как оформить накладную?', 'tj' => 'Фактураро чӣ тавр созам?'], 'a' => ['ru' => 'Нажмите «+», выберите клиента и товары, укажите оплату и сохраните.', 'tj' => '«+»-ро пахш кунед, мизоҷ ва молро интихоб, пардохтро нишон дода сабт кунед.']],
        ['q' => ['ru' => 'Как оформить возврат?', 'tj' => 'Баргардониро чӣ тавр сабт кунам?'], 'a' => ['ru' => 'Откройте накладную и в разделе возврата укажите количество по каждой позиции.', 'tj' => 'Фактураро кушоед ва дар қисми баргардонӣ миқдори ҳар молро нависед.']],
        ['q' => ['ru' => 'Как принять оплату долга?', 'tj' => 'Пардохти қарзро чӣ тавр қабул кунам?'], 'a' => ['ru' => 'Долг появляется из накладной. Оплату примите в разделе «Долги».', 'tj' => 'Қарз аз фактура пайдо мешавад. Пардохтро дар бахши «Долги» қабул кунед.']],
        ['q' => ['ru' => 'Если подписка истекла?', 'tj' => 'Агар обуна тамом шавад?'], 'a' => ['ru' => 'Данные сохраняются и доступны для просмотра; новые операции блокируются до продления.', 'tj' => 'Маълумот нигоҳ дошта ва дида мешавад; амалиётҳои нав то дарозкунӣ баста мешаванд.']],
        ['q' => ['ru' => 'Работает ли без интернета?', 'tj' => 'Бе интернет кор мекунад?'], 'a' => ['ru' => 'Нет, для работы нужен интернет.', 'tj' => 'Не, барои кор интернет лозим аст.']],
    ];

    private const LESSONS = [
        ['ru' => ['Начало работы', 'Откройте бота SAVFIN → «Открыть приложение» → заполните название компании, имя и телефон.'], 'tj' => ['Оғози кор', 'Боти SAVFIN-ро кушоед → «Открыть приложение» → номи ширкат, ном ва телефонро пур кунед.']],
        ['ru' => ['Добавить товар', '«Товары» → «+ Добавить» → название, единица и цены → «Добавить товар».'], 'tj' => ['Илова кардани мол', '«Товары» → «+ Добавить» → ном, воҳид ва нархҳо → «Добавить товар».']],
        ['ru' => ['Добавить клиента', '«Клиенты» → «+ Добавить» → имя и телефон → сохранить.'], 'tj' => ['Илова кардани мизоҷ', '«Клиенты» → «+ Добавить» → ном ва телефон → сабт.']],
        ['ru' => ['Создать накладную', '«+» → клиент → товары и скидка → оплата → сохранить.'], 'tj' => ['Сохтани фактура', '«+» → мизоҷ → мол ва тахфиф → пардохт → сабт.']],
        ['ru' => ['Принять оплату долга', '«Долги» → клиент → сумма и способ → «Принять».'], 'tj' => ['Қабули пардохти қарз', '«Долги» → мизоҷ → маблағ ва тарз → «Принять».']],
        ['ru' => ['Подключить агента', '«Агенты» → «+ Добавить агента» → отправьте ссылку-приглашение → назначьте клиентов и передайте товар.'], 'tj' => ['Пайваст кардани агент', '«Агенты» → «+ Добавить агента» → пайванди даъватро фиристед → мизоҷонро вобаста ва молро супоред.']],
    ];

    private array $u;
    private int $chat;

    /** Returns false when the update was already processed. A crash releases the update so Telegram can resend it. */
    public static function handle(array $update): bool
    {
        $id = (int)($update['update_id'] ?? 0);
        if ($id <= 0) { return false; }
        $db = Database::getInstance();
        $st = $db->prepare('INSERT IGNORE INTO support_bot_updates (update_id) VALUES (?)');
        $st->execute([$id]);
        if ($st->rowCount() !== 1) { return false; }
        if (random_int(1, 100) === 1) { $db->exec('DELETE FROM support_bot_updates WHERE created_at < NOW() - INTERVAL 7 DAY'); }
        try {
            (new self())->route($update);
        } catch (\Throwable $e) {
            $db->prepare('DELETE FROM support_bot_updates WHERE update_id = ?')->execute([$id]);
            throw $e;
        }
        return true;
    }

    private function route(array $update): void
    {
        $cb = $update['callback_query'] ?? null;
        $msg = $cb['message'] ?? $update['message'] ?? null;
        $from = $cb['from'] ?? $msg['from'] ?? null;
        if (!$msg || !$from || !empty($from['is_bot']) || ($msg['chat']['type'] ?? '') !== 'private') { return; }
        $this->chat = (int)$msg['chat']['id'];
        $this->load($from);
        $limit = (new RateLimiter())->consume('support-bot:' . $this->u['tg_user_id'], 20, 60);
        if (!$limit['allowed']) {
            // One warning a minute, not one per flooded message.
            if ((new RateLimiter())->consume('support-slow:' . $this->u['tg_user_id'], 1, 60)['allowed']) { $this->say($this->t('slow')); }
            return;
        }
        if ($cb) {
            SupportTelegram::call('answerCallbackQuery', ['callback_query_id' => (string)$cb['id']]);
            $this->callback((string)($cb['data'] ?? ''));
            return;
        }
        $text = trim((string)($msg['text'] ?? ''));
        if (preg_match('~^/start(?:@\w+)?(?:\s+adm_([a-f0-9]{32}))?~', $text, $m)) {
            if (!empty($m[1])) { $this->linkAdmin($m[1], $from); return; }
            $this->set(['state' => '']);
            $this->askLanguage();
            return;
        }
        if ($this->u['lang'] === null) { $this->askLanguage(); return; }
        if ($text === '/language') { $this->askLanguage(); return; }
        if ($text === '/tickets') { $this->tickets(); return; }
        foreach (self::MENU as $key => $labels) {
            if (in_array($text, $labels, true)) { $this->menu($key); return; }
        }
        $this->content($msg, $text);
    }

    private function load(array $from): void
    {
        $db = Database::getInstance();
        $db->prepare('INSERT INTO support_bot_users (tg_user_id, chat_id, first_name, username) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE chat_id = VALUES(chat_id), first_name = VALUES(first_name), username = VALUES(username)')
           ->execute([(int)$from['id'], $this->chat, mb_substr(trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')), 0, 120), mb_substr((string)($from['username'] ?? ''), 0, 64)]);
        $st = $db->prepare('SELECT * FROM support_bot_users WHERE tg_user_id = ?');
        $st->execute([(int)$from['id']]);
        $this->u = $st->fetch();
    }

    private function set(array $fields): void
    {
        $cols = implode(', ', array_map(static fn($k) => "`{$k}` = ?", array_keys($fields)));
        Database::getInstance()->prepare("UPDATE support_bot_users SET {$cols} WHERE tg_user_id = ?")->execute([...array_values($fields), $this->u['tg_user_id']]);
        $this->u = $fields + $this->u;
    }

    private function lang(): string
    {
        return $this->u['lang'] === 'tj' ? 'tj' : 'ru';
    }

    private function t(string $key, string ...$args): string
    {
        $s = self::T[$key][$this->lang()];
        return $args ? vsprintf($s, $args) : $s;
    }

    private function say(string $text, array $markup = []): void
    {
        SupportTelegram::send($this->chat, $text, $markup);
    }

    private function keyboard(): array
    {
        $l = $this->lang();
        $b = static fn(string $k) => ['text' => self::MENU[$k][$l]];
        return ['keyboard' => [[$b('operator')], [$b('tech'), $b('billing')], [$b('lessons'), $b('faq')], [$b('tickets'), $b('language')]], 'resize_keyboard' => true, 'is_persistent' => true];
    }

    private static function buttons(array $rows): array
    {
        return ['inline_keyboard' => array_map(static fn(array $b) => [['text' => $b[0]] + (str_starts_with($b[1], 'https://') ? ['url' => $b[1]] : ['callback_data' => $b[1]])], $rows)];
    }

    private function askLanguage(): void
    {
        $this->say("Хуш омадед ба SAVFIN Support! 👋\n\nМо барои кӯмак ба шумо омодаем.\nЛутфан забонро интихоб кунед.\n\nЗдравствуйте! Выберите язык.",
            self::buttons([['🇹🇯 Тоҷикӣ', 'lang:tj'], ['🇷🇺 Русский', 'lang:ru']]));
    }

    private function callback(string $data): void
    {
        [$kind, $arg] = array_pad(explode(':', $data, 2), 2, '');
        if ($kind === 'lang' && ($arg === 'tj' || $arg === 'ru')) {
            $this->set(['lang' => $arg, 'state' => '']);
            $this->say($this->t('choose'), $this->keyboard());
            return;
        }
        if ($this->u['lang'] === null) { $this->askLanguage(); return; }
        if ($kind === 'faq' && isset(self::FAQ[(int)$arg])) {
            $f = self::FAQ[(int)$arg];
            $this->say('❓ ' . $f['q'][$this->lang()] . "\n\n" . $f['a'][$this->lang()]);
        } elseif ($kind === 'lesson' && isset(self::LESSONS[(int)$arg])) {
            [$title, $body] = self::LESSONS[(int)$arg][$this->lang()];
            $this->say('📚 ' . $title . "\n\n" . $body, $this->siteButton('/academy'));
        } elseif ($kind === 'billing') {
            $this->start('billing');
        } elseif (in_array($kind, ['ticket', 'close', 'reopen'], true) && ($t = $this->ownTicket((int)$arg))) {
            $this->ticket($kind, $t);
        }
    }

    private function siteButton(string $path): array
    {
        $host = (string)($_ENV['MARKETING_HOST'] ?? '');
        $url = ($host !== '' ? 'https://' . $host : rtrim((string)($_ENV['APP_URL'] ?? ''), '/')) . $path . '?lang=' . $this->lang();
        return preg_match('~^https://(?!localhost|127\.)[^/]+\.[a-z]{2,}/~i', $url) ? self::buttons([[$this->t('more'), $url]]) : [];
    }

    private function menu(string $key): void
    {
        $l = $this->lang();
        if ($key === 'operator' || $key === 'tech') {
            $this->start($key === 'tech' ? 'tech' : 'general');
            return;
        }
        $this->set(['state' => '']);
        if ($key === 'tickets') {
            $this->tickets();
        } elseif ($key === 'language') {
            $this->askLanguage();
        } elseif ($key === 'faq') {
            $this->say(self::MENU['faq'][$l], self::buttons(array_map(static fn($i, $f) => [$f['q'][$l], 'faq:' . $i], array_keys(self::FAQ), self::FAQ)));
        } elseif ($key === 'lessons') {
            $this->say(self::MENU['lessons'][$l], self::buttons(array_map(static fn($i, $x) => [$x[$l][0], 'lesson:' . $i], array_keys(self::LESSONS), self::LESSONS)));
        } else {
            // Prices and payment details are the ones set in Super Admin; nothing is made up here.
            $text = self::MENU['billing'][$l] . "\n\n";
            foreach (BillingService::plans(true) as $p) {
                $text .= '• ' . (int)$p['months'] . ($l === 'tj' ? ' моҳ — ' : ' мес. — ') . rtrim(rtrim(number_format((float)$p['price_som'], 2, '.', ' '), '0'), '.') . " с.\n";
            }
            $how = BillingService::setting('payment_instructions');
            if ($how !== '') { $text .= "\n" . $how; }
            $this->say(trim($text), self::buttons([[$this->t('write_billing'), 'billing:new']]));
        }
    }

    /** "Write to operator": continues the open request, otherwise collects topic and first message. */
    private function start(string $topic): void
    {
        $open = $this->current();
        if ($open) {
            $this->set(['state' => '']);
            $this->say($this->t('continue', SupportService::number((int)$open['id'])), self::buttons([[$this->t('close'), 'close:' . $open['id']]]));
            return;
        }
        $this->set(['state' => $topic === 'general' ? 'subject' : 'message', 'draft_topic' => $topic, 'draft_subject' => '', 'ticket_id' => null]);
        $this->say($this->t($topic === 'general' ? 'subject' : 'message'), $this->keyboard());
    }

    /** The request further messages belong to: the selected one, while it is not closed. */
    private function current(): ?array
    {
        $t = $this->u['ticket_id'] ? $this->ownTicket((int)$this->u['ticket_id']) : null;
        return $t && $t['status'] !== 'closed' ? $t : null;
    }

    private function ownTicket(int $id): ?array
    {
        $st = Database::getInstance()->prepare('SELECT * FROM support_tickets WHERE id = ? AND tg_user_id = ?');
        $st->execute([$id, $this->u['tg_user_id']]);
        return $st->fetch() ?: null;
    }

    private function tickets(): void
    {
        $st = Database::getInstance()->prepare('SELECT id, subject, status FROM support_tickets WHERE tg_user_id = ? ORDER BY id DESC LIMIT 10');
        $st->execute([$this->u['tg_user_id']]);
        $rows = $st->fetchAll();
        if (!$rows) { $this->say($this->t('none'), $this->keyboard()); return; }
        $names = $this->lang() === 'tj' ? self::STATUS_TJ : self::STATUS_RU;
        $this->say($this->t('your'), self::buttons(array_map(static fn($r) => [
            '№' . SupportService::number((int)$r['id']) . ' · ' . $names[$r['status']] . ' · ' . mb_substr($r['subject'], 0, 30), 'ticket:' . $r['id']], $rows)));
    }

    private function ticket(string $action, array $t): void
    {
        $id = (int)$t['id'];
        $no = SupportService::number($id);
        if ($action === 'close') {
            SupportService::close($id);
            $this->set(['state' => '', 'ticket_id' => null]);
            $this->say($this->t('closed', $no), $this->keyboard());
            return;
        }
        if ($action === 'reopen') {
            SupportService::setStatus($id, 'open');
            $t['status'] = 'open';
        }
        if (in_array($t['status'], ['closed', 'resolved'], true)) {
            $this->say('№' . $no . ' · ' . $t['subject'], self::buttons([[$this->t('reopen'), 'reopen:' . $id]]));
            return;
        }
        $this->set(['state' => '', 'ticket_id' => $id]);
        $st = Database::getInstance()->prepare('SELECT author_type, body, kind FROM support_messages WHERE ticket_id = ? ORDER BY id DESC LIMIT 5');
        $st->execute([$id]);
        $text = '№' . $no . ' · ' . $t['subject'] . "\n";
        foreach (array_reverse($st->fetchAll()) as $m) {
            $text .= "\n" . ($m['author_type'] === 'admin' ? '💬 SAVFIN: ' : '👤 ') . ($m['body'] !== '' ? mb_substr($m['body'], 0, 300) : '📎');
        }
        $this->say($text . "\n\n" . $this->t('continue', $no), self::buttons([[$this->t('close'), 'close:' . $id]]));
    }

    /** A text or file that is not a menu button. */
    private function content(array $msg, string $text): void
    {
        $text = $text !== '' ? $text : trim((string)($msg['caption'] ?? ''));
        $text = mb_substr($text, 0, 4000);
        $media = $this->media($msg);
        if ($text === '' && !$media) { $this->say($this->t('f_type')); return; }

        if ($this->u['state'] === 'subject' && !$media) {
            if (mb_strlen($text) < 3) { $this->say($this->t('subject')); return; }
            $this->set(['state' => 'message', 'draft_subject' => mb_substr($text, 0, 150)]);
            $this->say($this->t('message'));
            return;
        }
        $ticket = $this->u['state'] === '' ? $this->current() : null;
        $drafting = $this->u['state'] === 'message' || $this->u['state'] === 'subject';
        if (!$ticket && !$drafting) { $this->say($this->t('menu_hint'), $this->keyboard()); return; }
        if (!$ticket && !(new RateLimiter())->consume('support-new:' . $this->u['tg_user_id'], 5, 3600)['allowed']) { $this->say($this->t('too_many')); return; }

        $file = null;
        if ($media) {
            try {
                if ($media['size'] > SupportTelegram::MAX_FILE) { throw new \RuntimeException('size'); }
                if (SupportTelegram::mimeFor($media['name']) === null) { throw new \RuntimeException('type'); }
                $file = SupportTelegram::store(SupportTelegram::download($media['id']), $media['name']) + ['kind' => $media['kind']];
            } catch (\RuntimeException $e) {
                Logger::info('Support attachment refused', ['reason' => $e->getMessage()]);
                $this->say($this->t(in_array($e->getMessage(), ['size', 'type'], true) ? 'f_' . $e->getMessage() : 'f_download'));
                return;
            }
        }

        $name = $this->u['first_name'] !== '' ? $this->u['first_name'] : 'Telegram';
        $new = !$ticket;
        if ($new) {
            $st = Database::getInstance()->prepare('SELECT id FROM users WHERE telegram_id = ?');
            $st->execute([$this->u['tg_user_id']]);
            $topic = $this->u['draft_topic'];
            $subject = $this->u['draft_subject'] !== '' ? $this->u['draft_subject'] : ($topic === 'general' && $text !== '' ? mb_substr(strtok($text, "\n"), 0, 80) : '');
            $id = SupportService::createExternal(['source' => 'telegram', 'topic' => $topic, 'lang' => $this->lang(), 'subject' => $subject,
                'user_id' => $st->fetchColumn() ?: null, 'tg_user_id' => $this->u['tg_user_id'], 'tg_chat_id' => $this->chat,
                'contact_name' => $name, 'contact_username' => $this->u['username']]);
        } else {
            $id = (int)$ticket['id'];
        }
        SupportService::addMessage($id, 'tenant', $name, $text, $file ?? []);
        $this->set(['state' => '', 'ticket_id' => $id, 'draft_subject' => '']);
        $this->say($this->t($new ? 'created' : 'added', SupportService::number($id)), $new ? $this->keyboard() : []);
        if ($new) { SupportTelegram::notifyNew($id, $this->u['draft_topic'], 'telegram'); }
    }

    private function media(array $m): ?array
    {
        $pick = static fn(string $kind, array $f, string $name) => ['kind' => $kind, 'id' => (string)$f['file_id'], 'size' => (int)($f['file_size'] ?? 0), 'name' => $name];
        if (!empty($m['photo'])) { return $pick('photo', end($m['photo']), 'photo.jpg'); }
        if (!empty($m['voice'])) { return $pick('voice', $m['voice'], 'voice.ogg'); }
        if (!empty($m['video'])) { return $pick('video', $m['video'], (string)($m['video']['file_name'] ?? 'video.mp4')); }
        if (!empty($m['video_note'])) { return $pick('video', $m['video_note'], 'video.mp4'); }
        if (!empty($m['audio'])) { return $pick('voice', $m['audio'], (string)($m['audio']['file_name'] ?? 'audio.mp3')); }
        if (!empty($m['document'])) { return $pick('document', $m['document'], (string)($m['document']['file_name'] ?? 'file')); }
        return null;
    }

    /** One-time link from the console: it only records who opened it; the admin then confirms in the console. */
    private function linkAdmin(string $token, array $from): void
    {
        $name = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')) . (!empty($from['username']) ? ' (@' . $from['username'] . ')' : '');
        $st = Database::getInstance()->prepare('UPDATE support_admin_links SET token_hash = NULL, pending_chat_id = ?, pending_name = ? WHERE token_hash = ? AND token_expires_at > NOW()');
        $st->execute([$this->chat, mb_substr($name, 0, 150), hash('sha256', $token)]);
        SupportTelegram::send($this->chat, $st->rowCount() === 1
            ? "Қадами охирин: дар Super Admin → Дастгирӣ пайвастро тасдиқ кунед.\n\nОсталось подтвердить подключение в Super Admin → Поддержка."
            : "Пайванд нодуруст ё кӯҳна аст.\nСсылка недействительна или уже использована.");
    }
}
