<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Models\Category;
use App\Services\ActivityLogger;

class CategoryController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('categories.view');
        $companyId  = CompanyMiddleware::companyId();
        $categories = Category::allForCompany($companyId);

        $pageTitle = 'Категории';
        ob_start();
        require ROOT_DIR . '/views/categories/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('categories.create');
        $companyId  = CompanyMiddleware::companyId();
        $pageTitle  = 'Новая категория';
        $error      = $_SESSION['category_error'] ?? null;
        $old        = $_SESSION['category_old'] ?? [];
        $categories = Category::allForCompany($companyId, 'active');
        unset($_SESSION['category_error'], $_SESSION['category_old']);
        ob_start();
        require ROOT_DIR . '/views/categories/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function store(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('categories.create');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $v = Validator::make($_POST)
            ->required('name', 'Название категории')
            ->maxLen('name', 150, 'Название категории');

        $name  = trim((string)($_POST['name'] ?? ''));
        $error = $v->isValid() ? null : $v->firstError();
        if ($error === null && Category::nameExists($companyId, $name)) {
            $error = 'Такая категория уже существует.';
        }

        if ($error !== null) {
            $_SESSION['category_error'] = $error;
            $_SESSION['category_old']   = $_POST;
            Response::redirect('/categories/create');
        }

        $parentId    = (int)($_POST['parent_id'] ?? 0) ?: null;
        $description = trim((string)($_POST['description'] ?? ''));
        $id = Category::create($companyId, $name, $parentId, $description);
        ActivityLogger::log('category_created', $companyId, (int)$_SESSION['user_id'], 'category', $id);
        $_SESSION['flash_success'] = 'Категория добавлена.';
        Response::redirect('/categories');
    }

    public function edit(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('categories.edit');
        $companyId = CompanyMiddleware::companyId();
        $category  = Category::findForCompany((int)$id, $companyId);
        if (!$category) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $pageTitle       = 'Редактировать категорию';
        $error           = $_SESSION['category_error'] ?? null;
        $otherCategories = array_filter(
            Category::allForCompany($companyId),
            static fn ($c) => (int)$c['id'] !== (int)$id
        );
        unset($_SESSION['category_error']);
        ob_start();
        require ROOT_DIR . '/views/categories/edit.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function update(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('categories.edit');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $category  = Category::findForCompany((int)$id, $companyId);
        if (!$category) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $v = Validator::make($_POST)
            ->required('name', 'Название категории')
            ->maxLen('name', 150, 'Название категории');

        $name  = trim((string)($_POST['name'] ?? ''));
        $error = $v->isValid() ? null : $v->firstError();
        if ($error === null && Category::nameExists($companyId, $name, (int)$id)) {
            $error = 'Такая категория уже существует.';
        }

        if ($error !== null) {
            $_SESSION['category_error'] = $error;
            Response::redirect('/categories/' . $id . '/edit');
        }

        $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true)
            ? $_POST['status'] : 'active';

        $parentId    = (int)($_POST['parent_id'] ?? 0) ?: null;
        $description = trim((string)($_POST['description'] ?? ''));
        Category::update((int)$id, $companyId, $name, $status, $parentId, $description);
        ActivityLogger::log('category_updated', $companyId, (int)$_SESSION['user_id'], 'category', (int)$id);
        $_SESSION['flash_success'] = 'Категория обновлена.';
        Response::redirect('/categories');
    }
}
