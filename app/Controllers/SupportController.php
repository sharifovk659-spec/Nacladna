<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Services\ActivityLogger;
use App\Services\RateLimiter;
use App\Services\SupportService;

/** PHASE 13 — tenant side of support. Works while the subscription is expired (that is when it is needed). */
class SupportController
{
    private function guard(bool $post = false): int
    {
        CompanyMiddleware::check();
        if ($post) { Csrf::verifyRequest(); }
        if (($_SESSION['company_role'] ?? '') === 'sales_agent') { Response::redirect('/agent'); }
        return CompanyMiddleware::companyId();
    }

    private function author(): string
    {
        return trim(($_SESSION['user']['first_name'] ?? '') . ' ' . ($_SESSION['user']['last_name'] ?? '')) ?: 'Клиент';
    }

    private function render(string $view, string $pageTitle, array $data): void
    {
        $flashSuccess = $_SESSION['flash_success'] ?? null;
        $flashError = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
        extract($data);
        ob_start();
        require ROOT_DIR . "/views/support/{$view}.php";
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function index(): void
    {
        $cid = $this->guard();
        $tickets = SupportService::list($cid, '', '', ['user_id' => (int)$_SESSION['user_id']]);
        $access = CompanyMiddleware::isOwner() ? SupportService::accessRequests($cid) : [];
        $contact = \App\Services\BillingService::setting('support_contact');
        $botUrl = \App\Services\SupportTelegram::botUrl();
        $this->render('index', 'Поддержка', compact('tickets', 'access', 'contact', 'botUrl'));
    }

    public function store(): void
    {
        $cid = $this->guard(true);
        try {
            (new RateLimiter())->enforce('support:' . (int)$_SESSION['user_id'], 5, 600, 'Слишком много обращений. Повторите позже.');
            $id = SupportService::create($cid, (int)$_SESSION['user_id'], $this->author(), (string)($_POST['subject'] ?? ''), (string)($_POST['body'] ?? ''), (string)($_POST['priority'] ?? ''));
            ActivityLogger::log('support_ticket', $cid, (int)$_SESSION['user_id'], 'support_ticket', $id);
            Response::redirect('/support/' . $id);
        } catch (\RuntimeException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            Response::redirect('/support');
        }
    }

    private function ticket(int $id, int $companyId): array
    {
        $t = SupportService::find($id, $companyId, (int)$_SESSION['user_id']);
        if (!$t) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            exit;
        }
        return $t;
    }

    public function show(string $id): void
    {
        $cid = $this->guard();
        $ticket = $this->ticket((int)$id, $cid);
        SupportService::tenantMarkRead((int)$id, (int)$_SESSION['user_id']);
        $this->render('show', SupportService::number((int)$id), compact('ticket'));
    }

    /** Lightweight JSON for the bell/menu badge and new-reply popup. Polled, so this must stay cheap. */
    public function unread(): void
    {
        $cid = $this->guard();
        header('Cache-Control: no-store');
        Response::json(['ok' => true] + SupportService::tenantUnread($cid, (int)$_SESSION['user_id']));
    }

    public function reply(string $id): void
    {
        $cid = $this->guard(true);
        $this->ticket((int)$id, $cid);
        try {
            SupportService::reply((int)$id, 'tenant', $this->author(), (string)($_POST['body'] ?? ''));
        } catch (\RuntimeException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }
        Response::redirect('/support/' . (int)$id);
    }

    public function file(string $id): void
    {
        $cid = $this->guard();
        $st = \App\Core\Database::getInstance()->prepare('SELECT * FROM support_messages WHERE id = ?');
        $st->execute([(int)$id]);
        $m = $st->fetch();
        if (!$m || !SupportService::find((int)$m['ticket_id'], $cid, (int)$_SESSION['user_id'])) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        \App\Services\SupportTelegram::serve($m);
    }

    public function decideAccess(string $id, string $action): void
    {
        $cid = $this->guard(true);
        if (!CompanyMiddleware::isOwner()) {
            http_response_code(403);
            die('Только владелец компании может разрешить доступ.');
        }
        try {
            SupportService::decide((int)$id, $cid, (int)$_SESSION['user_id'], $action);
            ActivityLogger::log('support_access_' . $action, $cid, (int)$_SESSION['user_id'], 'support_access', (int)$id);
            $_SESSION['flash_success'] = ['approve' => 'Временный доступ разрешён.', 'revoke' => 'Доступ отозван.', 'deny' => 'Запрос отклонён.'][$action];
        } catch (\RuntimeException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }
        Response::redirect('/support');
    }
}
