<?php

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Response;
use App\Services\BackupService;
use App\Services\BillingService as Billing;
use App\Services\LeadService;
use App\Services\MfaService;
use App\Services\PlatformInviteService;
use App\Services\SupportService;

/** PHASE 13 — subscriptions, promo codes, support, site leads, company invites, backups and platform security. */
class PlatformOpsController extends PlatformController
{
    public function subscriptions(): void
    {
        AdminAuthController::requireAdmin();
        $all = Billing::companies();
        $counts = ['trial' => 0, 'active' => 0, 'expired' => 0];
        foreach ($all as $c) { $counts[$c['state']]++; }
        $state = isset($counts[$_GET['state'] ?? '']) ? (string)$_GET['state'] : 'active';
        $rows = array_values(array_filter($all, static fn($c) => $c['state'] === $state));
        $prices = [];
        foreach (Billing::plans(true) as $p) { $prices[(int)$p['months']] = $p; }
        $this->page('subscriptions', 'Подписки', 'subscriptions', compact('counts', 'state', 'rows', 'prices'));
    }

    public function promos(): void
    {
        AdminAuthController::requireAdmin('billing');
        $promos = Billing::promos();
        $this->page('promos', 'Промокоды', 'promos', compact('promos'));
    }

    public function savePromo(): void
    {
        $this->act('manage', '/admin/promos', 'Промокод создан.', function () {
            $code = Billing::createPromo($_POST, $_SESSION['admin_username']);
            self::audit('promo_create', null, ['code' => $code, 'percent' => $_POST['percent'] ?? '']);
        });
    }

    public function togglePromo(string $id): void
    {
        $this->act('manage', '/admin/promos', 'Состояние промокода изменено.', function () use ($id) {
            $st = Database::getInstance()->prepare('UPDATE platform_promo_codes SET is_active = 1 - is_active WHERE id = ?');
            $st->execute([(int)$id]);
            if ($st->rowCount() !== 1) { throw new \RuntimeException('Промокод не найден.'); }
            self::audit('promo_toggle', null, ['promo' => (int)$id]);
        });
    }

    public function leads(): void
    {
        AdminAuthController::requireAdmin('support');
        $status = (string)($_GET['status'] ?? '');
        $rows = LeadService::all($status);
        self::audit('view_leads');
        $this->page('leads', 'Заявки с сайта', 'leads', compact('rows', 'status'));
    }

    public function updateLead(string $id): void
    {
        $this->act('support', '/admin/leads', 'Заявка обновлена.', function () use ($id) {
            LeadService::update((int)$id, (string)($_POST['status'] ?? ''), (string)($_POST['note'] ?? ''));
            self::audit('lead_update', null, ['lead' => (int)$id, 'status' => $_POST['status'] ?? '']);
        });
    }

    public function deleteLead(string $id): void
    {
        $this->act('manage', '/admin/leads', 'Заявка удалена.', function () use ($id) {
            LeadService::delete((int)$id);
            self::audit('lead_delete', null, ['lead' => (int)$id]);
        });
    }

    public function registerForm(): void
    {
        AdminAuthController::requireAdmin('manage');
        $invites = PlatformInviteService::recent();
        $link = $_SESSION['admin_invite_link'] ?? null;
        unset($_SESSION['admin_invite_link']);
        $this->page('register', 'Регистрация компании', 'companies', compact('invites', 'link'));
    }

    public function createInvite(): void
    {
        $this->act('manage', '/admin/register', 'Приглашение создано. Ссылка показывается один раз.', function () {
            $token = PlatformInviteService::create((string)($_POST['company'] ?? ''), (string)($_POST['contact'] ?? ''), (string)$_SESSION['admin_username']);
            $_SESSION['admin_invite_link'] = rtrim((string)($_ENV['APP_URL'] ?? ''), '/') . '/welcome/' . $token;
            self::audit('company_invite', null, ['company' => $_POST['company'] ?? '']);
        });
    }

    public function backups(): void
    {
        AdminAuthController::requireAdmin('manage');
        $copies = BackupService::list();
        $drill = BackupService::lastDrill();
        $this->page('backups', 'Резервные копии', 'backups', compact('copies', 'drill'));
    }

    public function security(): void
    {
        AdminAuthController::requireAdmin('manage');
        $db = Database::getInstance();
        $openGrants = SupportService::openGrants();
        $requests = SupportService::accessRequests();
        $failed = (int)$db->query("SELECT COUNT(*) FROM activity_logs WHERE action='admin_login_failed' AND created_at > (NOW() - INTERVAL 1 DAY)")->fetchColumn();
        $mfaUsers = $db->query('SELECT username, enabled_at FROM platform_admin_mfa ORDER BY username')->fetchAll();
        $mfaRequired = MfaService::required();
        $this->page('security', 'Безопасность платформы', 'security', compact('openGrants', 'requests', 'failed', 'mfaUsers', 'mfaRequired'));
    }

    public function resetMfa(): void
    {
        $this->act('manage', '/admin/security', 'MFA сброшена: при следующем входе администратор настроит её заново.', function () {
            $u = (string)($_POST['username'] ?? '');
            if ($u === ($_SESSION['admin_username'] ?? '')) { throw new \RuntimeException('Свою MFA сбросить здесь нельзя.'); }
            if (!MfaService::reset($u)) { throw new \RuntimeException('MFA не настроена.'); }
            self::audit('mfa_reset', null, ['username' => $u]);
        });
    }

    public function maintenance(): void
    {
        $this->act('manage', '/admin/settings', 'Режим обслуживания переключён.', function () {
            $flag = ROOT_DIR . '/storage/maintenance.flag';
            if (($_POST['mode'] ?? '') === 'on') {
                if (file_put_contents($flag, date('c')) === false) { throw new \RuntimeException('Не удалось включить режим.'); }
            } elseif (is_file($flag)) {
                unlink($flag);
            }
            self::audit('maintenance_' . (($_POST['mode'] ?? '') === 'on' ? 'on' : 'off'));
        });
    }
}
