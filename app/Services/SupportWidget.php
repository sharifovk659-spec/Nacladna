<?php

namespace App\Services;

use App\Controllers\SiteController;

/**
 * Floating support widget of the public site. The approved animations live in public/assets/savfin-support/
 * (vendored unchanged); this class only picks the variant and the menu targets.
 */
class SupportWidget
{
    public const KEY = 'support_widget_variant';
    public const VARIANTS = ['11' => '3D Rotating Cube', '12' => 'Paper Plane Journey'];
    private const DEFAULT = 11;

    public static function variant(): int
    {
        $v = BillingService::setting(self::KEY, (string)self::DEFAULT);
        return isset(self::VARIANTS[$v]) ? (int)$v : self::DEFAULT;
    }

    public static function save(string $variant): int
    {
        if (!isset(self::VARIANTS[$variant])) {
            throw new \RuntimeException('Допустимы только варианты 11 и 12.');
        }
        BillingService::saveSetting(self::KEY, $variant);
        return (int)$variant;
    }

    /** Only targets that really exist. Telegram keeps the behaviour of the old button (the support bot). */
    public static function items(string $lang, string $botUrl, array $env, string $supportContact = ''): array
    {
        $tj = $lang === 'tj';
        $items = [];
        $channels = [];
        foreach (SiteController::contactChannels($env, $supportContact) as $c) {
            $channels[$c['type']] = $c['href'];
        }
        $telegram = $botUrl !== '' ? $botUrl : ($channels['telegram'] ?? '');
        if ($telegram !== '') { $items[] = ['id' => 'telegram', 'href' => $telegram, 'title' => 'Telegram']; }
        if (isset($channels['whatsapp'])) { $items[] = ['id' => 'whatsapp', 'href' => $channels['whatsapp'], 'title' => 'WhatsApp']; }
        if (isset($channels['phone'])) { $items[] = ['id' => 'phone', 'href' => $channels['phone'], 'title' => $tj ? 'Занг задан' : 'Позвонить']; }
        if ($telegram === '') { $items[] = ['id' => 'contacts', 'href' => '/contacts', 'title' => $tj ? 'Тамос' : 'Контакты']; }
        $items[] = ['id' => 'faq', 'href' => '/faq', 'title' => $tj ? 'Саволҳои маъмул' : 'Частые вопросы'];
        $items[] = ['id' => 'lessons', 'href' => '/academy', 'title' => $tj ? 'Дарсҳои истифода' : 'Обучение'];
        return $items;
    }
}
