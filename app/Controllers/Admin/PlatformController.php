<?php

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Models\Subscription;
use App\Services\BillingService as Billing;

/** PHASE 13 — Super Admin & Billing console. Every mutation is CSRF-checked, role-checked and audited. */
class PlatformController
{
    protected function page(string $view, string $title, string $nav, array $data = []): void
    {
        $flash = $_SESSION['admin_msg'] ?? null;
        $flashError = $_SESSION['admin_err'] ?? null;
        unset($_SESSION['admin_msg'], $_SESSION['admin_err']);
        extract($data);
        ob_start();
        require ROOT_DIR . "/views/admin/{$view}.php";
        $content = ob_get_clean();
        require ROOT_DIR . '/views/admin/layout.php';
    }

    protected static function audit(string $action, ?int $companyId = null, array $details = []): void
    {
        Database::getInstance()->prepare('INSERT INTO admin_audit_log (admin_username, admin_role, action, company_id, details, ip) VALUES (?,?,?,?,?,?)')
            ->execute([$_SESSION['admin_username'] ?? '?', $_SESSION['admin_role'] ?? '?', $action, $companyId,
                $details ? mb_substr(json_encode($details, JSON_UNESCAPED_UNICODE), 0, 1000) : null, $_SERVER['REMOTE_ADDR'] ?? null]);
    }

    /** Role + CSRF gate, run the change, audit on success, redirect back. */
    protected function act(string $ability, string $back, string $ok, callable $fn): void
    {
        AdminAuthController::requireAdmin($ability);
        Csrf::verifyRequest();
        try {
            $fn();
            $_SESSION['admin_msg'] = $ok;
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            $_SESSION['admin_err'] = $e->getMessage();
        }
        Response::redirect($back);
    }

    private function company(int $id): array
    {
        foreach (Billing::companies() as $c) { if ((int)$c['id'] === $id) { return $c; } }
        http_response_code(404);
        echo 'Company not found';
        exit;
    }

    public function dashboard(): void
    {
        AdminAuthController::requireAdmin();
        $all = Billing::companies();
        $count = ['all' => count($all), 'trial' => 0, 'active' => 0, 'expired' => 0, 'suspended' => 0];
        foreach ($all as $c) { $count[$c['state']]++; if ($c['company_status'] === 'suspended') { $count['suspended']++; } }
        $db = Database::getInstance();
        $users = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $pending = Billing::payments(['status' => 'pending'], 8);
        $revenue = Billing::revenue();
        $expiring = array_slice(Billing::expiring(), 0, 8);
        $reg = [];
        $first = new \DateTimeImmutable('first day of this month');
        for ($i = 5; $i >= 0; $i--) { $reg[$first->modify("-{$i} months")->format('Y-m')] = 0; }
        foreach ($all as $c) { $m = substr((string)$c['created_at'], 0, 7); if (isset($reg[$m])) { $reg[$m]++; } }
        $this->page('dashboard', 'Обзор платформы', 'dashboard', compact('count', 'users', 'pending', 'revenue', 'expiring', 'reg'));
    }

    public function companies(): void
    {
        AdminAuthController::requireAdmin();
        $f = ['q' => trim((string)($_GET['q'] ?? '')), 'state' => (string)($_GET['state'] ?? '')];
        $rows = Billing::companies($f);
        $this->page('companies', 'Компании', 'companies', compact('rows', 'f'));
    }

    public function companyShow(string $id): void
    {
        AdminAuthController::requireAdmin();
        $cid = (int)$id;
        $c = $this->company($cid);
        $db = Database::getInstance();
        $st = $db->prepare('SELECT cu.id, cu.role, cu.status, u.first_name, u.last_name, u.telegram_username, u.telegram_id FROM company_users cu JOIN users u ON u.id = cu.user_id WHERE cu.company_id = ? ORDER BY cu.id');
        $st->execute([$cid]);
        $members = $st->fetchAll();
        $plan = $c['period_months'] ? Billing::planForMonths((int)$c['period_months']) : null;
        $st = $db->prepare("SELECT (SELECT COUNT(*) FROM products WHERE company_id = ? AND status='active') p, (SELECT COUNT(*) FROM warehouses WHERE company_id = ? AND status='active') w");
        $st->execute([$cid, $cid]);
        $usage = $st->fetch();
        $payments = Billing::payments(['company_id' => $cid], 50);
        $history = Subscription::historyForCompany($cid, 30);
        $plans = Billing::plans(true);
        self::audit('view_company', $cid);
        $this->page('company', $c['name'], 'companies', compact('c', 'members', 'plan', 'usage', 'payments', 'history', 'plans'));
    }

    public function activate(string $id): void { $this->subChange($id, 'activate'); }
    public function extend(string $id): void { $this->subChange($id, 'extend'); }

    /** Free activation / extension (goodwill, migration). Paid ones go through a payment record. */
    private function subChange(string $id, string $kind): void
    {
        $cid = (int)$id;
        $this->act('billing', "/admin/companies/{$cid}", $kind === 'extend' ? 'Подписка продлена.' : 'Подписка активирована.', function () use ($cid, $kind) {
            $months = Subscription::assertPeriodMonths((int)($_POST['period_months'] ?? 0));
            $note = trim((string)($_POST['note'] ?? ''));
            if (mb_strlen($note) < 3) { throw new \RuntimeException('Укажите основание (без оплаты).'); }
            $kind === 'extend'
                ? Subscription::adminExtend($cid, $months, null, 'Без оплаты: ' . $note, 0.0)
                : Subscription::adminActivate($cid, $months, null, 'Без оплаты: ' . $note);
            self::audit("subscription_{$kind}", $cid, ['months' => $months, 'note' => $note]);
        });
    }

    public function suspend(string $id): void
    {
        $cid = (int)$id;
        $this->act('manage', "/admin/companies/{$cid}", 'Компания приостановлена. Данные сохранены.', function () use ($cid) {
            $reason = trim((string)($_POST['reason'] ?? ''));
            if (mb_strlen($reason) < 3) { throw new \RuntimeException('Укажите причину приостановки.'); }
            $st = Database::getInstance()->prepare("UPDATE companies SET status='suspended' WHERE id=? AND status='active'");
            $st->execute([$cid]);
            if ($st->rowCount() !== 1) { throw new \RuntimeException('Компания уже приостановлена или не найдена.'); }
            self::audit('company_suspend', $cid, ['reason' => $reason]);
        });
    }

    public function restore(string $id): void
    {
        $cid = (int)$id;
        $this->act('manage', "/admin/companies/{$cid}", 'Доступ восстановлен.', function () use ($cid) {
            $st = Database::getInstance()->prepare("UPDATE companies SET status='active' WHERE id=? AND status='suspended'");
            $st->execute([$cid]);
            if ($st->rowCount() !== 1) { throw new \RuntimeException('Компания не приостановлена.'); }
            self::audit('company_restore', $cid);
        });
    }

    /** Record money received outside the system and apply it (same idempotent path as a tenant request). */
    public function addPayment(string $id): void
    {
        $cid = (int)$id;
        $this->act('billing', "/admin/companies/{$cid}", 'Оплата записана, подписка продлена.', function () use ($cid) {
            $this->company($cid);
            $key = (string)($_POST['idempotency_key'] ?? '');
            if (!preg_match('/^[A-Za-z0-9-]{16,80}$/', $key)) { throw new \RuntimeException('Обновите страницу и повторите.'); }
            $p = Billing::requestPayment($cid, (int)($_POST['period_months'] ?? 0), null, $key, 'Записано администратором');
            $r = Billing::confirmPayment((int)$p['id'], $_SESSION['admin_username'], (string)($_POST['method'] ?? 'other'), trim((string)($_POST['reference'] ?? '')) ?: null);
            if (!$r['duplicate']) { self::audit('payment_record', $cid, ['payment' => (int)$p['id'], 'amount' => $p['amount']]); }
        });
    }

    public function memberStatus(string $id, string $memberId): void
    {
        $cid = (int)$id;
        $this->act('manage', "/admin/companies/{$cid}", 'Доступ пользователя изменён.', function () use ($cid, $memberId) {
            $to = ($_POST['status'] ?? '') === 'active' ? 'active' : 'inactive';
            $st = Database::getInstance()->prepare("UPDATE company_users SET status=? WHERE id=? AND company_id=? AND role <> 'owner'");
            $st->execute([$to, (int)$memberId, $cid]);
            if ($st->rowCount() !== 1) { throw new \RuntimeException('Владельца нельзя отключить; либо статус уже такой.'); }
            self::audit('member_' . $to, $cid, ['member' => (int)$memberId]);
        });
    }

    public function users(): void
    {
        AdminAuthController::requireAdmin();
        $q = trim((string)($_GET['q'] ?? ''));
        $sql = "SELECT u.id, u.first_name, u.last_name, u.telegram_username, u.telegram_id, u.created_at, u.status,
                       GROUP_CONCAT(CONCAT(c.name, ' · ', cu.role, IF(cu.status='active','',' (отключён)')) SEPARATOR '; ') AS memberships, MIN(c.id) AS company_id
                FROM users u LEFT JOIN company_users cu ON cu.user_id = u.id LEFT JOIN companies c ON c.id = cu.company_id";
        $p = [];
        if ($q !== '') { $sql .= ' WHERE u.first_name LIKE ? OR u.last_name LIKE ? OR u.telegram_username LIKE ? OR c.name LIKE ?'; $p = array_fill(0, 4, "%{$q}%"); }
        $st = Database::getInstance()->prepare($sql . ' GROUP BY u.id ORDER BY u.id DESC LIMIT 200');
        $st->execute($p);
        $rows = $st->fetchAll();
        $this->page('users', 'Пользователи', 'users', compact('rows', 'q'));
    }

    public function plans(): void
    {
        AdminAuthController::requireAdmin();
        $plans = Billing::plans(false);
        $edit = isset($_GET['edit']) ? Billing::plan((int)$_GET['edit']) : null;
        $this->page('plans', 'Тарифы платформы', 'plans', compact('plans', 'edit'));
    }

    public function savePlan(): void
    {
        $this->act('manage', '/admin/plans', 'Тариф сохранён.', function () {
            $id = (int)($_POST['id'] ?? 0) ?: null;
            $saved = Billing::savePlan($id, $_POST);
            self::audit($id ? 'plan_update' : 'plan_create', null, ['plan' => $saved, 'price' => $_POST['price_som'] ?? null, 'active' => !empty($_POST['is_active'])]);
        });
    }

    public function payments(): void
    {
        AdminAuthController::requireAdmin();
        $f = ['status' => (string)($_GET['status'] ?? ''), 'q' => trim((string)($_GET['q'] ?? ''))];
        $rows = Billing::payments($f);
        $this->page('payments', 'Оплаты подписок', 'payments', compact('rows', 'f'));
    }

    public function confirmPayment(string $id): void
    {
        $this->act('billing', '/admin/payments', 'Оплата подтверждена, подписка продлена.', function () use ($id) {
            $r = Billing::confirmPayment((int)$id, $_SESSION['admin_username'], (string)($_POST['method'] ?? 'other'), trim((string)($_POST['reference'] ?? '')) ?: null);
            if ($r['duplicate']) { $_SESSION['admin_msg'] = 'Уже подтверждена ранее.'; return; }
            self::audit('payment_confirm', (int)$r['company_id'], ['payment' => (int)$id, 'amount' => $r['amount']]);
        });
    }

    public function rejectPayment(string $id): void
    {
        $this->act('billing', '/admin/payments', 'Заявка отклонена.', function () use ($id) {
            Billing::rejectPayment((int)$id, $_SESSION['admin_username'], (string)($_POST['reason'] ?? ''));
            self::audit('payment_reject', null, ['payment' => (int)$id, 'reason' => $_POST['reason'] ?? '']);
        });
    }

    public function revenue(): void
    {
        AdminAuthController::requireAdmin('billing');
        $revenue = Billing::revenue();
        $companies = Billing::companies();
        $turnover = '0.00';
        foreach ($companies as $c) { $turnover = bcadd($turnover, (string)$c['turnover'], 2); }
        usort($companies, static fn($a, $b) => (float)$b['turnover'] <=> (float)$a['turnover']);
        $recent = Billing::payments(['status' => 'confirmed'], 10);
        $this->page('revenue', 'Доход платформы', 'revenue', compact('revenue', 'turnover', 'companies', 'recent'));
    }

    public function notifications(): void
    {
        AdminAuthController::requireAdmin();
        $expiring = Billing::expiring();
        $pending = Billing::payments(['status' => 'pending']);
        $days = Billing::intSetting('notify_days', 3);
        $this->page('notifications', 'Уведомления', 'notifications', compact('expiring', 'pending', 'days'));
    }

    public function logs(): void
    {
        AdminAuthController::requireAdmin();
        $q = trim((string)($_GET['q'] ?? ''));
        $db = Database::getInstance();
        $w = ''; $p = [];
        if ($q !== '') { $w = 'WHERE l.action LIKE ? OR l.admin_username LIKE ? OR c.name LIKE ?'; $p = array_fill(0, 3, "%{$q}%"); }
        $st = $db->prepare("SELECT l.*, c.name AS company_name FROM admin_audit_log l LEFT JOIN companies c ON c.id = l.company_id {$w} ORDER BY l.id DESC LIMIT 200");
        $st->execute($p);
        $audit = $st->fetchAll();
        $activity = $db->query('SELECT al.action, al.created_at, al.ip_address, c.name AS company_name, u.first_name FROM activity_logs al LEFT JOIN companies c ON c.id = al.company_id LEFT JOIN users u ON u.id = al.user_id ORDER BY al.id DESC LIMIT 50')->fetchAll();
        $errors = \App\Services\LogReader::recent($q);
        $this->page('logs', 'Логи и ошибки', 'logs', compact('audit', 'activity', 'errors', 'q'));
    }

    public function settings(): void
    {
        AdminAuthController::requireAdmin();
        $s = ['trial_days' => Billing::setting('trial_days', '3'), 'grace_days' => Billing::setting('grace_days', '0'),
              'notify_days' => Billing::setting('notify_days', '3'), 'payment_instructions' => Billing::setting('payment_instructions'), 'support_contact' => Billing::setting('support_contact')];
        $maintenance = is_file(ROOT_DIR . '/storage/maintenance.flag');
        $admins = Database::getInstance()->query('SELECT id, username, role, is_active, last_login_at FROM platform_admins ORDER BY id')->fetchAll();
        $widgetVariant = \App\Services\SupportWidget::variant();
        $this->page('settings', 'Настройки платформы', 'settings', compact('s', 'admins', 'maintenance', 'widgetVariant'));
    }

    public function saveWidget(): void
    {
        $this->act('manage', '/admin/settings', 'Виджет поддержки сохранён.', function () {
            $raw = $_POST['widget_variant'] ?? '';
            $variant = \App\Services\SupportWidget::save(is_string($raw) ? $raw : '');
            self::audit('support_widget_update', null, ['variant' => $variant]);
        });
    }

    /** One live widget per iframe: the widget itself allows a single active instance per page. */
    public function widgetPreview(): void
    {
        AdminAuthController::requireAdmin();
        $v = (string)($_GET['v'] ?? '');
        $mobile = ($_GET['mode'] ?? '') === 'mobile';
        $config = ['variant' => isset(\App\Services\SupportWidget::VARIANTS[$v]) ? (int)$v : 11, 'container' => '#savfin-support',
            'items' => \App\Services\SupportWidget::items('ru', 'https://t.me/preview', [], ''), 'mobile' => $mobile,
            'offset' => ['right' => 16, 'bottom' => 20], 'preview' => true];
        require ROOT_DIR . '/views/admin/widget_preview.php';
    }

    public function saveSettings(): void
    {
        $this->act('manage', '/admin/settings', 'Настройки сохранены.', function () {
            $vals = [];
            foreach (['trial_days' => [1, 90], 'grace_days' => [0, 30], 'notify_days' => [1, 60]] as $k => [$min, $max]) {
                $v = trim((string)($_POST[$k] ?? ''));
                if (!ctype_digit($v) || (int)$v < $min || (int)$v > $max) { throw new \RuntimeException("Значение «{$k}» должно быть от {$min} до {$max}."); }
                $vals[$k] = $v;
            }
            $vals['payment_instructions'] = mb_substr(trim(str_replace("\r", '', (string)($_POST['payment_instructions'] ?? ''))), 0, 1000);
            $vals['support_contact'] = mb_substr(trim((string)($_POST['support_contact'] ?? '')), 0, 100);
            foreach ($vals as $k => $v) { Billing::saveSetting($k, $v); }
            self::audit('settings_update', null, ['trial_days' => $vals['trial_days'], 'grace_days' => $vals['grace_days'], 'notify_days' => $vals['notify_days']]);
        });
    }

    public function saveAdmin(): void
    {
        $this->act('manage', '/admin/settings', 'Администратор сохранён.', function () {
            $db = Database::getInstance();
            $role = (string)($_POST['role'] ?? '');
            if (!in_array($role, ['superadmin', 'billing', 'support'], true)) { throw new \RuntimeException('Неизвестная роль.'); }
            $id = (int)($_POST['id'] ?? 0);
            $pass = (string)($_POST['password'] ?? '');
            if ($pass !== '' && mb_strlen($pass) < 10) { throw new \RuntimeException('Пароль — не менее 10 символов.'); }
            if ($id) {
                $active = !empty($_POST['is_active']) ? 1 : 0;
                $db->prepare('UPDATE platform_admins SET role=?, is_active=? WHERE id=?')->execute([$role, $active, $id]);
                if ($pass !== '') { $db->prepare('UPDATE platform_admins SET password_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]); }
                self::audit('admin_update', null, ['admin' => $id, 'role' => $role, 'active' => $active]);
                return;
            }
            $name = trim((string)($_POST['username'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $name) || $name === ($_ENV['ADMIN_USERNAME'] ?? 'admin')) { throw new \RuntimeException('Логин: 3–60 латинских букв/цифр и не совпадает с главным.'); }
            if ($pass === '') { throw new \RuntimeException('Задайте пароль.'); }
            try { $db->prepare('INSERT INTO platform_admins (username, password_hash, role) VALUES (?,?,?)')->execute([$name, password_hash($pass, PASSWORD_DEFAULT), $role]); }
            catch (\PDOException $e) { if ($e->getCode() === '23000') { throw new \RuntimeException('Такой логин уже есть.'); } throw $e; }
            self::audit('admin_create', null, ['username' => $name, 'role' => $role]);
        });
    }
}
