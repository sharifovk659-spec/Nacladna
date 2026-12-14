<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use PDO;

/**
 * Fail-closed check that the DB carries the permanent idempotency invariants
 * required for safe financial operations:
 *   - payments.idempotency_key column exists.
 *   - uq_payments_company_idem UNIQUE INDEX exists on (company_id, idempotency_key).
 *   - uq_invoices_company_idem UNIQUE INDEX exists on (company_id, idempotency_key).
 *
 * Behaviour:
 *   - APP_ENV === 'production' AND any check fails → throw \RuntimeException.
 *     (Callers are PaymentService::recordPayment / InvoiceService::create, so
 *     the write never happens and the request returns 500 upstream.)
 *   - Other envs → log a warning and return false, so local/scratch dev
 *     before migration 027 still boots.
 *
 * Result is cached per PHP process after the first probe.
 */
class FinancialSchemaGuard
{
    private static ?bool $ok = null;
    private static ?string $reason = null;

    /** Returns true if invariants hold. Throws in production when they don't. */
    public static function assertReady(): bool
    {
        if (self::$ok !== null) {
            if (self::$ok === false && self::isProduction()) {
                throw new \RuntimeException('Financial schema not ready: ' . self::$reason);
            }
            return self::$ok;
        }

        $db = Database::getInstance();
        $missing = [];

        if (!self::columnExists($db, 'payments', 'idempotency_key'))     $missing[] = 'payments.idempotency_key column';
        if (!self::uniqueIndexExists($db, 'payments', 'uq_payments_company_idem')) $missing[] = 'payments.uq_payments_company_idem';
        if (!self::uniqueIndexExists($db, 'invoices', 'uq_invoices_company_idem')) $missing[] = 'invoices.uq_invoices_company_idem';

        self::$ok     = empty($missing);
        self::$reason = implode(', ', $missing);

        if (!self::$ok) {
            Logger::warn('FinancialSchemaGuard: missing invariants', ['missing' => $missing, 'env' => $_ENV['APP_ENV'] ?? '?']);
            if (self::isProduction()) {
                throw new \RuntimeException('Financial schema not ready: ' . self::$reason);
            }
        }
        return self::$ok;
    }

    /** TEST-ONLY: reset the cached decision so a schema change is re-detected. */
    public static function reset(): void
    {
        self::$ok = null;
        self::$reason = null;
    }

    /**
     * "Commercial" = production OR staging. Both run real customer money
     * (staging may front-run a real checkout flow for ops rehearsals), so
     * neither is allowed to boot without the idempotency invariants.
     */
    private static function isProduction(): bool
    {
        $env = (string)($_ENV['APP_ENV'] ?? 'production');
        return in_array($env, ['production', 'staging', 'prod'], true);
    }

    private static function columnExists(PDO $db, string $table, string $column): bool
    {
        $st = $db->prepare(
            "SELECT 1 FROM information_schema.columns
              WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?
              LIMIT 1"
        );
        $st->execute([$table, $column]);
        return (bool)$st->fetchColumn();
    }

    private static function uniqueIndexExists(PDO $db, string $table, string $indexName): bool
    {
        $st = $db->prepare(
            "SELECT 1 FROM information_schema.statistics
              WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? AND non_unique = 0
              LIMIT 1"
        );
        $st->execute([$table, $indexName]);
        return (bool)$st->fetchColumn();
    }
}
