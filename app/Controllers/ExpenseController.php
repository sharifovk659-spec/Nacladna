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

class ExpenseController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('expenses.view');
        $companyId = CompanyMiddleware::companyId();

        $category = trim((string)($_GET['category'] ?? ''));
        $from     = self::date($_GET['from'] ?? null);
        $to       = self::date($_GET['to'] ?? null);
        $expenses = FinanceService::listExpenses($companyId, $category, $from, $to);
        $total    = FinanceService::expenseTotal($companyId, $from, $to);
        $canCreate = PermissionMiddleware::can('expenses.create');
        $categories = FinanceService::EXPENSE_CATEGORIES;
        $flash = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_success']);

        $pageTitle = 'Расходы';
        ob_start();
        require ROOT_DIR . '/views/expenses/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('expenses.create');
        $companyId  = CompanyMiddleware::companyId();
        $account    = CashAccount::defaultForCompany($companyId);
        $balance    = CashAccount::balance($companyId, (int)$account['id']);
        $categories = FinanceService::EXPENSE_CATEGORIES;
        $error = $_SESSION['expense_error'] ?? null;
        $old   = $_SESSION['expense_old'] ?? [];
        unset($_SESSION['expense_error'], $_SESSION['expense_old']);

        $pageTitle = 'Новый расход';
        ob_start();
        require ROOT_DIR . '/views/expenses/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function store(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('expenses.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        $amount    = FinanceController::amount($_POST['amount'] ?? '');
        $category  = trim((string)($_POST['category'] ?? ''));
        $note      = trim((string)($_POST['note'] ?? ''));
        $date      = self::date($_POST['expense_date'] ?? null) ?? date('Y-m-d');

        try {
            $r = FinanceService::createExpense($companyId, $amount, $category, $note !== '' ? $note : null, $date, $userId, FinanceController::key());
            if (!$r['duplicate']) {
                ActivityLogger::log('expense_created', $companyId, $userId, 'expense', $r['id'], ['amount' => $amount, 'category' => $category]);
            }
            $_SESSION['flash_success'] = 'Расход ' . $r['expense_number'] . ' проведён.';
            Response::redirect('/expenses/' . $r['id']);
        } catch (\Throwable $e) {
            $_SESSION['expense_error'] = $e->getMessage();
            $_SESSION['expense_old'] = ['amount' => $_POST['amount'] ?? '', 'category' => $category, 'note' => $note, 'expense_date' => $date];
            Response::redirect('/expenses/create');
        }
    }

    public function show(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('expenses.view');
        $companyId = CompanyMiddleware::companyId();
        $expense = FinanceService::findExpense($companyId, (int)$id);
        if (!$expense) { http_response_code(404); die('Not found'); }
        $canCreate = PermissionMiddleware::can('expenses.create');
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['expense_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['expense_error']);

        $pageTitle = 'Документ расхода';
        ob_start();
        require ROOT_DIR . '/views/expenses/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function reverse(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('expenses.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        try {
            $revId = FinanceService::reverseExpense($companyId, (int)$id, $userId);
            ActivityLogger::log('expense_reversed', $companyId, $userId, 'expense', (int)$id, ['reversal_id' => $revId]);
            $_SESSION['flash_success'] = 'Расход сторнирован: деньги вернулись в кассу.';
        } catch (\Throwable $e) {
            $_SESSION['expense_error'] = $e->getMessage();
        }
        Response::redirect('/expenses/' . (int)$id);
    }

    private static function date(mixed $v): ?string
    {
        $v = trim((string)$v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }
}
