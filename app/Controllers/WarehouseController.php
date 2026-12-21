<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Models\Warehouse;
use App\Services\ActivityLogger;

class WarehouseController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('warehouses.view');
        $companyId  = CompanyMiddleware::companyId();
        $warehouses = Warehouse::allForCompany($companyId);

        $pageTitle = 'Склады';
        ob_start();
        require ROOT_DIR . '/views/warehouses/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('warehouses.create');
        $pageTitle = 'Новый склад';
        $error     = $_SESSION['warehouse_error'] ?? null;
        $old       = $_SESSION['warehouse_old'] ?? [];
        unset($_SESSION['warehouse_error'], $_SESSION['warehouse_old']);
        ob_start();
        require ROOT_DIR . '/views/warehouses/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function store(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('warehouses.create');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $v = Validator::make($_POST)
            ->required('name', 'Название склада')
            ->maxLen('name', 150, 'Название склада');

        $name  = trim((string)($_POST['name'] ?? ''));
        $error = $v->isValid() ? null : $v->firstError();
        if ($error === null && Warehouse::nameExists($companyId, $name)) {
            $error = 'Склад с таким названием уже существует.';
        }

        if ($error === null) {
            try { \App\Services\BillingService::assertWithinLimit($companyId, 'warehouses'); }
            catch (\RuntimeException $e) { $error = $e->getMessage(); }
        }

        if ($error !== null) {
            $_SESSION['warehouse_error'] = $error;
            $_SESSION['warehouse_old']   = $_POST;
            Response::redirect('/warehouses/create');
        }

        $address         = trim((string)($_POST['address'] ?? ''));
        $responsibleName = trim((string)($_POST['responsible_name'] ?? ''));
        $id = Warehouse::create($companyId, $name, $address, $responsibleName);
        ActivityLogger::log('warehouse_created', $companyId, (int)$_SESSION['user_id'], 'warehouse', $id);
        $_SESSION['flash_success'] = 'Склад добавлен.';
        Response::redirect('/warehouses');
    }

    public function edit(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('warehouses.edit');
        $companyId = CompanyMiddleware::companyId();
        $warehouse = Warehouse::findForCompany((int)$id, $companyId);
        if (!$warehouse) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $pageTitle = 'Редактировать склад';
        $error     = $_SESSION['warehouse_error'] ?? null;
        unset($_SESSION['warehouse_error']);
        ob_start();
        require ROOT_DIR . '/views/warehouses/edit.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function update(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('warehouses.edit');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $warehouse = Warehouse::findForCompany((int)$id, $companyId);
        if (!$warehouse) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        if ((int)$warehouse['is_default'] === 1) {
            // Default warehouse name/status is locked — it mirrors the
            // legacy single-stock model and must stay active & findable.
            $_SESSION['flash_success'] = 'Основной склад нельзя изменить.';
            Response::redirect('/warehouses');
        }

        $v = Validator::make($_POST)
            ->required('name', 'Название склада')
            ->maxLen('name', 150, 'Название склада');

        $name  = trim((string)($_POST['name'] ?? ''));
        $error = $v->isValid() ? null : $v->firstError();
        if ($error === null && Warehouse::nameExists($companyId, $name, (int)$id)) {
            $error = 'Склад с таким названием уже существует.';
        }

        if ($error !== null) {
            $_SESSION['warehouse_error'] = $error;
            Response::redirect('/warehouses/' . $id . '/edit');
        }

        $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true)
            ? $_POST['status'] : 'active';

        $address         = trim((string)($_POST['address'] ?? ''));
        $responsibleName = trim((string)($_POST['responsible_name'] ?? ''));
        Warehouse::update((int)$id, $companyId, $name, $status, $address, $responsibleName);
        ActivityLogger::log('warehouse_updated', $companyId, (int)$_SESSION['user_id'], 'warehouse', (int)$id);
        $_SESSION['flash_success'] = 'Склад обновлён.';
        Response::redirect('/warehouses');
    }
}
