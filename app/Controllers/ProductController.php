<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\Category;
use App\Models\Product;
use App\Services\ActivityLogger;

class ProductController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('products.view');
        $companyId  = CompanyMiddleware::companyId();
        $search     = trim($_GET['q'] ?? '');
        $status     = trim($_GET['status'] ?? '');
        $page       = max(1, (int)($_GET['page'] ?? 1));
        $categoryId = (int)($_GET['category_id'] ?? 0);
        $result     = Product::all($companyId, $search, $page, 20, $status, $categoryId);
        $categories = Category::allForCompany($companyId, 'active');

        $pageTitle = 'Товары';
        extract($result);
        ob_start();
        require ROOT_DIR . '/views/products/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('products.create');
        SubscriptionMiddleware::check();
        $companyId  = CompanyMiddleware::companyId();
        $pageTitle  = 'Новый товар';
        $error      = $_SESSION['product_error'] ?? null;
        $old        = $_SESSION['product_old'] ?? [];
        $categories = Category::allForCompany($companyId, 'active');
        unset($_SESSION['product_error'], $_SESSION['product_old']);
        ob_start();
        require ROOT_DIR . '/views/products/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function store(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('products.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $v = Validator::make($_POST)
            ->required('name', 'Название товара')
            ->maxLen('name', 200, 'Название товара')
            ->maxLen('sku', 100, 'SKU')
            ->maxLen('barcode', 100, 'Штрихкод')
            ->numeric('sale_price', 'Цена продажи')
            ->min('sale_price', 0, 'Цена продажи')
            ->numeric('purchase_price', 'Цена покупки')
            ->min('purchase_price', 0, 'Цена покупки')
            ->numeric('stock_quantity', 'Остаток')
            ->min('stock_quantity', 0, 'Остаток');

        if (!$v->isValid()) {
            $_SESSION['product_error'] = $v->firstError();
            $_SESSION['product_old']   = $_POST;
            Response::redirect('/products/create');
        }

        try {
            \App\Services\BillingService::assertWithinLimit($companyId, 'products');
        } catch (\RuntimeException $e) {
            $_SESSION['product_error'] = $e->getMessage();
            $_SESSION['product_old']   = $_POST;
            Response::redirect('/products/create');
        }

        $id = Product::create($companyId, [
            'name'           => trim((string)$_POST['name']),
            'category_id'    => (int)($_POST['category_id'] ?? 0),
            'sku'            => trim((string)($_POST['sku'] ?? '')),
            'barcode'        => trim((string)($_POST['barcode'] ?? '')),
            'unit'           => (string)($_POST['unit'] ?? 'шт'),
            'purchase_price' => trim((string)($_POST['purchase_price'] ?? '')),
            'sale_price'     => $_POST['sale_price'],
            'stock_quantity' => $_POST['stock_quantity'] ?? '0',
        ]);

        ActivityLogger::log('product_created', $companyId, (int)$_SESSION['user_id'], 'product', $id);
        $_SESSION['flash_success'] = 'Товар добавлен.';
        Response::redirect('/products');
    }

    public function edit(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('products.edit');
        SubscriptionMiddleware::check();
        $companyId = CompanyMiddleware::companyId();
        $product   = Product::findForCompany((int)$id, $companyId);
        if (!$product) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $pageTitle  = 'Редактировать товар';
        $error      = $_SESSION['product_error'] ?? null;
        $categories = Category::allForCompany($companyId, 'active');
        unset($_SESSION['product_error']);
        ob_start();
        require ROOT_DIR . '/views/products/edit.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function update(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('products.edit');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $product   = Product::findForCompany((int)$id, $companyId);
        if (!$product) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $v = Validator::make($_POST)
            ->required('name', 'Название товара')
            ->maxLen('name', 200, 'Название товара')
            ->maxLen('sku', 100, 'SKU')
            ->maxLen('barcode', 100, 'Штрихкод')
            ->numeric('sale_price', 'Цена продажи')
            ->min('sale_price', 0, 'Цена продажи')
            ->numeric('purchase_price', 'Цена покупки')
            ->min('purchase_price', 0, 'Цена покупки')
            ->numeric('stock_quantity', 'Остаток')
            ->min('stock_quantity', 0, 'Остаток');

        if (!$v->isValid()) {
            $_SESSION['product_error'] = $v->firstError();
            Response::redirect('/products/' . $id . '/edit');
        }

        $status = $_POST['status'] ?? 'active';
        if (!in_array($status, ['active', 'inactive'], true)) {
            $status = 'active';
        }

        $ok = Product::update((int)$id, $companyId, [
            'name'           => trim((string)$_POST['name']),
            'category_id'    => (int)($_POST['category_id'] ?? 0),
            'sku'            => trim((string)($_POST['sku'] ?? '')),
            'barcode'        => trim((string)($_POST['barcode'] ?? '')),
            'unit'           => (string)($_POST['unit'] ?? 'шт'),
            'purchase_price' => trim((string)($_POST['purchase_price'] ?? '')),
            'sale_price'     => $_POST['sale_price'],
            'stock_quantity' => $_POST['stock_quantity'] ?? '0',
            'status'         => $status,
        ]);

        if (!$ok) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        ActivityLogger::log('product_updated', $companyId, (int)$_SESSION['user_id'], 'product', (int)$id);
        $_SESSION['flash_success'] = 'Товар обновлён.';
        Response::redirect('/products');
    }

    public function search(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('products.view');
        $companyId = CompanyMiddleware::companyId();
        $q         = trim($_GET['q'] ?? '');
        $page      = max(1, (int) ($_GET['page'] ?? 1));
        $limit     = 20;
        $offset    = ($page - 1) * $limit;
        $items     = Product::search($companyId, $q, $limit, $offset);
        $total     = Product::searchCount($companyId, $q);
        header('X-Total-Count: ' . $total);
        header('X-Has-More: ' . (($offset + count($items)) < $total ? '1' : '0'));
        Response::json($items);
    }
}
