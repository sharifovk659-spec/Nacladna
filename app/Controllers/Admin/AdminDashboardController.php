<?php

namespace App\Controllers\Admin;

use App\Core\Database;

class AdminDashboardController
{
    public function index(): void
    {
        AdminAuthController::requireAdmin();
        $db = Database::getInstance();

        // Invoices are considered "live" when not soft-deleted and not cancelled.
        // ENUM invoices.status has no 'active' value — previous query always returned 0.
        $stats = $db->query(
            "SELECT
               (SELECT COUNT(*) FROM companies) AS total_companies,
               (SELECT COUNT(*) FROM users)     AS total_users,
               (SELECT COUNT(*) FROM invoices
                  WHERE deleted_at IS NULL AND status <> 'cancelled') AS total_invoices,
               (SELECT COALESCE(SUM(total),0) FROM invoices
                  WHERE deleted_at IS NULL AND status <> 'cancelled') AS total_revenue,
               (SELECT COUNT(*) FROM subscriptions
                  WHERE status='trial'
                    AND (COALESCE(ends_at, trial_end) IS NULL
                         OR COALESCE(ends_at, trial_end) >= NOW())) AS active_trials,
               (SELECT COUNT(*) FROM subscriptions
                  WHERE status='active'
                    AND (ends_at IS NULL OR ends_at >= NOW())) AS active_subs,
               (SELECT COUNT(*) FROM subscriptions
                  WHERE status='expired'
                     OR COALESCE(ends_at, trial_end) < NOW()) AS expired_subs"
        )->fetch();

        $recentCompanies = $db->query(
            "SELECT c.*, u.first_name, u.last_name,
               (SELECT COUNT(*) FROM invoices i
                  WHERE i.company_id=c.id
                    AND i.deleted_at IS NULL
                    AND i.status <> 'cancelled') AS invoice_count,
               -- Compute effective subscription status so expired rows don't display as trial/active.
               CASE
                 WHEN s.id IS NULL THEN NULL
                 WHEN COALESCE(s.ends_at, s.trial_end) IS NOT NULL
                      AND COALESCE(s.ends_at, s.trial_end) < NOW() THEN 'expired'
                 ELSE s.status
               END AS sub_status,
               s.ends_at AS sub_ends
             FROM companies c
             LEFT JOIN company_users cu ON cu.company_id=c.id AND cu.role='owner'
             LEFT JOIN users u ON u.id=cu.user_id
             LEFT JOIN subscriptions s ON s.company_id=c.id
             ORDER BY c.id DESC LIMIT 10"
        )->fetchAll();

        $recentLogs = $db->query(
            "SELECT al.*, u.first_name, u.telegram_username
             FROM activity_logs al
             LEFT JOIN users u ON u.id=al.user_id
             ORDER BY al.id DESC LIMIT 20"
        )->fetchAll();

        require ROOT_DIR . '/views/admin/dashboard.php';
    }
}
