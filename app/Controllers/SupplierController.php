<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\Supplier;
use App\Models\CashAccount;
use App\Services\ActivityLogger;
use App\Services\FinanceService;
use App\Services\PurchaseService;

class SupplierController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('suppliers.view');
        $companyId = CompanyMiddleware::companyId();
        $search    = trim((string)($_GET['q'] ?? ''));
        $suppliers = Supplier::allForCompany($companyId, $search);

        $pageTitle = 'Поставщики';
        ob_start();
        require ROOT_DIR . '/views/suppliers/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('suppliers.create');
        $pageTitle = 'Новый поставщик';
        $error     = $_SESSION['supplier_error'] ?? null;
        $old       = $_SESSION['supplier_old'] ?? [];
        unset($_SESSION['supplier_error'], $_SESSION['supplier_old']);
        ob_start();
        require ROOT_DIR . '/views/suppliers/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function store(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('suppliers.create');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $v = Validator::make($_POST)
            ->required('name', 'Название')
            ->maxLen('name', 200, 'Название')
            ->phone('phone')
            ->maxLen('address', 255, 'Адрес')
            ->maxLen('tax_id', 50, 'ИНН');

        $data = [
            'name'    => trim((string)($_POST['name'] ?? '')),
            'phone'   => trim((string)($_POST['phone'] ?? '')),
            'address' => trim((string)($_POST['address'] ?? '')),
            'tax_id'  => trim((string)($_POST['tax_id'] ?? '')),
        ];

        $error = $v->isValid() ? null : $v->firstError();
        if ($error === null && $data['tax_id'] !== '' && Supplier::taxIdExists($companyId, $data['tax_id'])) {
            $error = 'Поставщик с таким ИНН уже существует.';
        }

        if ($error !== null) {
            $_SESSION['supplier_error'] = $error;
            $_SESSION['supplier_old']   = $_POST;
            Response::redirect('/suppliers/create');
        }

        if ($data['phone'] !== '') {
            $data['phone'] = Validator::normalizePhone($data['phone']);
        }

        $id = Supplier::create($companyId, $data);
        ActivityLogger::log('supplier_created', $companyId, (int)$_SESSION['user_id'], 'supplier', $id);
        $_SESSION['flash_success'] = 'Поставщик добавлен.';
        Response::redirect('/suppliers');
    }

    public function show(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('suppliers.view');
        $companyId = CompanyMiddleware::companyId();
        $supplier  = Supplier::findForCompany((int)$id, $companyId);
        if (!$supplier) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        $supplier['payable'] = Supplier::payable((int)$id, $companyId);
        $purchases = PurchaseService::listForCompany($companyId);
        $purchases = array_values(array_filter($purchases, fn($p) => (int)$p['supplier_id'] === (int)$id));

        $canPay          = PermissionMiddleware::can('supplier_payments.create');
        $supplierPayments = FinanceService::supplierPayments($companyId, (int)$id);
        $cashBalance     = CashAccount::balance($companyId, (int)CashAccount::defaultForCompany($companyId)['id']);
        $payError        = $_SESSION['supplier_pay_error'] ?? null;
        unset($_SESSION['supplier_pay_error']);

        $pageTitle = $supplier['name'];
        ob_start();
        require ROOT_DIR . '/views/suppliers/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function pay(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('supplier_payments.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId  = CompanyMiddleware::companyId();
        $userId     = (int)$_SESSION['user_id'];
        $supplierId = (int)$id;
        if (!Supplier::findForCompany($supplierId, $companyId)) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        $amount = FinanceController::amount($_POST['amount'] ?? '');
        $note   = trim((string)($_POST['note'] ?? ''));
        try {
            $r = FinanceService::paySupplier($companyId, $supplierId, $amount, $note !== '' ? $note : null, $userId, FinanceController::key());
            if (!$r['duplicate']) {
                ActivityLogger::log('supplier_payment_created', $companyId, $userId, 'supplier_payment', $r['id'], ['supplier_id' => $supplierId, 'amount' => $amount]);
            }
            $_SESSION['flash_success'] = 'Оплата ' . $r['payment_number'] . ' проведена.';
        } catch (\Throwable $e) {
            $_SESSION['supplier_pay_error'] = $e->getMessage();
        }
        Response::redirect('/suppliers/' . $supplierId);
    }

    public function reversePayment(string $id, string $paymentId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('supplier_payments.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId  = CompanyMiddleware::companyId();
        $userId     = (int)$_SESSION['user_id'];
        $supplierId = (int)$id;
        try {
            $check = \App\Core\Database::getInstance()->prepare('SELECT id FROM supplier_payments WHERE id = ? AND company_id = ? AND supplier_id = ?');
            $check->execute([(int)$paymentId, $companyId, $supplierId]);
            if (!$check->fetchColumn()) {
                throw new \RuntimeException('Платёж не найден.');
            }
            $revId = FinanceService::reverseSupplierPayment($companyId, (int)$paymentId, $userId);
            ActivityLogger::log('supplier_payment_reversed', $companyId, $userId, 'supplier_payment', (int)$paymentId, ['reversal_id' => $revId]);
            $_SESSION['flash_success'] = 'Оплата сторнирована: деньги вернулись в кассу.';
        } catch (\Throwable $e) {
            $_SESSION['supplier_pay_error'] = $e->getMessage();
        }
        Response::redirect('/suppliers/' . $supplierId);
    }

    public function edit(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('suppliers.edit');
        $companyId = CompanyMiddleware::companyId();
        $supplier  = Supplier::findForCompany((int)$id, $companyId);
        if (!$supplier) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $pageTitle = 'Редактировать поставщика';
        $error     = $_SESSION['supplier_error'] ?? null;
        unset($_SESSION['supplier_error']);
        ob_start();
        require ROOT_DIR . '/views/suppliers/edit.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function update(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('suppliers.edit');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $supplier  = Supplier::findForCompany((int)$id, $companyId);
        if (!$supplier) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $v = Validator::make($_POST)
            ->required('name', 'Название')
            ->maxLen('name', 200, 'Название')
            ->phone('phone')
            ->maxLen('address', 255, 'Адрес')
            ->maxLen('tax_id', 50, 'ИНН');

        $data = [
            'name'    => trim((string)($_POST['name'] ?? '')),
            'phone'   => trim((string)($_POST['phone'] ?? '')),
            'address' => trim((string)($_POST['address'] ?? '')),
            'tax_id'  => trim((string)($_POST['tax_id'] ?? '')),
            'status'  => in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active',
        ];

        $error = $v->isValid() ? null : $v->firstError();
        if ($error === null && $data['tax_id'] !== '' && Supplier::taxIdExists($companyId, $data['tax_id'], (int)$id)) {
            $error = 'Поставщик с таким ИНН уже существует.';
        }

        if ($error !== null) {
            $_SESSION['supplier_error'] = $error;
            Response::redirect('/suppliers/' . $id . '/edit');
        }

        if ($data['phone'] !== '') {
            $data['phone'] = Validator::normalizePhone($data['phone']);
        }

        Supplier::update((int)$id, $companyId, $data);
        ActivityLogger::log('supplier_updated', $companyId, (int)$_SESSION['user_id'], 'supplier', (int)$id);
        $_SESSION['flash_success'] = 'Поставщик обновлён.';
        Response::redirect('/suppliers');
    }

    public function search(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('suppliers.view');
        $companyId = CompanyMiddleware::companyId();
        $q         = trim($_GET['q'] ?? '');
        if ($q === '') {
            Response::json([]);
        }
        Response::json(Supplier::search($companyId, $q));
    }
}
