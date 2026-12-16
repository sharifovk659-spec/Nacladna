<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Models\Supplier;
use App\Services\ActivityLogger;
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

        $pageTitle = $supplier['name'];
        ob_start();
        require ROOT_DIR . '/views/suppliers/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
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
