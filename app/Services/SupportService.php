<?php

namespace App\Services;

use App\Core\Database;

/**
 * PHASE 13 — support tickets and time-limited, owner-approved support access.
 * There is no impersonation: an approved grant only opens a diagnostics panel (no amounts, documents or secrets).
 */
class SupportService
{
    /** Console labels. 'answered' means the operator replied and is waiting for the client. */
    public const STATUS = ['open' => 'Новый', 'in_progress' => 'В работе', 'answered' => 'Ожидает клиента', 'resolved' => 'Решён', 'closed' => 'Закрыт'];
    /** What the client's company sees in the CRM. */
    public const TENANT_STATUS = ['open' => 'Открыто', 'in_progress' => 'В работе', 'answered' => 'Отвечено', 'resolved' => 'Решено', 'closed' => 'Закрыто'];
    public const SOURCES = ['crm' => 'CRM', 'telegram' => 'Telegram', 'site' => 'Сайт'];
    public const TOPICS = [
        'general' => ['ru' => 'Вопрос оператору', 'tj' => 'Савол ба оператор'],
        'tech' => ['ru' => 'Техническая проблема', 'tj' => 'Мушкилии техникӣ'],
        'billing' => ['ru' => 'Тарифы и оплата', 'tj' => 'Тарифҳо ва пардохт'],
    ];

    private static function clean(string $v, int $min, int $max, string $label): string
    {
        $v = trim(str_replace("\r", '', $v));
        if (mb_strlen($v) < $min || mb_strlen($v) > $max) { throw new \RuntimeException("{$label}: от {$min} до {$max} символов."); }
        return $v;
    }

    public static function create(int $companyId, int $userId, string $author, string $subject, string $body, string $priority = 'normal'): int
    {
        $subject = self::clean($subject, 3, 150, 'Тема');
        $body = self::clean($body, 3, 2000, 'Сообщение');
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO support_tickets (company_id, user_id, subject, priority) VALUES (?,?,?,?)')
               ->execute([$companyId, $userId, $subject, $priority === 'high' ? 'high' : 'normal']);
            $id = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO support_messages (ticket_id, author_type, author_name, body) VALUES (?, 'tenant', ?, ?)")
               ->execute([$id, mb_substr($author, 0, 120), $body]);
            $db->commit();
            SupportTelegram::notifyNew($id, 'general', 'crm');
            return $id;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** A ticket that did not come from the CRM (support bot or website). */
    public static function createExternal(array $f): int
    {
        $db = Database::getInstance();
        $source = in_array($f['source'] ?? '', ['telegram', 'site'], true) ? $f['source'] : 'telegram';
        $topic = isset(self::TOPICS[$f['topic'] ?? '']) ? $f['topic'] : 'general';
        $db->prepare('INSERT INTO support_tickets (company_id, user_id, source, topic, lang, subject, tg_user_id, tg_chat_id, contact_name, contact_username, contact, lead_id) VALUES (NULL,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$f['user_id'] ?? null, $source, $topic, ($f['lang'] ?? '') === 'tj' ? 'tj' : 'ru',
               mb_substr(trim((string)($f['subject'] ?? '')) ?: self::TOPICS[$topic]['ru'], 0, 150),
               $f['tg_user_id'] ?? null, $f['tg_chat_id'] ?? null, mb_substr((string)($f['contact_name'] ?? ''), 0, 120),
               mb_substr((string)($f['contact_username'] ?? ''), 0, 64), mb_substr((string)($f['contact'] ?? ''), 0, 150), $f['lead_id'] ?? null]);
        return (int)$db->lastInsertId();
    }

    /** A website contact request also appears in the support console; deleting or expiring the lead removes it. */
    public static function fromLead(int $leadId): void
    {
        $db = Database::getInstance();
        $st = $db->prepare("SELECT l.*, t.id AS ticket_id FROM platform_leads l LEFT JOIN support_tickets t ON t.lead_id = l.id WHERE l.id = ? AND l.type = 'contact'");
        $st->execute([$leadId]);
        $l = $st->fetch();
        if (!$l || $l['ticket_id']) { return; }
        $id = self::createExternal(['source' => 'site', 'lang' => $l['lang'], 'subject' => 'Сообщение с сайта', 'contact_name' => $l['name'], 'contact' => $l['contact'], 'lead_id' => $leadId]);
        self::addMessage($id, 'tenant', $l['name'], trim((string)$l['message']) !== '' ? $l['message'] : '(без текста)');
        SupportTelegram::notifyNew($id, 'general', 'site');
    }

    /** @param array $o kind, file_path, file_name, file_mime, file_size, delivery, client_key */
    public static function addMessage(int $ticketId, string $authorType, string $author, string $body, array $o = []): int
    {
        $db = Database::getInstance();
        $db->prepare('INSERT INTO support_messages (ticket_id, author_type, author_name, body, kind, file_path, file_name, file_mime, file_size, delivery, client_key) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$ticketId, $authorType === 'admin' ? 'admin' : 'tenant', mb_substr($author, 0, 120), $body, $o['kind'] ?? 'text',
               $o['file_path'] ?? null, $o['file_name'] ?? null, $o['file_mime'] ?? null, $o['file_size'] ?? null, $o['delivery'] ?? 'none', $o['client_key'] ?? null]);
        $id = (int)$db->lastInsertId();
        // A client message reopens the conversation; an operator reply waits for the client.
        $set = $authorType === 'admin' ? "status='answered', admin_read_id=GREATEST(admin_read_id, {$id})" : "status=IF(status='open','open','in_progress')";
        $db->prepare("UPDATE support_tickets SET {$set}, updated_at = NOW() WHERE id = ?")->execute([$ticketId]);
        // A reply inside an already-open conversation alerts the connected operator; the opening
        // message of a new ticket is covered separately by notifyNew (create()/fromLead()).
        if ($authorType !== 'admin') {
            $count = (int)$db->query('SELECT COUNT(*) FROM support_messages WHERE ticket_id = ' . (int)$ticketId)->fetchColumn();
            if ($count > 1) { SupportTelegram::notifyReply($ticketId); }
        }
        return $id;
    }

    /**
     * Tenant scope: the company's tickets, plus the viewer's own bot conversations (matched by verified Telegram ID).
     * @param int|null $companyId when set, the ticket must be visible to that tenant
     */
    public static function find(int $id, ?int $companyId = null, ?int $userId = null): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT t.*, c.name AS company_name FROM support_tickets t LEFT JOIN companies c ON c.id = t.company_id WHERE t.id = ?');
        $st->execute([$id]);
        $t = $st->fetch();
        if (!$t) { return null; }
        if ($companyId !== null) {
            $own = $t['source'] === 'telegram' && $t['company_id'] === null && $userId !== null && (int)$t['user_id'] === $userId;
            if ((int)$t['company_id'] !== $companyId && !$own) { return null; }
        }
        $st = $db->prepare('SELECT * FROM support_messages WHERE ticket_id = ? ORDER BY id');
        $st->execute([$id]);
        $t['messages'] = $st->fetchAll();
        return $t;
    }

    public static function reply(int $ticketId, string $authorType, string $author, string $body, ?array $file = null, ?string $clientKey = null): void
    {
        $body = $file === null ? self::clean($body, 2, $authorType === 'admin' ? 3500 : 2000, 'Ответ') : self::clean($body, 0, 900, 'Подпись к файлу');
        $db = Database::getInstance();
        $st = $db->prepare('SELECT tg_chat_id FROM support_tickets WHERE id = ?');
        $st->execute([$ticketId]);
        $chat = $st->fetchColumn();
        $o = $file === null ? [] : $file + ['kind' => str_starts_with($file['file_mime'], 'image/') && $file['file_mime'] !== 'image/gif' ? 'photo' : 'document'];
        if ($authorType === 'admin' && $chat) { $o['delivery'] = 'pending'; }
        $o['client_key'] = preg_match('/^[a-f0-9]{32}$/', (string)$clientKey) ? $clientKey : null;
        try {
            $id = self::addMessage($ticketId, $authorType, $author, $body, $o);
        } catch (\PDOException $e) {
            if ($o['client_key'] !== null && ($e->errorInfo[1] ?? 0) === 1062) { return; } // the same form sent twice
            throw $e;
        }
        if (($o['delivery'] ?? '') === 'pending') { SupportTelegram::deliver($id); }
    }

    public static function retry(int $ticketId, int $messageId): void
    {
        $st = Database::getInstance()->prepare("UPDATE support_messages SET delivery='pending', attempts=0, next_attempt_at=NULL WHERE id=? AND ticket_id=? AND delivery='failed'");
        $st->execute([$messageId, $ticketId]);
        if ($st->rowCount() !== 1) { throw new \RuntimeException('Сообщение уже отправлено или не найдено.'); }
        SupportTelegram::deliver($messageId);
    }

    public static function setStatus(int $ticketId, string $status): void
    {
        if (!isset(self::STATUS[$status])) { throw new \RuntimeException('Неизвестный статус.'); }
        if ($status === 'closed') { self::close($ticketId); return; }
        Database::getInstance()->prepare('UPDATE support_tickets SET status=?, updated_at=NOW() WHERE id=?')->execute([$status, $ticketId]);
    }

    public static function close(int $ticketId): void
    {
        $db = Database::getInstance();
        $db->prepare("UPDATE support_tickets SET status='closed' WHERE id=?")->execute([$ticketId]);
        $db->prepare("UPDATE support_access_requests SET status='revoked' WHERE ticket_id=? AND status IN ('pending','approved')")->execute([$ticketId]);
    }

    public static function markRead(int $ticketId): void
    {
        Database::getInstance()->prepare('UPDATE support_tickets SET admin_read_id = COALESCE((SELECT MAX(id) FROM support_messages WHERE ticket_id = ?), 0), updated_at = updated_at WHERE id = ?')
            ->execute([$ticketId, $ticketId]);
    }

    public static function unreadTotal(): int
    {
        return (int)Database::getInstance()->query("SELECT COUNT(*) FROM support_messages m JOIN support_tickets t ON t.id = m.ticket_id WHERE m.author_type = 'tenant' AND m.id > t.admin_read_id")->fetchColumn();
    }

    /** Per-recipient read marker: a client sees an operator reply as read only once they open it themselves. */
    public static function tenantMarkRead(int $ticketId, int $userId): void
    {
        $db = Database::getInstance();
        $last = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM support_messages WHERE ticket_id = ' . (int)$ticketId)->fetchColumn();
        $db->prepare('INSERT INTO support_ticket_reads (ticket_id, user_id, last_read_id) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE last_read_id = GREATEST(last_read_id, VALUES(last_read_id))')
           ->execute([$ticketId, $userId, $last]);
    }

    /**
     * Unread operator replies for one CRM user within their active company, plus the most recent one
     * (for a popup). Own messages never count; isolation across companies is by company_id in the join.
     */
    public static function tenantUnread(int $companyId, int $userId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare("SELECT m.id, m.ticket_id, m.body, t.id AS tno
            FROM support_messages m
            JOIN support_tickets t ON t.id = m.ticket_id
            LEFT JOIN support_ticket_reads r ON r.ticket_id = m.ticket_id AND r.user_id = ?
            WHERE t.company_id = ? AND m.author_type = 'admin' AND m.id > COALESCE(r.last_read_id, 0)
            ORDER BY m.id DESC");
        $st->execute([$userId, $companyId]);
        $rows = $st->fetchAll();
        if (!$rows) { return ['total' => 0, 'latest_id' => 0, 'latest' => null]; }
        $top = $rows[0];
        return ['total' => count($rows), 'latest_id' => (int)$top['id'], 'latest' => [
            'ticket_id' => (int)$top['ticket_id'], 'no' => self::number((int)$top['ticket_id']), 'preview' => mb_substr((string)$top['body'], 0, 120),
        ]];
    }

    public static function list(?int $companyId = null, string $q = '', string $status = '', array $f = []): array
    {
        $w = ['1=1'];
        $p = [];
        if ($companyId !== null) {
            $w[] = "(t.company_id = ? OR (t.company_id IS NULL AND t.source = 'telegram' AND t.user_id = ?))";
            array_push($p, $companyId, (int)($f['user_id'] ?? 0));
        }
        if (isset(self::STATUS[$status])) { $w[] = 't.status = ?'; $p[] = $status; }
        if (isset(self::SOURCES[$f['source'] ?? ''])) { $w[] = 't.source = ?'; $p[] = $f['source']; }
        if (!empty($f['unread'])) { $w[] = "EXISTS (SELECT 1 FROM support_messages u WHERE u.ticket_id = t.id AND u.author_type = 'tenant' AND u.id > t.admin_read_id)"; }
        if ($q !== '') {
            $w[] = '(t.subject LIKE ? OR c.name LIKE ? OR t.contact_name LIKE ? OR t.contact_username LIKE ? OR t.id = ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($p, $like, $like, $like, $like, (int)preg_replace('/\D/', '', $q));
        }
        $st = Database::getInstance()->prepare("SELECT t.*, c.name AS company_name,
                (SELECT COUNT(*) FROM support_messages u WHERE u.ticket_id = t.id AND u.author_type = 'tenant' AND u.id > t.admin_read_id) AS unread,
                (SELECT CONCAT(x.kind, '|', LEFT(x.body, 80)) FROM support_messages x WHERE x.ticket_id = t.id ORDER BY x.id DESC LIMIT 1) AS last_message
            FROM support_tickets t LEFT JOIN companies c ON c.id = t.company_id WHERE "
            . implode(' AND ', $w) . " ORDER BY (t.status = 'closed'), t.updated_at DESC, t.id DESC LIMIT 200");
        $st->execute($p);
        return $st->fetchAll();
    }

    /** Companies of a bot user — only through the Telegram ID that the CRM itself verified at sign-in. */
    public static function verifiedCompanies(?int $userId): array
    {
        if (!$userId) { return []; }
        $st = Database::getInstance()->prepare("SELECT c.id, c.name, cu.role FROM company_users cu JOIN companies c ON c.id = cu.company_id WHERE cu.user_id = ? AND cu.status = 'active' ORDER BY cu.id");
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function history(array $t): array
    {
        if ($t['tg_user_id']) { $w = 'tg_user_id = ?'; $v = $t['tg_user_id']; }
        elseif ($t['company_id']) { $w = 'company_id = ?'; $v = $t['company_id']; }
        elseif ($t['contact'] !== '') { $w = 'contact = ?'; $v = $t['contact']; }
        else { return []; }
        $st = Database::getInstance()->prepare("SELECT id, subject, status, created_at FROM support_tickets WHERE {$w} AND id <> ? ORDER BY id DESC LIMIT 8");
        $st->execute([$v, $t['id']]);
        return $st->fetchAll();
    }

    public static function number(int $id): string
    {
        return 'SF-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    }

    public static function requestAccess(int $ticketId, string $admin, string $reason, int $minutes): void
    {
        $t = self::find($ticketId);
        if (!$t || $t['status'] === 'closed' || $t['company_id'] === null) { throw new \RuntimeException('Обращение не найдено, закрыто или не связано с компанией.'); }
        $reason = self::clean($reason, 5, 300, 'Причина');
        if (!in_array($minutes, [15, 30, 60], true)) { throw new \RuntimeException('Срок — 15, 30 или 60 минут.'); }
        $db = Database::getInstance();
        $st = $db->prepare("SELECT 1 FROM support_access_requests WHERE ticket_id=? AND admin_username=? AND (status='pending' OR (status='approved' AND expires_at > NOW()))");
        $st->execute([$ticketId, $admin]);
        if ($st->fetchColumn()) { throw new \RuntimeException('Запрос уже открыт.'); }
        $db->prepare('INSERT INTO support_access_requests (company_id, ticket_id, admin_username, reason, minutes) VALUES (?,?,?,?,?)')
           ->execute([(int)$t['company_id'], $ticketId, $admin, $reason, $minutes]);
    }

    /** Owner's decision, company-scoped. $action: approve | deny | revoke. */
    public static function decide(int $requestId, int $companyId, int $userId, string $action): void
    {
        $sql = match ($action) {
            'approve' => "UPDATE support_access_requests SET status='approved', decided_by_user=?, decided_at=NOW(), expires_at = NOW() + INTERVAL minutes MINUTE WHERE id=? AND company_id=? AND status='pending'",
            'deny' => "UPDATE support_access_requests SET status='denied', decided_by_user=?, decided_at=NOW() WHERE id=? AND company_id=? AND status='pending'",
            'revoke' => "UPDATE support_access_requests SET status='revoked', decided_by_user=?, decided_at=NOW() WHERE id=? AND company_id=? AND status='approved'",
            default => throw new \RuntimeException('Неизвестное действие.'),
        };
        $st = Database::getInstance()->prepare($sql);
        $st->execute([$userId, $requestId, $companyId]);
        if ($st->rowCount() !== 1) { throw new \RuntimeException('Запрос не найден или уже обработан.'); }
    }

    public static function accessRequests(?int $companyId = null, ?int $ticketId = null): array
    {
        $w = ['1=1'];
        $p = [];
        if ($companyId !== null) { $w[] = 'r.company_id = ?'; $p[] = $companyId; }
        if ($ticketId !== null) { $w[] = 'r.ticket_id = ?'; $p[] = $ticketId; }
        $st = Database::getInstance()->prepare("SELECT r.*, c.name AS company_name, (r.status='approved' AND r.expires_at > NOW()) AS live FROM support_access_requests r JOIN companies c ON c.id = r.company_id WHERE "
            . implode(' AND ', $w) . ' ORDER BY r.id DESC LIMIT 100');
        $st->execute($p);
        return $st->fetchAll();
    }

    public static function openGrants(): int
    {
        return (int)Database::getInstance()->query("SELECT COUNT(*) FROM support_access_requests WHERE status='approved' AND expires_at > NOW()")->fetchColumn();
    }

    /** Metadata only, and only while this admin holds a live grant for this ticket. */
    public static function diagnostics(int $ticketId, string $admin): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare("SELECT company_id, expires_at FROM support_access_requests WHERE ticket_id=? AND admin_username=? AND status='approved' AND expires_at > NOW() ORDER BY id DESC LIMIT 1");
        $st->execute([$ticketId, $admin]);
        if (!($g = $st->fetch())) { return null; }
        $st = $db->prepare('SELECT u.first_name, cu.role, cu.status, (SELECT MAX(created_at) FROM activity_logs a WHERE a.user_id = u.id AND a.company_id = cu.company_id) AS last_seen FROM company_users cu JOIN users u ON u.id = cu.user_id WHERE cu.company_id = ? ORDER BY cu.id');
        $st->execute([(int)$g['company_id']]);
        $members = $st->fetchAll();
        $st = $db->prepare('SELECT action, created_at FROM activity_logs WHERE company_id = ? ORDER BY id DESC LIMIT 30');
        $st->execute([(int)$g['company_id']]);
        return ['expires_at' => $g['expires_at'], 'members' => $members, 'events' => $st->fetchAll()];
    }
}
