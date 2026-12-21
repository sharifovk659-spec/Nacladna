<?php
/**
 * Prepares the support bot: username (getMe) and webhook secret into .env, bot profile and commands.
 * The token is never printed. The webhook is registered only when asked for explicitly.
 *
 * Usage: php bin/support_bot_setup.php [--webhook=https://host/bot/support-webhook]
 */
require __DIR__ . '/_support_boot.php';

use App\Services\SupportTelegram as T;

$me = T::call('getMe');
if (!$me['ok']) { fwrite(STDERR, "getMe failed: {$me['error']}\n"); exit(1); }
$username = (string)$me['result']['username'];
echo "Bot: @{$username}\n";

$env = ROOT_DIR . '/.env';
$s = (string)file_get_contents($env);
$put = static function (string $s, string $k, string $v, bool $keep): string {
    if (preg_match('/^' . $k . '=([^\r\n]*)/m', $s, $m)) {
        return $keep && trim($m[1]) !== '' ? $s : preg_replace('/^' . $k . '=[^\r\n]*/m', $k . '=' . $v, $s);
    }
    return rtrim($s, "\r\n") . PHP_EOL . $k . '=' . $v . PHP_EOL;
};
$s = $put($s, 'SUPPORT_BOT_USERNAME', $username, false);
$s = $put($s, 'SUPPORT_WEBHOOK_SECRET', bin2hex(random_bytes(32)), true);
file_put_contents($env, $s, LOCK_EX);
echo ".env: username and webhook secret saved\n";

$profile = [
    '' => ['SAVFIN Support', 'Поддержка SAVFIN Wholesale: напишите оператору, отправьте скриншот или голосовое, следите за своими обращениями.', 'Служба поддержки SAVFIN Wholesale',
        [['start', 'Главное меню'], ['tickets', 'Мои обращения'], ['language', 'Сменить язык']]],
    'tg' => ['SAVFIN Support', 'Дастгирии SAVFIN Wholesale: ба оператор нависед, скриншот ё паёми овозӣ фиристед ва муроҷиатҳоятонро пайгирӣ кунед.', 'Хадамоти дастгирии SAVFIN Wholesale',
        [['start', 'Менюи асосӣ'], ['tickets', 'Муроҷиатҳои ман'], ['language', 'Иваз кардани забон']]],
];
foreach ($profile as $lang => [$name, $about, $short, $commands]) {
    $l = $lang === '' ? [] : ['language_code' => $lang];
    $calls = [
        'setMyName' => ['name' => $name],
        'setMyDescription' => ['description' => $about],
        'setMyShortDescription' => ['short_description' => $short],
        'setMyCommands' => ['commands' => array_map(static fn($c) => ['command' => $c[0], 'description' => $c[1]], $commands)],
    ];
    foreach ($calls as $method => $params) {
        $r = T::call($method, $params + $l);
        echo str_pad($method . ($lang !== '' ? " [{$lang}]" : ''), 28) . ($r['ok'] ? 'OK' : 'FAIL ' . $r['error']) . "\n";
    }
}

foreach ($argv as $a) {
    if (str_starts_with($a, '--webhook=https://')) {
        $secret = preg_match('/^SUPPORT_WEBHOOK_SECRET=([^\r\n]+)/m', $s, $m) ? trim($m[1]) : '';
        $r = T::call('setWebhook', ['url' => substr($a, 10), 'secret_token' => $secret, 'allowed_updates' => ['message', 'callback_query']]);
        echo 'setWebhook ' . ($r['ok'] ? 'OK' : 'FAIL ' . $r['error']) . "\n";
    }
}
$w = T::call('getWebhookInfo');
echo 'Webhook: ' . ($w['ok'] && !empty($w['result']['url']) ? 'set' : 'not set (use bin/support_bot_poll.php locally)') . "\n";
