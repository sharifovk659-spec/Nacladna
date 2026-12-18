<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;

/**
 * Sends a document to a user's own Telegram chat, reusing the same bot
 * token and sendDocument mechanism as TelegramBotController — no second
 * bot, no new credential, no bypass of the existing auth model (the
 * recipient is always the currently authenticated user's own telegram_id,
 * looked up server-side, never a chat_id taken from the request).
 */
class TelegramDocumentSender
{
    public static function sendToUser(int $userId, string $bytes, string $filename, string $caption = ''): bool
    {
        $botToken = $_ENV['TELEGRAM_BOT_TOKEN'] ?? '';
        if ($botToken === '') {
            Logger::error('TelegramDocumentSender: bot token not configured');
            return false;
        }

        $db = Database::getInstance();
        $st = $db->prepare("SELECT telegram_id FROM users WHERE id=? LIMIT 1");
        $st->execute([$userId]);
        $row = $st->fetch();
        $chatId = (int)($row['telegram_id'] ?? 0);
        if ($chatId <= 0) {
            return false;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sfdoc');
        file_put_contents($tmp, $bytes);

        $url  = "https://api.telegram.org/bot{$botToken}/sendDocument";
        $curl = curl_init($url);
        $fields = [
            'chat_id'  => $chatId,
            'document' => new \CURLFile($tmp, 'application/pdf', $filename),
        ];
        if ($caption !== '') {
            $fields['caption'] = $caption;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $fields,
            CURLOPT_TIMEOUT        => 20,
        ]);
        $resp = curl_exec($curl);
        $err  = curl_error($curl);
        curl_close($curl);
        @unlink($tmp);

        if ($err) {
            Logger::error('TelegramDocumentSender curl error: ' . $err);
            return false;
        }

        $decoded = json_decode((string)$resp, true);
        $ok = is_array($decoded) && !empty($decoded['ok']);
        if (!$ok) {
            Logger::error('TelegramDocumentSender: send failed', ['response' => $resp]);
        }
        return $ok;
    }
}
