<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Services\BillingService;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\Subscription;
use App\Services\ActivityLogger;

class SubscriptionController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('subscription.view');
        $companyId = CompanyMiddleware::companyId();
        $subscription = Subscription::findForCompany($companyId);
        if ($subscription) {
            Subscription::expireIfNeeded($subscription);
            $subscription = Subscription::findForCompany($companyId);
        }

        $daysLeft = Subscription::daysRemaining($subscription);
        $history = Subscription::historyForCompany($companyId, 20);
        $periodOptions = Subscription::periodOptions();
        $tariffs = Subscription::tariffs();
        $payments = BillingService::payments(['company_id' => $companyId], 20);
        $paymentInstructions = BillingService::setting('payment_instructions');
        $defaultMonths = 12;
        $flashError = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_error']);
        $planLabel = Subscription::planLabel($subscription);
        $readOnly = !Subscription::isWritable($subscription);

        $pageTitle = 'Подписка';
        ob_start();
        require ROOT_DIR . '/views/subscriptions/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function expired(): void
    {
        \App\Middleware\AuthMiddleware::check();
        $pageTitle    = 'Подписка истекла';
        $hideNav      = true;
        $hideBottomNav = true;
        $flashError = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_error']);
        ob_start();
        require ROOT_DIR . '/views/subscriptions/expired.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    /** Asking to pay must work for an EXPIRED company too — that is exactly when it is needed. */
    public function request(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('subscription.view');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        $months = (int)($_POST['period_months'] ?? 0);
        $key = (string)($_POST['idempotency_key'] ?? '');
        if (!preg_match('/^[A-Za-z0-9-]{16,80}$/', $key)) { $key = bin2hex(random_bytes(16)); }
        try {
            $p = BillingService::requestPayment($companyId, $months, $userId, $key, null, mb_substr((string)($_POST['promo_code'] ?? ''), 0, 40));
            if (!$p['duplicate']) {
                $sub = Subscription::findForCompany($companyId);
                Subscription::logHistory($companyId, $sub ? (int)$sub['id'] : null, 'renewal_requested',
                    (string)($sub['plan'] ?? Subscription::PLAN_BUSINESS), $months, (float)$p['amount'],
                    $sub['starts_at'] ?? null, $sub['ends_at'] ?? $sub['trial_end'] ?? null,
                    (string)($sub['status'] ?? 'expired'), 'user', $userId, 'Заявка на оплату №' . $p['id']);
                ActivityLogger::log('subscription_request', $companyId, $userId, 'subscription_payment', (int)$p['id'], ['period_months' => $months]);
            }
            $_SESSION['flash_success'] = ($p['duplicate'] ? 'Заявка уже отправлена: ' : 'Заявка отправлена: ')
                . $p['plan_name'] . ' · ' . Subscription::formatPriceSom((float)$p['amount']) . '. Подписка активируется после подтверждения оплаты.';
        } catch (\RuntimeException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }
        Response::redirect('/subscription');
    }

    /** BL15 — Enterprise terms are agreed by contract: the request becomes a lead in the platform console. */
    public function enterprise(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('subscription.view');
        Csrf::verifyRequest();
        try {
            (new \App\Services\RateLimiter())->enforce('enterprise:' . CompanyMiddleware::companyId(), 3, 3600);
            \App\Services\LeadService::create('enterprise', [
                'name' => trim(($_SESSION['user']['first_name'] ?? '') . ' ' . ($_SESSION['user']['last_name'] ?? '')) ?: 'Владелец',
                'company' => (string)($_SESSION['company_name'] ?? ''),
                'contact' => $_POST['contact'] ?? '',
                'message' => 'Сотрудников: ' . (int)($_POST['staff'] ?? 0) . ', складов: ' . (int)($_POST['warehouses'] ?? 0),
                'consent' => '1',
            ]);
            $_SESSION['flash_success'] = 'Заявка Enterprise отправлена. Мы свяжемся с вами.';
        } catch (\RuntimeException $e) {
            $_SESSION['flash_error'] = 'Укажите телефон, e-mail или @username для связи.';
        }
        Response::redirect('/subscription');
    }

    public function suspended(): void
    {
        \App\Middleware\AuthMiddleware::check();
        $pageTitle = 'Доступ приостановлен';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/subscriptions/suspended.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }
}
