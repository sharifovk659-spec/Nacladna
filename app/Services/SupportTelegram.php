<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;

/**
 * The separate support bot (SUPPORT_BOT_*): Bot API transport, attachment storage, outbound delivery with retry
 * and admin alerts. It never reads or writes the settings of the main SAVFIN bot.
 */
class SupportTelegram
{
    public const MAX_FILE = 20 * 1024 * 1024;   // Bot API getFile limit
    public const MAX_UPLOAD = 10 * 1024 * 1024; // operator attachments
    private const MAX_ATTEMPTS = 5;

    /** Attachment types that are stored; everything else is refused. */
    private const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4',
        'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm',
        'pdf' => 'application/pdf', 'txt' => 'text/plain', 'csv' => 'text/csv', 'zip' => 'application/zip',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];
    private const INLINE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'video/mp4', 'video/webm'];

    public static function token(): string
    {
        $t = trim((string)($_ENV['SUPPORT_BOT_TOKEN'] ?? ''));
        return preg_match('/^\d{3,}:[A-Za-z0-9_-]{10,}$/', $t) ? $t : '';
    }

    public static function username(): string
    {
        $u = ltrim(trim((string)($_ENV['SUPPORT_BOT_USERNAME'] ?? '')), '@');
        return preg_match('/^[A-Za-z0-9_]{5,32}$/', $u) ? $u : '';
    }

    public static function botUrl(): string
    {
        return self::username() === '' ? '' : 'https://t.me/' . self::username();
    }

    /** Tests point the transport at a local fake; never honoured in production. */
    private static function apiBase(): string
    {
        $base = (string)($_ENV['SUPPORT_TELEGRAM_API_BASE'] ?? '');
        if ($base !== '' && ($_ENV['APP_ENV'] ?? 'production') !== 'production' && str_starts_with($base, 'http://127.0.0.1:')) { return $base; }
        return 'https://api.telegram.org';
    }

    /** @return array{ok:bool,result:mixed,error:string,retry:bool,wait:int} */
    public static function call(string $method, array $params = [], int $timeout = 15): array
    {
        $fail = static fn(string $e, bool $retry, int $wait = 0): array => ['ok' => false, 'result' => null, 'error' => $e, 'retry' => $retry, 'wait' => $wait];
        $token = self::token();
        if ($token === '') { return $fail('Бот поддержки не настроен', false); }
        $file = false;
        foreach ($params as $k => $v) {
            if ($v instanceof \CURLFile) { $file = true; } elseif (is_array($v)) { $params[$k] = json_encode($v, JSON_UNESCAPED_UNICODE); }
        }
        $curl = curl_init(self::apiBase() . '/bot' . $token . '/' . $method);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 7, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_POSTFIELDS => $file ? $params : http_build_query($params)]);
        $raw = curl_exec($curl);
        $errno = curl_errno($curl);
        if ($raw === false) {
            // Retry only when nothing can have reached Telegram; after a timeout the message may already be delivered.
            return $fail('Нет связи с Telegram (curl ' . $errno . ')', in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR], true));
        }
        $j = json_decode((string)$raw, true);
        if (!is_array($j)) { return $fail('Некорректный ответ Telegram', false); }
        if (!empty($j['ok'])) { return ['ok' => true, 'result' => $j['result'] ?? null, 'error' => '', 'retry' => false, 'wait' => 0]; }
        $code = (int)($j['error_code'] ?? 0);
        $desc = str_replace($token, '***', mb_substr((string)($j['description'] ?? 'Ошибка Telegram'), 0, 180));
        return $fail($desc, $code === 429 || $code >= 500, (int)($j['parameters']['retry_after'] ?? 0));
    }

    public static function send(int $chatId, string $text, array $markup = []): array
    {
        return self::call('sendMessage', ['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4096), 'disable_web_page_preview' => 'true']
            + ($markup ? ['reply_markup' => $markup] : []));
    }

    // ---- attachments (outside public/) ----

    public static function dir(): string
    {
        return ROOT_DIR . '/storage/support';
    }

    public static function mimeFor(string $name): ?string
    {
        return self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
    }

    public static function inline(string $mime): bool
    {
        return in_array($mime, self::INLINE, true);
    }

    /**
     * Checks type and size and stores the bytes under a random name.
     * @return array{file_path:string,file_name:string,file_mime:string,file_size:int}
     */
    public static function store(string $bytes, string $name, int $max = self::MAX_FILE): array
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', basename(str_replace('\\', '/', $name))) ?? '', ' .');
        $name = mb_substr($name, -120) ?: 'file';
        $mime = self::mimeFor($name);
        if ($mime === null) { throw new \RuntimeException('type'); }
        if ($bytes === '' || strlen($bytes) > $max) { throw new \RuntimeException('size'); }
        // The content must match the extension for the types a browser would render.
        $real = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if (str_starts_with($mime, 'image/') && $real !== $mime) {
            if (!in_array($real, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) { throw new \RuntimeException('type'); }
            $mime = $real; // a picture saved under another picture's extension
        }
        if (preg_match('/php|html|javascript|x-dosexec|x-executable|x-sharedlib|svg/', $real)) { throw new \RuntimeException('type'); }
        $sub = date('Ym');
        $dir = self::dir() . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) { throw new \RuntimeException('storage'); }
        $rel = $sub . '/' . bin2hex(random_bytes(16)) . '.bin';
        if (file_put_contents(self::dir() . '/' . $rel, $bytes, LOCK_EX) === false) { throw new \RuntimeException('storage'); }
        return ['file_path' => $rel, 'file_name' => $name, 'file_mime' => $mime, 'file_size' => strlen($bytes)];
    }

    /** Downloads a file a client sent to the bot. */
    public static function download(string $fileId): string
    {
        $r = self::call('getFile', ['file_id' => $fileId]);
        if (!$r['ok'] || empty($r['result']['file_path'])) { throw new \RuntimeException((int)($r['result']['file_size'] ?? 0) > self::MAX_FILE || str_contains($r['error'], 'too big') ? 'size' : 'download'); }
        $path = (string)$r['result']['file_path'];
        if (str_contains($path, '..')) { throw new \RuntimeException('download'); }
        $curl = curl_init(self::apiBase() . '/file/bot' . self::token() . '/' . str_replace('%2F', '/', rawurlencode($path)));
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 7, CURLOPT_TIMEOUT => 60,
            CURLOPT_NOPROGRESS => false, CURLOPT_PROGRESSFUNCTION => static fn($c, $total, $now) => $now > self::MAX_FILE ? 1 : 0]);
        $bytes = curl_exec($curl);
        if ($bytes === false || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) { throw new \RuntimeException('download'); }
        return $bytes;
    }

    /** Streams a stored attachment. The caller has already checked that this viewer may see the message. */
    public static function serve(array $message): void
    {
        $rel = (string)($message['file_path'] ?? '');
        $path = self::dir() . '/' . $rel;
        if (!preg_match('~^\d{6}/[a-f0-9]{32}\.bin$~', $rel) || !is_file($path)) {
            http_response_code(404);
            echo 'File not found';
            return;
        }
        $mime = (string)$message['file_mime'];
        header('Content-Type: ' . (self::inline($mime) ? $mime : 'application/octet-stream'));
        header('Content-Disposition: ' . (self::inline($mime) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode((string)$message['file_name']));
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        readfile($path);
    }

    // ---- delivery of operator replies ----

    /** Sends one queued reply. The row is claimed first, so two processes cannot send it twice. */
    public static function deliver(int $messageId): void
    {
        $db = Database::getInstance();
        $claim = $db->prepare("UPDATE support_messages SET delivery='sending', attempts=attempts+1, next_attempt_at=NOW() WHERE id=? AND delivery='pending'");
        $claim->execute([$messageId]);
        if ($claim->rowCount() !== 1) { return; }
        $st = $db->prepare('SELECT m.*, t.tg_chat_id, t.lang FROM support_messages m JOIN support_tickets t ON t.id = m.ticket_id WHERE m.id = ?');
        $st->execute([$messageId]);
        $m = $st->fetch();
        $head = ($m['lang'] === 'tj' ? '💬 Ҷавоби дастгирӣ' : '💬 Ответ поддержки') . ' · №' . SupportService::number((int)$m['ticket_id']);
        $text = $head . "\n\n" . $m['body'];
        $chat = (int)$m['tg_chat_id'];
        if ($m['kind'] === 'text') {
            $r = self::send($chat, $text);
        } else {
            $path = self::dir() . '/' . $m['file_path'];
            [$method, $field] = $m['kind'] === 'photo' ? ['sendPhoto', 'photo'] : ['sendDocument', 'document'];
            $r = is_file($path)
                ? self::call($method, ['chat_id' => $chat, 'caption' => mb_substr(trim($text), 0, 1024), $field => new \CURLFile($path, (string)$m['file_mime'], (string)$m['file_name'])], 60)
                : ['ok' => false, 'error' => 'Файл не найден', 'retry' => false, 'wait' => 0];
        }
        if ($r['ok']) {
            $db->prepare("UPDATE support_messages SET delivery='sent', error=NULL, next_attempt_at=NULL WHERE id=?")->execute([$messageId]);
            return;
        }
        $again = $r['retry'] && (int)$m['attempts'] < self::MAX_ATTEMPTS;
        $wait = max((int)$r['wait'], 15 * (2 ** max(0, (int)$m['attempts'] - 1)));
        $db->prepare('UPDATE support_messages SET delivery=?, error=?, next_attempt_at = NOW() + INTERVAL ? SECOND WHERE id=?')
           ->execute([$again ? 'pending' : 'failed', mb_substr((string)$r['error'], 0, 200), $wait, $messageId]);
        Logger::error('Support reply not delivered', ['message_id' => $messageId, 'error' => $r['error'], 'retry' => $again]);
    }

    /** Called by the worker and while the support console is open. */
    public static function retryDue(int $limit = 5): void
    {
        if (self::token() === '') { return; }
        $db = Database::getInstance();
        // A process that died mid-send leaves the row in 'sending': show it as failed, never resend blindly.
        $db->exec("UPDATE support_messages SET delivery='failed', error='Отправка прервана — проверьте чат и повторите вручную' WHERE delivery='sending' AND next_attempt_at < NOW() - INTERVAL 3 MINUTE");
        $ids = $db->query("SELECT id FROM support_messages WHERE delivery='pending' AND (next_attempt_at IS NULL OR next_attempt_at <= NOW()) ORDER BY id LIMIT " . (int)$limit)->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($ids as $id) { self::deliver((int)$id); }
    }

    // ---- admin alerts ----

    public static function ticketUrl(int $ticketId): string
    {
        return rtrim((string)($_ENV['APP_URL'] ?? ''), '/') . '/admin/support/' . $ticketId;
    }

    /** Number and category only: nothing the client wrote leaves the console. Never breaks the caller. */
    public static function notifyNew(int $ticketId, string $topic, string $source): void
    {
        if (self::token() === '') { return; }
        try {
            $st = Database::getInstance()->prepare(
                "SELECT l.chat_id FROM support_admin_links l LEFT JOIN platform_admins p ON p.username = l.admin_username
                 WHERE l.chat_id IS NOT NULL AND ((p.is_active = 1 AND p.role IN ('superadmin','support')) OR (p.username IS NULL AND l.admin_username = ?))");
            $st->execute([(string)($_ENV['ADMIN_USERNAME'] ?? '')]);
            $url = self::ticketUrl($ticketId);
            // Telegram accepts only public https addresses in buttons.
            $public = preg_match('~^https://(?!localhost|127\.)[^/]+\.[a-z]{2,}/~i', $url) === 1;
            $text = "🔔 Муроҷиати нав\n№" . SupportService::number($ticketId) . "\nМавзӯъ: " . (SupportService::TOPICS[$topic]['tj'] ?? $topic)
                . "\nМанбаъ: " . (SupportService::SOURCES[$source] ?? $source) . ($public ? '' : "\n" . $url);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $chat) {
                self::send((int)$chat, $text, $public ? ['inline_keyboard' => [[['text' => 'Кушодани муроҷиат', 'url' => $url]]]] : []);
            }
        } catch (\Throwable $e) {
            Logger::error('Support alert failed: ' . $e->getMessage());
        }
    }

    /** A client message in an already-open ticket alerts the connected operators the same way notifyNew does. */
    public static function notifyReply(int $ticketId): void
    {
        if (self::token() === '') { return; }
        try {
            $st = Database::getInstance()->prepare(
                "SELECT l.chat_id FROM support_admin_links l LEFT JOIN platform_admins p ON p.username = l.admin_username
                 WHERE l.chat_id IS NOT NULL AND ((p.is_active = 1 AND p.role IN ('superadmin','support')) OR (p.username IS NULL AND l.admin_username = ?))");
            $st->execute([(string)($_ENV['ADMIN_USERNAME'] ?? '')]);
            $url = self::ticketUrl($ticketId);
            $public = preg_match('~^https://(?!localhost|127\.)[^/]+\.[a-z]{2,}/~i', $url) === 1;
            $text = "💬 Паёми нав дар муроҷиати №" . SupportService::number($ticketId) . ($public ? '' : "\n" . $url);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $chat) {
                self::send((int)$chat, $text, $public ? ['inline_keyboard' => [[['text' => 'Кушодани муроҷиат', 'url' => $url]]]] : []);
            }
        } catch (\Throwable $e) {
            Logger::error('Support reply alert failed: ' . $e->getMessage());
        }
    }
}
