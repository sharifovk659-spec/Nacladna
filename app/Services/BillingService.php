<?php

namespace App\Services;

use App\Core\Database;
use App\Models\Subscription;

/**
 * PHASE 13 — platform billing. Tariffs, settings, subscription payment requests, platform revenue.
 * Platform revenue = confirmed subscription_payments only; tenant turnover (invoices) is never mixed in.
 */
class BillingService
{
    public static function setting(string $key, string $default = ''): string
    {
        try {
            $st = Database::getInstance()->prepare('SELECT svalue FROM platform_settings WHERE skey = ?');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return $v === false ? $default : (string)$v;
        } catch (\PDOException) {
            return $default; // schema not migrated yet
        }
    }

    public static function intSetting(string $key, int $default): int
    {
        $v = self::setting($key, (string)$default);
        return ctype_digit($v) ? (int)$v : $default;
    }

    public static function saveSetting(string $key, string $value): void
    {
        Database::getInstance()->prepare('INSERT INTO platform_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')->execute([$key, $value]);
    }

    public static function plans(bool $activeOnly = true): array
    {
        $sql = 'SELECT * FROM platform_plans ' . ($activeOnly ? 'WHERE is_active = 1 ' : '') . 'ORDER BY is_active DESC, months, id';
        return Database::getInstance()->query($sql)->fetchAll();
    }

    public static function plan(int $id): ?array
    {
        $st = Database::getInstance()->prepare('SELECT * FROM platform_plans WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function planForMonths(int $months): ?array
    {
        $st = Database::getInstance()->prepare('SELECT * FROM platform_plans WHERE is_active = 1 AND months = ?');
        $st->execute([$months]);
        return $st->fetch() ?: null;
    }

    public static function savePlan(?int $id, array $in): int
    {
        $name = trim((string)($in['name'] ?? ''));
        $months = (int)($in['months'] ?? 0);
        $price = str_replace(',', '.', trim((string)($in['price_som'] ?? '')));
        if ($name === '' || mb_strlen($name) > 80) { throw new \RuntimeException('Укажите название тарифа.'); }
        if ($months < 1 || $months > 36) { throw new \RuntimeException('Срок тарифа — от 1 до 36 месяцев.'); }
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $price)) { throw new \RuntimeException('Цена — число с не более чем двумя знаками.'); }
        $limit = static function ($v) {
            $v = trim((string)$v);
            if ($v === '') { return null; }
            if (!ctype_digit($v) || (int)$v < 1) { throw new \RuntimeException('Лимит — положительное целое число или пусто (без ограничения).'); }
            return (int)$v;
        };
        $active = !empty($in['is_active']) ? 1 : 0;
        $params = [$name, $months, $price, $limit($in['max_users'] ?? ''), $limit($in['max_products'] ?? ''), $limit($in['max_warehouses'] ?? ''),
            trim((string)($in['badge'] ?? '')) ?: null, trim(str_replace("\r", '', (string)($in['features'] ?? ''))) ?: null, $active];
        $db = Database::getInstance();
        try {
            if ($id) {
                $db->prepare('UPDATE platform_plans SET name=?, months=?, price_som=?, max_users=?, max_products=?, max_warehouses=?, badge=?, features=?, is_active=? WHERE id=?')->execute([...$params, $id]);
                return $id;
            }
            $db->prepare('INSERT INTO platform_plans (name, months, price_som, max_users, max_products, max_warehouses, badge, features, is_active) VALUES (?,?,?,?,?,?,?,?,?)')->execute($params);
            return (int)$db->lastInsertId();
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') { throw new \RuntimeException('Активный тариф с таким сроком уже есть — сначала отключите его.'); }
            throw $e;
        }
    }

    /** A tenant asks to pay. Idempotent per key; an identical pending request is returned instead of a duplicate. */
    public static function requestPayment(int $companyId, int $months, ?int $userId, string $key, ?string $note = null, ?string $promoCode = null): array
    {
        $plan = self::planForMonths($months);
        if (!$plan) { throw new \RuntimeException('Этот тариф сейчас недоступен.'); }
        $db = Database::getInstance();
        $find = $db->prepare('SELECT * FROM subscription_payments WHERE company_id = ? AND (idempotency_key = ? OR (status = \'pending\' AND months = ?)) ORDER BY id DESC LIMIT 1');
        $find->execute([$companyId, $key, $months]);
        if ($row = $find->fetch()) { return $row + ['duplicate' => true]; }
        $promoCode = strtoupper(trim((string)$promoCode));
        $own = !$db->inTransaction();
        if ($own) { $db->beginTransaction(); }
        try {
            $amount = (string)$plan['price_som'];
            $discount = '0.00';
            if ($promoCode !== '') {
                [$amount, $discount] = self::applyPromo($promoCode, $companyId, $amount); // row lock serialises the use limit
            }
            $db->prepare('INSERT INTO subscription_payments (company_id, plan_id, plan_name, months, amount, promo_code, discount, note, requested_by_user, idempotency_key) VALUES (?,?,?,?,?,?,?,?,?,?)')
               ->execute([$companyId, $plan['id'], $plan['name'], $months, $amount, $promoCode ?: null, $discount, $note, $userId, $key]);
            if ($own) { $db->commit(); }
        } catch (\Throwable $e) {
            if ($own && $db->inTransaction()) { $db->rollBack(); }
            if (!($e instanceof \PDOException && $e->getCode() === '23000')) { throw $e; }
        }
        $find->execute([$companyId, $key, $months]);
        return $find->fetch() + ['duplicate' => false];
    }

    /** @return array{0:string,1:string} [amount to pay, discount]. Locks the code row; call inside a transaction. */
    private static function applyPromo(string $code, int $companyId, string $price): array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM platform_promo_codes WHERE code = ? FOR UPDATE');
        $st->execute([$code]);
        $promo = $st->fetch();
        if (!$promo || !$promo['is_active'] || $promo['valid_until'] < date('Y-m-d')) { throw new \RuntimeException('Промокод не действует.'); }
        $st = $db->prepare("SELECT COUNT(*) total, COALESCE(SUM(company_id = ?), 0) mine FROM subscription_payments WHERE promo_code = ? AND status IN ('pending','confirmed')");
        $st->execute([$companyId, $code]);
        $use = $st->fetch();
        if ((int)$use['mine'] > 0) { throw new \RuntimeException('Вы уже использовали этот промокод.'); }
        if ((int)$use['total'] >= (int)$promo['max_uses']) { throw new \RuntimeException('Лимит использований промокода исчерпан.'); }
        $discount = bcdiv(bcmul($price, (string)$promo['percent'], 4), '100', 2);
        return [bcsub($price, $discount, 2), $discount];
    }

    public static function promos(): array
    {
        return Database::getInstance()->query("SELECT p.*, (SELECT COUNT(*) FROM subscription_payments s WHERE s.promo_code = p.code AND s.status IN ('pending','confirmed')) AS used FROM platform_promo_codes p ORDER BY p.id DESC")->fetchAll();
    }

    public static function createPromo(array $in, string $admin): string
    {
        $code = strtoupper(trim((string)($in['code'] ?? '')));
        $percent = (string)($in['percent'] ?? '');
        $max = (string)($in['max_uses'] ?? '');
        $until = (string)($in['valid_until'] ?? '');
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) { throw new \RuntimeException('Код: 3–40 латинских букв и цифр.'); }
        if (!ctype_digit($percent) || (int)$percent < 1 || (int)$percent > 100) { throw new \RuntimeException('Скидка — от 1 до 100%.'); }
        if (!ctype_digit($max) || (int)$max < 1) { throw new \RuntimeException('Лимит использований — положительное число.'); }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $until);
        if (!$d || $d->format('Y-m-d') !== $until || $until < date('Y-m-d')) { throw new \RuntimeException('Дата окончания — не раньше сегодня.'); }
        try {
            Database::getInstance()->prepare('INSERT INTO platform_promo_codes (code, percent, max_uses, valid_until, created_by) VALUES (?,?,?,?,?)')
                ->execute([$code, (int)$percent, (int)$max, $until, $admin]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') { throw new \RuntimeException('Такой код уже есть.'); }
            throw $e;
        }
        return $code;
    }

    /** Confirm once: locks the row, extends the subscription and records the covered period in one transaction. */
    public static function confirmPayment(int $paymentId, string $admin, string $method = 'other', ?string $reference = null): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $st = $db->prepare('SELECT * FROM subscription_payments WHERE id = ? FOR UPDATE');
            $st->execute([$paymentId]);
            $p = $st->fetch();
            if (!$p) { throw new \RuntimeException('Заявка не найдена.'); }
            if ($p['status'] === 'confirmed') { $db->commit(); return $p + ['duplicate' => true]; }
            if ($p['status'] !== 'pending') { throw new \RuntimeException('Заявка уже отклонена.'); }
            $co = $db->prepare('SELECT id FROM companies WHERE id = ? FOR UPDATE');
            $co->execute([(int)$p['company_id']]);
            $sub = Subscription::adminExtend((int)$p['company_id'], (int)$p['months'], null, 'Оплата подписки №' . $p['id'], (float)$p['amount']);
            $start = (new \DateTimeImmutable((string)$sub['ends_at']))->modify('-' . (int)$p['months'] . ' months')->format('Y-m-d H:i:s');
            $db->prepare("UPDATE subscription_payments SET status='confirmed', decided_by=?, decided_at=NOW(), method=?, reference=?, period_start=?, period_end=? WHERE id=?")
               ->execute([$admin, mb_substr($method, 0, 30), $reference !== null ? mb_substr($reference, 0, 100) : null, $start, $sub['ends_at'], $paymentId]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
        $st->execute([$paymentId]);
        return $st->fetch() + ['duplicate' => false];
    }

    public static function rejectPayment(int $paymentId, string $admin, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) { throw new \RuntimeException('Укажите причину отклонения.'); }
        $st = Database::getInstance()->prepare("UPDATE subscription_payments SET status='rejected', decided_by=?, decided_at=NOW(), reject_reason=? WHERE id=? AND status='pending'");
        $st->execute([$admin, mb_substr($reason, 0, 300), $paymentId]);
        if ($st->rowCount() !== 1) { throw new \RuntimeException('Заявка уже обработана или не найдена.'); }
    }

    public static function payments(array $f = [], int $limit = 200): array
    {
        $where = ['1=1']; $p = [];
        if (!empty($f['status']) && in_array($f['status'], ['pending', 'confirmed', 'rejected'], true)) { $where[] = 'sp.status = ?'; $p[] = $f['status']; }
        if (!empty($f['company_id'])) { $where[] = 'sp.company_id = ?'; $p[] = (int)$f['company_id']; }
        if (!empty($f['q'])) { $where[] = '(c.name LIKE ? OR sp.reference LIKE ?)'; $p[] = '%' . $f['q'] . '%'; $p[] = '%' . $f['q'] . '%'; }
        $st = Database::getInstance()->prepare('SELECT sp.*, c.name AS company_name FROM subscription_payments sp JOIN companies c ON c.id = sp.company_id WHERE ' . implode(' AND ', $where) . ' ORDER BY sp.id DESC LIMIT ' . (int)$limit);
        $st->execute($p);
        return $st->fetchAll();
    }

    /** @return array{total:string,month:string,months:array<string,string>,count:int} confirmed platform money only */
    public static function revenue(int $back = 12): array
    {
        $db = Database::getInstance();
        $total = (string)$db->query("SELECT COALESCE(SUM(amount),0) FROM subscription_payments WHERE status='confirmed'")->fetchColumn();
        $count = (int)$db->query("SELECT COUNT(*) FROM subscription_payments WHERE status='confirmed'")->fetchColumn();
        $months = [];
        $first = new \DateTimeImmutable('first day of this month');
        for ($i = $back - 1; $i >= 0; $i--) { $months[$first->modify("-{$i} months")->format('Y-m')] = '0.00'; }
        $st = $db->query("SELECT DATE_FORMAT(decided_at,'%Y-%m') m, SUM(amount) s FROM subscription_payments WHERE status='confirmed' GROUP BY m");
        foreach ($st->fetchAll() as $r) { if (isset($months[$r['m']])) { $months[$r['m']] = number_format((float)$r['s'], 2, '.', ''); } }
        return ['total' => number_format((float)$total, 2, '.', ''), 'month' => $months[$first->format('Y-m')], 'months' => $months, 'count' => $count];
    }

    /** Latest subscription per company with computed state: trial | active | expired, plus suspended flag. */
    public static function companies(array $f = []): array
    {
        $grace = self::intSetting('grace_days', 0);
        $st = Database::getInstance()->query(
            "SELECT c.id, c.name, c.phone, c.status AS company_status, c.created_at, c.owner_name,
                    u.first_name, u.last_name, u.telegram_username,
                    s.id AS sub_id, s.plan, s.period_months, s.status AS sub_status, COALESCE(s.ends_at, s.trial_end) AS ends_at,
                    (SELECT COUNT(*) FROM company_users x WHERE x.company_id = c.id AND x.status = 'active') AS users_count,
                    (SELECT COUNT(*) FROM invoices i WHERE i.company_id = c.id AND i.deleted_at IS NULL AND i.status NOT IN ('draft','cancelled')) AS invoice_count,
                    (SELECT COALESCE(SUM(i.total),0) FROM invoices i WHERE i.company_id = c.id AND i.deleted_at IS NULL AND i.status NOT IN ('draft','cancelled')) AS turnover
             FROM companies c
             LEFT JOIN company_users cu ON cu.id = (SELECT MIN(id) FROM company_users WHERE company_id = c.id AND role = 'owner')
             LEFT JOIN users u ON u.id = cu.user_id
             LEFT JOIN subscriptions s ON s.id = (SELECT MAX(id) FROM subscriptions WHERE company_id = c.id)
             ORDER BY c.id DESC"
        );
        $rows = [];
        $q = mb_strtolower(trim((string)($f['q'] ?? '')));
        foreach ($st->fetchAll() as $r) {
            $ends = $r['ends_at'] ? strtotime((string)$r['ends_at']) : null;
            $expired = !$r['sub_id'] || !in_array($r['sub_status'], ['trial', 'active'], true) || ($ends !== null && $ends + $grace * 86400 < time());
            $r['state'] = $expired ? 'expired' : ($r['plan'] === 'trial' || $r['sub_status'] === 'trial' ? 'trial' : 'active');
            $r['days_left'] = $ends === null ? null : (int)ceil(($ends - time()) / 86400);
            if ($q !== '' && !str_contains(mb_strtolower($r['name'] . ' ' . $r['first_name'] . ' ' . $r['last_name'] . ' ' . $r['telegram_username'] . ' ' . $r['phone']), $q)) { continue; }
            $s = (string)($f['state'] ?? '');
            if ($s === 'suspended' && $r['company_status'] !== 'suspended') { continue; }
            if (in_array($s, ['trial', 'active', 'expired'], true) && $r['state'] !== $s) { continue; }
            $rows[] = $r;
        }
        return $rows;
    }

    /** Companies whose subscription ends within notify_days, or already ended. */
    public static function expiring(): array
    {
        $days = self::intSetting('notify_days', 3);
        return array_values(array_filter(self::companies(), static fn($r) => $r['state'] === 'expired' || ($r['days_left'] !== null && $r['days_left'] <= $days)));
    }

    /** Plan limit check for the company's current paid period. Trial and plans with empty limits are unlimited. */
    public static function assertWithinLimit(int $companyId, string $what): void
    {
        $sub = Subscription::findForCompany($companyId);
        if (!$sub || ($sub['plan'] ?? '') === Subscription::PLAN_TRIAL || empty($sub['period_months'])) { return; }
        $plan = self::planForMonths((int)$sub['period_months']);
        $map = [
            'users' => ['max_users', "SELECT COUNT(*) FROM company_users WHERE company_id = ? AND status = 'active'", 'пользователей'],
            'products' => ['max_products', "SELECT COUNT(*) FROM products WHERE company_id = ? AND status = 'active'", 'товаров'],
            'warehouses' => ['max_warehouses', "SELECT COUNT(*) FROM warehouses WHERE company_id = ? AND status = 'active'", 'складов'],
        ];
        [$col, $sql, $label] = $map[$what];
        if (!$plan || $plan[$col] === null) { return; }
        $st = Database::getInstance()->prepare($sql);
        $st->execute([$companyId]);
        if ((int)$st->fetchColumn() >= (int)$plan[$col]) {
            throw new \RuntimeException("Лимит тарифа «{$plan['name']}»: не более {$plan[$col]} {$label}. Смените тариф на странице «Подписка».");
        }
    }
}
