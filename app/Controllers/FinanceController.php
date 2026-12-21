<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\CashAccount;
use App\Services\ActivityLogger;
use App\Services\FinanceService;

class FinanceController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('finance.view');
        $companyId = CompanyMiddleware::companyId();

        $account     = CashAccount::defaultForCompany($companyId);
        $balance     = CashAccount::balance($companyId, (int)$account['id']);
        $agentCash   = CashAccount::agentCashTotal($companyId);
        $canManage   = PermissionMiddleware::can('finance.manage');
        $canExpenses = PermissionMiddleware::can('expenses.view');
        $canReconcile = PermissionMiddleware::can('finance.reconcile');
        $canResult   = PermissionMiddleware::can('reports.profit.view');
        $flash       = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_success']);

        $pageTitle = 'Касса и счета';
        ob_start();
        require ROOT_DIR . '/views/finance/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function ledger(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('finance.view');
        $companyId = CompanyMiddleware::companyId();

        $account   = CashAccount::defaultForCompany($companyId);
        $balance   = CashAccount::balance($companyId, (int)$account['id']);
        $movements = CashAccount::movements($companyId, (int)$account['id'], 200);

        $pageTitle = 'История денег';
        ob_start();
        require ROOT_DIR . '/views/finance/ledger.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function depositForm(): void
    {
        $this->moneyForm('deposit');
    }

    public function withdrawForm(): void
    {
        $this->moneyForm('withdraw');
    }

    private function moneyForm(string $mode): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('finance.manage');
        $companyId = CompanyMiddleware::companyId();
        $account = CashAccount::defaultForCompany($companyId);
        $balance = CashAccount::balance($companyId, (int)$account['id']);
        $error   = $_SESSION['finance_error'] ?? null;
        unset($_SESSION['finance_error']);

        $pageTitle = $mode === 'deposit' ? 'Внести деньги' : 'Выдать деньги';
        ob_start();
        require ROOT_DIR . '/views/finance/money_form.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function deposit(): void
    {
        $this->moneyAction('deposit');
    }

    public function withdraw(): void
    {
        $this->moneyAction('withdraw');
    }

    private function moneyAction(string $mode): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('finance.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        $amount    = self::amount($_POST['amount'] ?? '');
        $note      = trim((string)($_POST['note'] ?? ''));
        $key       = self::key();

        try {
            $id = $mode === 'deposit'
                ? FinanceService::deposit($companyId, $amount, $note !== '' ? $note : null, $userId, $key)
                : FinanceService::withdraw($companyId, $amount, $note, $userId, $key);
            ActivityLogger::log('cash_' . $mode, $companyId, $userId, 'cash_movement', $id, ['amount' => $amount]);
            $_SESSION['flash_success'] = $mode === 'deposit' ? 'Деньги внесены в кассу.' : 'Деньги выданы из кассы.';
            Response::redirect('/finance');
        } catch (\Throwable $e) {
            $_SESSION['finance_error'] = $e->getMessage();
            Response::redirect('/finance/' . $mode);
        }
    }

    public function reconcileForm(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('finance.reconcile');
        $companyId = CompanyMiddleware::companyId();
        $account = CashAccount::defaultForCompany($companyId);
        $expected = CashAccount::balance($companyId, (int)$account['id']);
        $history = FinanceService::reconciliations($companyId);
        $error = $_SESSION['finance_error'] ?? null;
        $flash = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['finance_error'], $_SESSION['flash_success']);

        $pageTitle = 'Сверка кассы';
        ob_start();
        require ROOT_DIR . '/views/finance/reconcile.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function reconcile(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('finance.reconcile');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();
        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        $note = trim((string)($_POST['note'] ?? ''));
        try {
            $r = FinanceService::reconcile($companyId, self::amount($_POST['counted'] ?? ''), $note !== '' ? $note : null, $userId, self::key());
            if (!$r['duplicate']) {
                ActivityLogger::log('cash_reconciled', $companyId, $userId, 'cash_reconciliation', $r['id'], ['difference' => $r['difference']]);
            }
            $_SESSION['flash_success'] = 'Сверка ' . $r['number'] . ' записана. Расхождение: ' . $r['difference'] . ' с.';
        } catch (\Throwable $e) {
            $_SESSION['finance_error'] = $e->getMessage();
        }
        Response::redirect('/finance/reconcile');
    }

    /** "1 500,50" / "1500.5" → "1500.50"; anything else is passed through for the service to reject. */
    public static function amount(mixed $raw): string
    {
        $s = str_replace([' ', "\xC2\xA0"], '', trim((string)$raw));
        $s = str_replace(',', '.', $s);
        if (preg_match('/^\d+(\.\d{1,2})?$/', $s)) {
            return number_format((float)$s, 2, '.', '');
        }
        return $s;
    }

    public static function key(): ?string
    {
        $k = trim((string)($_POST['idempotency_key'] ?? ''));
        return preg_match('/^[A-Za-z0-9_-]{8,64}$/', $k) ? $k : null;
    }
}
