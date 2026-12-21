<?php
/**
 * Long polling for local use (no public address needed). Also retries undelivered replies.
 * Never removes a webhook: if one is set, the bot is served by it and this script stops.
 *
 * Usage: php bin/support_bot_poll.php [--scratch] [--once]
 */
require __DIR__ . '/_support_boot.php';

use App\Services\SupportBot;
use App\Services\SupportTelegram as T;

$info = T::call('getWebhookInfo');
if (!$info['ok']) { fwrite(STDERR, "Telegram unreachable: {$info['error']}\n"); exit(1); }
$once = in_array('--once', $argv, true);
if (!empty($info['result']['url'])) {
    // With a webhook, the cron run (--once) only resends replies that could not be delivered.
    if ($once) { T::retryDue(20); exit(0); }
    fwrite(STDERR, "A webhook is set for this bot; polling is not possible.\n");
    exit(1);
}
$offset = 0;
echo date('H:i:s') . " polling started\n";
do {
    $r = T::call('getUpdates', ['offset' => $offset, 'timeout' => $once ? 0 : 25, 'allowed_updates' => ['message', 'callback_query']], 40);
    if (!$r['ok']) {
        echo date('H:i:s') . " getUpdates: {$r['error']}\n";
        sleep(max(3, $r['wait']));
        continue;
    }
    foreach ($r['result'] as $update) {
        try {
            App\Core\Database::getInstance()->query('SELECT 1');
            SupportBot::handle($update);
            $offset = (int)$update['update_id'] + 1;
            echo date('H:i:s') . " update {$update['update_id']} processed\n";
        } catch (\Throwable $e) {
            echo date('H:i:s') . ' error: ' . $e->getMessage() . "\n";
            App\Core\Database::reset();
            sleep(3);
            break; // the same update is requested again
        }
    }
    T::retryDue();
} while (!$once);
