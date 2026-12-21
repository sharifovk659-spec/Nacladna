<?php
/**
 * PHASE 13 — subscription expiry reminders (cron, once a day).
 *
 * Usage: php bin/notify_expiry.php [--dry-run]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ROOT_DIR', dirname(__DIR__));
require ROOT_DIR . '/vendor/autoload.php';
// Shell variables win over .env (CLI often has an empty $_ENV), so a run can be pointed at another database.
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { if (getenv($k) !== false) { $_ENV[$k] = getenv($k); } }
Dotenv\Dotenv::createImmutable(ROOT_DIR)->safeLoad();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Dushanbe');

$token = (string)($_ENV['TELEGRAM_BOT_TOKEN'] ?? '');
$dry = in_array('--dry-run', $argv, true);
if (!$dry && $token === '') { fwrite(STDERR, "TELEGRAM_BOT_TOKEN is not set\n"); exit(1); }

if ($dry) {
    // Nothing is sent and nothing is recorded: the send callback always reports failure.
    $result = App\Services\ExpiryNotifier::run(static function (int $chatId, string $text): bool { echo "would send to {$chatId}\n"; return false; });
    echo json_encode(['would_send' => $result['failed'], 'already_sent' => $result['skipped']]) . "\n";
    exit(0);
}

$result = App\Services\ExpiryNotifier::run(static function (int $chatId, string $text) use ($token): bool {
    $curl = curl_init("https://api.telegram.org/bot{$token}/sendMessage");
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_POSTFIELDS => ['chat_id' => $chatId, 'text' => $text]]);
    $response = json_decode((string)curl_exec($curl), true);
    curl_close($curl);
    return !empty($response['ok']);
});
echo json_encode($result) . "\n";
