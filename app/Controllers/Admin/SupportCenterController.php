<?php

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Services\BillingService as Billing;
use App\Services\SupportService;
use App\Services\SupportTelegram;

/** Super Admin support console: CRM, Telegram and website requests in one three-pane screen. */
class SupportCenterController extends PlatformController
{
    public function index(): void
    {
        AdminAuthController::requireAdmin();
        $this->screen(0);
    }

    public function show(string $id): void
    {
        AdminAuthController::requireAdmin();
        if (!SupportService::find((int)$id)) { http_response_code(404); echo 'Ticket not found'; exit; }
        $this->screen((int)$id);
    }

    private function filters(): array
    {
        return ['q' => trim((string)($_GET['q'] ?? '')), 'status' => (string)($_GET['status'] ?? ''),
            'source' => (string)($_GET['source'] ?? ''), 'unread' => !empty($_GET['unread'])];
    }

    private function data(int $id): array
    {
        $f = $this->filters();
        $t = $id ? SupportService::find($id) : null;
        if ($t && AdminAuthController::can('support')) { SupportService::markRead($id); }
        $rows = SupportService::list(null, $f['q'], $f['status'], $f);
        return ['f' => $f, 'rows' => $rows, 't' => $t, 'unreadTotal' => SupportService::unreadTotal()];
    }

    private function screen(int $id): void
    {
        $d = $this->data($id);
        $t = $d['t'];
        $d['requests'] = $d['history'] = $d['companies'] = $d['subs'] = [];
        $d['diag'] = null;
        if ($t) {
            $d['requests'] = SupportService::accessRequests(null, $id);
            $d['diag'] = SupportService::diagnostics($id, (string)$_SESSION['admin_username']);
            if ($d['diag']) { self::audit('support_diagnostics_view', (int)$t['company_id'], ['ticket' => $id]); }
            $d['history'] = SupportService::history($t);
            $d['companies'] = $t['company_id']
                ? [['id' => (int)$t['company_id'], 'name' => $t['company_name'], 'role' => '']]
                : SupportService::verifiedCompanies($t['user_id'] ? (int)$t['user_id'] : null);
            // Tariff and expiry are billing data.
            if ($d['companies'] && AdminAuthController::can('billing')) {
                $ids = array_column($d['companies'], 'id');
                foreach (Billing::companies() as $c) { if (in_array($c['id'], $ids)) { $d['subs'][(int)$c['id']] = $c; } }
            }
        }
        $link = null;
        if (AdminAuthController::can('support')) {
            $st = Database::getInstance()->prepare('SELECT * FROM support_admin_links WHERE admin_username = ?');
            $st->execute([$_SESSION['admin_username']]);
            $link = $st->fetch() ?: [];
        }
        $d['link'] = $link;
        $d['newLink'] = $_SESSION['support_link'] ?? null;
        unset($_SESSION['support_link']);
        $this->page('support', 'Поддержка', 'support', $d);
    }

    /** Live refresh: server-rendered fragments, so escaping is done in one place. Does not extend the idle timeout. */
    public function poll(): void
    {
        AdminAuthController::requireAdmin('view', false);
        session_write_close();
        if (AdminAuthController::can('support')) { SupportTelegram::retryDue(3); }
        $id = (int)($_GET['ticket'] ?? 0);
        $d = $this->data($id);
        $newest = (int)Database::getInstance()->query("SELECT COALESCE(MAX(id),0) FROM support_messages WHERE author_type='tenant'")->fetchColumn();
        extract($d);
        ob_start();
        require ROOT_DIR . '/views/admin/_support_list.php';
        $list = ob_get_clean();
        $messages = '';
        if ($t) {
            ob_start();
            require ROOT_DIR . '/views/admin/_support_messages.php';
            $messages = ob_get_clean();
        }
        header('Cache-Control: no-store');
        Response::json(['list' => $list, 'messages' => $messages, 'status' => $t['status'] ?? '', 'unread' => $unreadTotal, 'newest' => $newest]);
    }

    /** Lightweight JSON for the global sidebar/bell badge and popup on every admin page. Kept cheap: one COUNT. */
    public function unread(): void
    {
        AdminAuthController::requireAdmin('view', false);
        session_write_close();
        header('Cache-Control: no-store');
        $total = SupportService::unreadTotal();
        $latest = null;
        $latestId = 0;
        if ($total > 0) {
            $db = Database::getInstance();
            $row = $db->query("SELECT m.id, m.ticket_id, c.name AS company_name, t.contact_name
                FROM support_messages m JOIN support_tickets t ON t.id = m.ticket_id LEFT JOIN companies c ON c.id = t.company_id
                WHERE m.author_type = 'tenant' AND m.id > t.admin_read_id ORDER BY m.id DESC LIMIT 1")->fetch();
            if ($row) {
                $latestId = (int)$row['id'];
                $latest = ['ticket_id' => (int)$row['ticket_id'], 'no' => SupportService::number((int)$row['ticket_id']),
                    'company' => $row['company_name'] ?: ($row['contact_name'] ?: 'Клиент')];
            }
        }
        Response::json(['ok' => true, 'total' => $total, 'latest_id' => $latestId, 'latest' => $latest]);
    }

    private function ticket(int $id): array
    {
        $t = SupportService::find($id);
        if (!$t) { throw new \RuntimeException('Обращение не найдено.'); }
        return $t;
    }

    public function reply(string $id): void
    {
        $this->act('support', '/admin/support/' . (int)$id, 'Ответ сохранён.', function () use ($id) {
            $t = $this->ticket((int)$id);
            if ($t['status'] === 'closed') { throw new \RuntimeException('Обращение закрыто. Смените статус, чтобы ответить.'); }
            $file = null;
            $up = $_FILES['file'] ?? null;
            if ($up && $up['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name']) || $up['size'] > SupportTelegram::MAX_UPLOAD) {
                    throw new \RuntimeException('Файл не принят (до 10 МБ).');
                }
                try {
                    $file = SupportTelegram::store((string)file_get_contents($up['tmp_name']), (string)$up['name'], SupportTelegram::MAX_UPLOAD);
                } catch (\RuntimeException $e) {
                    throw new \RuntimeException($e->getMessage() === 'type' ? 'Этот тип файла не поддерживается.' : 'Файл не принят (до 10 МБ).');
                }
            }
            SupportService::reply((int)$id, 'admin', (string)$_SESSION['admin_username'], (string)($_POST['body'] ?? ''), $file, (string)($_POST['client_key'] ?? ''));
            self::audit('support_reply', $t['company_id'] ? (int)$t['company_id'] : null, ['ticket' => (int)$id, 'file' => (bool)$file]);
        });
    }

    public function status(string $id): void
    {
        $this->act('support', '/admin/support/' . (int)$id, 'Статус изменён.', function () use ($id) {
            $t = $this->ticket((int)$id);
            SupportService::setStatus((int)$id, (string)($_POST['status'] ?? ''));
            self::audit('support_status', $t['company_id'] ? (int)$t['company_id'] : null, ['ticket' => (int)$id, 'status' => $_POST['status']]);
        });
    }

    public function close(string $id): void
    {
        $this->act('support', '/admin/support/' . (int)$id, 'Обращение закрыто.', function () use ($id) {
            $t = $this->ticket((int)$id);
            SupportService::close((int)$id);
            self::audit('support_close', $t['company_id'] ? (int)$t['company_id'] : null, ['ticket' => (int)$id]);
        });
    }

    public function access(string $id): void
    {
        $this->act('support', '/admin/support/' . (int)$id, 'Запрос отправлен владельцу компании.', function () use ($id) {
            SupportService::requestAccess((int)$id, (string)$_SESSION['admin_username'], (string)($_POST['reason'] ?? ''), (int)($_POST['minutes'] ?? 0));
            $t = $this->ticket((int)$id);
            self::audit('support_access_request', (int)$t['company_id'], ['ticket' => (int)$id, 'minutes' => (int)$_POST['minutes'], 'reason' => $_POST['reason']]);
        });
    }

    public function retry(string $id, string $messageId): void
    {
        $this->act('support', '/admin/support/' . (int)$id, 'Повторная отправка выполнена.', function () use ($id, $messageId) {
            $this->ticket((int)$id);
            SupportService::retry((int)$id, (int)$messageId);
            self::audit('support_retry', null, ['ticket' => (int)$id, 'message' => (int)$messageId]);
        });
    }

    public function file(string $messageId): void
    {
        AdminAuthController::requireAdmin();
        session_write_close();
        $st = Database::getInstance()->prepare('SELECT * FROM support_messages WHERE id = ?');
        $st->execute([(int)$messageId]);
        $m = $st->fetch();
        if (!$m) { http_response_code(404); echo 'File not found'; return; }
        SupportTelegram::serve($m);
    }

    /** Connect / confirm / disconnect the admin's own Telegram for alerts. */
    public function telegram(string $action): void
    {
        $back = '/admin/support';
        $ok = ['link' => 'Ссылка создана. Она одноразовая и действует 10 минут.', 'confirm' => 'Telegram подключён.', 'unlink' => 'Telegram отключён.'][$action] ?? '';
        $this->act('support', $back, $ok, function () use ($action) {
            $db = Database::getInstance();
            $me = (string)$_SESSION['admin_username'];
            if ($action === 'link') {
                if (SupportTelegram::botUrl() === '') { throw new \RuntimeException('Бот поддержки не настроен.'); }
                $token = bin2hex(random_bytes(16));
                $db->prepare('INSERT INTO support_admin_links (admin_username, token_hash, token_expires_at) VALUES (?,?,NOW() + INTERVAL 10 MINUTE)
                    ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), token_expires_at = VALUES(token_expires_at), pending_chat_id = NULL')
                   ->execute([$me, hash('sha256', $token)]);
                $_SESSION['support_link'] = SupportTelegram::botUrl() . '?start=adm_' . $token;
            } elseif ($action === 'confirm') {
                $st = $db->prepare("UPDATE support_admin_links SET chat_id = pending_chat_id, name = pending_name, linked_at = NOW(), pending_chat_id = NULL WHERE admin_username = ? AND pending_chat_id IS NOT NULL AND token_expires_at > NOW()");
                $st->execute([$me]);
                if ($st->rowCount() !== 1) { throw new \RuntimeException('Нет ожидающего подключения или срок ссылки истёк.'); }
                $st = $db->prepare('SELECT chat_id FROM support_admin_links WHERE admin_username = ?');
                $st->execute([$me]);
                SupportTelegram::send((int)$st->fetchColumn(), "✅ Огоҳиҳои SAVFIN Support пайваст шуданд.\nУведомления о новых обращениях подключены.");
            } elseif ($action === 'unlink') {
                $db->prepare('DELETE FROM support_admin_links WHERE admin_username = ?')->execute([$me]);
            } else {
                throw new \RuntimeException('Неизвестное действие.');
            }
            self::audit('support_telegram_' . $action);
        });
    }
}
