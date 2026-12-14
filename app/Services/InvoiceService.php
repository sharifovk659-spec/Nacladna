<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceQrCode;

/**
 * Invoice business operations shared by Web and API.
 *
 * `create`, `update`, `cancel`, `softDelete` are the single implementations
 * called from `InvoiceController` (store/apiStore, update/apiUpdate,
 * cancel/apiCancel, destroy/apiDelete). Web and API take the same path:
 *
 *   controller → InvoiceService → Invoice model (transaction, items, stock)
 *                                 → InvoiceQrCode (QR sync/revoke)
 *                                 → ActivityLogger (audit)
 *
 * The model keeps its own `beginTransaction` around header + items + initial
 * payment + stock adjustment, so creation is atomic. The service does NOT
 * wrap it in a second transaction (that would nest and on some paths split
 * the commit from the QR sync; we accept that QR sync is a post-commit
 * side-effect — a failure there is logged and retried out-of-band, never
 * leaves the invoice half-created).
 */
class InvoiceService
{
    /**
     * Create an invoice from a normalized payload (same shape Web and API
     * produce). Returns the model's `['id' => ..., 'number' => ..., 'duplicate' => bool]`.
     *
     * When `$data['idempotency_key']` matches a prior invoice for the same
     * company, the model returns `duplicate = true` with that invoice's id —
     * audit + QR sync are then skipped so the retry stays safe.
     */
    public static function create(int $companyId, int $userId, array $data, string $activityTag = 'invoice_created'): array
    {
        // Fail-closed in production if migration 027's UNIQUE invariants are missing.
        FinancialSchemaGuard::assertReady();

        $idemKey = isset($data['idempotency_key']) ? substr(trim((string)$data['idempotency_key']), 0, 64) : '';

        try {
            $result = Invoice::create($companyId, $userId, $data);
        } catch (\PDOException $e) {
            // Race: two concurrent creates with the same idempotency_key both passed
            // the pre-check SELECT and both tried to INSERT. The UNIQUE index catches
            // the loser. Treat it as an idempotent replay.
            if ($idemKey !== '' && $e->getCode() === '23000') {
                $existing = \App\Core\Database::getInstance()->prepare(
                    "SELECT id, invoice_number FROM invoices
                     WHERE company_id = ? AND idempotency_key = ? AND deleted_at IS NULL
                     LIMIT 1"
                );
                $existing->execute([$companyId, $idemKey]);
                $row = $existing->fetch();
                if ($row) {
                    return [
                        'id'        => (int)$row['id'],
                        'number'    => (string)$row['invoice_number'],
                        'duplicate' => true,
                    ];
                }
            }
            throw $e;
        }

        // Idempotent replay (fast path, hit by pre-check SELECT): don't double-log, don't re-sync QR.
        if (!empty($result['duplicate'])) {
            return $result;
        }

        ActivityLogger::log($activityTag, $companyId, $userId, 'invoice', (int)$result['id']);
        InvoiceQrCode::syncForInvoice((int)$result['id'], $companyId);
        return $result;
    }

    /** Update an existing invoice — same post-steps as create (minus idempotency replay). */
    public static function update(int $invoiceId, int $companyId, int $userId, array $data, string $activityTag = 'invoice_updated'): array
    {
        $result = Invoice::update($invoiceId, $companyId, $userId, $data);
        ActivityLogger::log($activityTag, $companyId, $userId, 'invoice', (int)$result['id']);
        InvoiceQrCode::syncForInvoice((int)$result['id'], $companyId);
        return $result;
    }

    /**
     * Cancel an invoice that belongs to `companyId`. Also revokes any public
     * QR code and writes an audit-log entry so Web and API paths behave
     * identically.
     *
     * @throws \Throwable propagated from the model layer (e.g. invoice not found).
     */
    public static function cancel(int $invoiceId, int $companyId, int $userId, string $activityTag = 'invoice_cancelled'): void
    {
        Invoice::cancel($invoiceId, $companyId, $userId);
        InvoiceQrCode::revokeForInvoice($invoiceId, $companyId);
        ActivityLogger::log($activityTag, $companyId, $userId, 'invoice', $invoiceId);
    }

    /** Duplicate an invoice; returns `['id' => ..., 'number' => ...]`. */
    public static function duplicate(int $invoiceId, int $companyId, int $userId, string $activityTag = 'invoice_duplicated'): array
    {
        $result = Invoice::duplicate($invoiceId, $companyId, $userId);
        ActivityLogger::log($activityTag, $companyId, $userId, 'invoice', (int)$result['id']);
        return $result;
    }

    /** Soft-delete an invoice; same cross-surface semantics. */
    public static function softDelete(int $invoiceId, int $companyId, int $userId, string $activityTag = 'invoice_deleted'): void
    {
        Invoice::softDelete($invoiceId, $companyId, $userId);
        InvoiceQrCode::revokeForInvoice($invoiceId, $companyId);
        ActivityLogger::log($activityTag, $companyId, $userId, 'invoice', $invoiceId);
    }
}
