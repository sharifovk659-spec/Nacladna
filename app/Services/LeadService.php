<?php

namespace App\Services;

use App\Core\Database;

/** PHASE 14 — leads from the public site and the Enterprise form. Holds PII: minimal fields, consent mandatory. */
class LeadService
{
    public const TYPES = ['pilot' => 'Пилот', 'contact' => 'Обращение', 'enterprise' => 'Enterprise', 'recovery' => 'Восстановление доступа'];
    public const STATUSES = ['new' => 'Новая', 'contacted' => 'Связались', 'closed' => 'Закрыта'];

    /** Throws RuntimeException with the failing field name (name | contact | consent). */
    public static function create(string $type, array $in, string $lang = 'ru'): int
    {
        if (!isset(self::TYPES[$type])) { throw new \RuntimeException('type'); }
        $f = static fn(string $k, int $max) => mb_substr(trim(is_scalar($in[$k] ?? null) ? (string)$in[$k] : ''), 0, $max);
        $name = $f('name', 120);
        $contact = $f('contact', 150);
        if (mb_strlen($name) < 2) { throw new \RuntimeException('name'); }
        $isEmail = (bool)filter_var($contact, FILTER_VALIDATE_EMAIL);
        $isPhone = (bool)preg_match('/^\+?[0-9 ()-]{7,20}$/', $contact) && strlen(preg_replace('/\D/', '', $contact)) >= 7;
        $isTelegram = (bool)preg_match('/^@[A-Za-z0-9_]{5,32}$/', $contact);
        if (!$isEmail && !$isPhone && !$isTelegram) { throw new \RuntimeException('contact'); }
        if (empty($in['consent'])) { throw new \RuntimeException('consent'); }
        $db = Database::getInstance();
        // A repeated submit (double click, reload) within 10 minutes returns the same lead.
        $st = $db->prepare('SELECT id FROM platform_leads WHERE type = ? AND contact = ? AND message = ? AND company = ? AND created_at > (NOW() - INTERVAL 10 MINUTE) LIMIT 1');
        $st->execute([$type, $contact, $f('message', 1000), $f('company', 200)]);
        if ($id = $st->fetchColumn()) { return (int)$id; }
        $db->prepare('INSERT INTO platform_leads (type, name, company, contact, message, lang, consent_at) VALUES (?,?,?,?,?,?,NOW())')
           ->execute([$type, $name, $f('company', 200), $contact, $f('message', 1000), $lang === 'tj' ? 'tj' : 'ru']);
        return (int)$db->lastInsertId();
    }

    public static function all(string $status = '', int $limit = 200): array
    {
        $db = Database::getInstance();
        if (isset(self::STATUSES[$status])) {
            $st = $db->prepare('SELECT * FROM platform_leads WHERE status = ? ORDER BY id DESC LIMIT ' . (int)$limit);
            $st->execute([$status]);
        } else {
            $st = $db->query('SELECT * FROM platform_leads ORDER BY id DESC LIMIT ' . (int)$limit);
        }
        return $st->fetchAll();
    }

    public static function update(int $id, string $status, string $note): void
    {
        if (!isset(self::STATUSES[$status])) { throw new \RuntimeException('Неизвестный статус.'); }
        $db = Database::getInstance();
        $st = $db->prepare('SELECT 1 FROM platform_leads WHERE id = ?');
        $st->execute([$id]);
        if (!$st->fetchColumn()) { throw new \RuntimeException('Заявка не найдена.'); }
        $db->prepare('UPDATE platform_leads SET status = ?, note = ? WHERE id = ?')->execute([$status, mb_substr(trim($note), 0, 500), $id]);
    }

    /** Erasure on the person's request (data protection): the row is removed for good. */
    public static function delete(int $id): void
    {
        $st = Database::getInstance()->prepare('DELETE FROM platform_leads WHERE id = ?');
        $st->execute([$id]);
        if ($st->rowCount() !== 1) { throw new \RuntimeException('Заявка не найдена.'); }
    }

    /** Retention promised on the privacy page: a lead lives at most 12 months. */
    public static function purgeExpired(): int
    {
        return (int)Database::getInstance()->exec('DELETE FROM platform_leads WHERE created_at < (NOW() - INTERVAL 12 MONTH)');
    }
}
