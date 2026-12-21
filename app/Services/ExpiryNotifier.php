<?php

namespace App\Services;

use App\Core\Database;
use App\Models\Subscription;

/**
 * PHASE 13 — Telegram reminder to the company owner before and after the subscription ends.
 * One message per (company, kind, period end); a failed send is not recorded, so the next cron run retries.
 */
class ExpiryNotifier
{
    /**
     * @param callable(int $chatId, string $text): bool $send
     * @param int|null $onlyCompany limit the run to one company (tests)
     * @return array{sent:int,failed:int,skipped:int}
     */
    public static function run(callable $send, ?int $onlyCompany = null): array
    {
        $db = Database::getInstance();
        $days = BillingService::intSetting('notify_days', 3);
        $done = $db->prepare('SELECT 1 FROM subscription_notices WHERE company_id = ? AND kind = ? AND period_end = ?');
        $mark = $db->prepare('INSERT IGNORE INTO subscription_notices (company_id, kind, period_end) VALUES (?,?,?)');
        $owners = $db->prepare("SELECT u.telegram_id FROM company_users cu JOIN users u ON u.id = cu.user_id
                                WHERE cu.company_id = ? AND cu.role = 'owner' AND cu.status = 'active'");
        $out = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        // Only periods that end soon or ended within the last week: old lapsed accounts are not nagged.
        $st = $db->prepare("SELECT c.id FROM companies c JOIN subscriptions s ON s.company_id = c.id
                            WHERE c.status = 'active' AND s.ends_at BETWEEN (NOW() - INTERVAL 7 DAY) AND (NOW() + INTERVAL ? DAY)
                            " . ($onlyCompany !== null ? 'AND c.id = ' . $onlyCompany : '') . ' GROUP BY c.id');
        $st->execute([$days + 1]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $companyId) {
            $sub = Subscription::findForCompany((int)$companyId); // the latest period decides
            $end = strtotime((string)($sub['ends_at'] ?? ''));
            if (!$end) { continue; }
            $left = (int)ceil(($end - time()) / 86400);
            if ($end > time() && $left > $days) { continue; }
            $kind = $end > time() ? 'expiring' : 'expired';
            $done->execute([$companyId, $kind, $sub['ends_at']]);
            if ($done->fetchColumn()) { $out['skipped']++; continue; }
            $owners->execute([$companyId]);
            $delivered = false;
            foreach ($owners->fetchAll(\PDO::FETCH_COLUMN) as $chatId) {
                if ((int)$chatId > 0 && $send((int)$chatId, self::text($kind, $end))) { $delivered = true; }
            }
            if ($delivered) { $mark->execute([$companyId, $kind, $sub['ends_at']]); $out['sent']++; }
            else { $out['failed']++; }
        }
        return $out;
    }

    public static function text(string $kind, int $end): string
    {
        $date = date('d.m.Y', $end);
        return $kind === 'expiring'
            ? "SAVFIN: подписка заканчивается {$date}. Продлите в разделе «Подписка».\nМӯҳлати обуна {$date} ба охир мерасад. Дар бахши «Подписка» дароз кунед."
            : "SAVFIN: подписка закончилась {$date}. Данные сохранены, изменения недоступны до оплаты.\nМӯҳлати обуна {$date} гузашт. Маълумот нигоҳ дошта шудааст, тағйирот то пардохт дастрас нест.";
    }
}
