<?php

namespace App\Models;

use App\Core\Database;

class Supplier
{
    public static function allForCompany(int $companyId, string $search = ''): array
    {
        $db     = Database::getInstance();
        $where  = 's.company_id = ?';
        $params = [$companyId];
        if ($search !== '') {
            $where   .= ' AND s.name LIKE ?';
            $params[] = '%' . $search . '%';
        }
        $st = $db->prepare(
            "SELECT s.*,
                    GREATEST(0,
                      COALESCE((SELECT SUM(p.total_amount) FROM purchases p
                                WHERE p.supplier_id = s.id AND p.status = 'confirmed' AND p.payment_terms = 'credit'), 0)
                      - COALESCE((SELECT SUM(CASE WHEN sp.adjustment_of IS NULL THEN sp.amount ELSE -sp.amount END)
                                  FROM supplier_payments sp WHERE sp.company_id = s.company_id AND sp.supplier_id = s.id), 0)
                    ) AS payable
             FROM suppliers s WHERE {$where} ORDER BY s.name ASC"
        );
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function findForCompany(int $id, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM suppliers WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$id, $companyId]);
        return $st->fetch() ?: null;
    }

    public static function search(int $companyId, string $q, int $limit = 10): array
    {
        $db   = Database::getInstance();
        $like = '%' . $q . '%';
        $st   = $db->prepare(
            "SELECT id, name, phone FROM suppliers WHERE company_id = ? AND status = 'active' AND name LIKE ? ORDER BY name ASC LIMIT ?"
        );
        $st->execute([$companyId, $like, $limit]);
        return $st->fetchAll();
    }

    public static function create(int $companyId, array $data): int
    {
        $db = Database::getInstance();
        $db->prepare(
            "INSERT INTO suppliers (company_id, name, phone, address, tax_id, status) VALUES (?, ?, ?, ?, ?, 'active')"
        )->execute([
            $companyId,
            $data['name'],
            $data['phone'] !== '' ? $data['phone'] : null,
            $data['address'] !== '' ? $data['address'] : null,
            $data['tax_id'] !== '' ? $data['tax_id'] : null,
        ]);
        return (int)$db->lastInsertId();
    }

    public static function update(int $id, int $companyId, array $data): bool
    {
        if (!self::findForCompany($id, $companyId)) {
            return false;
        }
        $status = in_array($data['status'] ?? 'active', ['active', 'inactive'], true) ? $data['status'] : 'active';
        $db = Database::getInstance();
        $db->prepare(
            'UPDATE suppliers SET name = ?, phone = ?, address = ?, tax_id = ?, status = ?, updated_at = NOW() WHERE id = ? AND company_id = ?'
        )->execute([
            $data['name'],
            $data['phone'] !== '' ? $data['phone'] : null,
            $data['address'] !== '' ? $data['address'] : null,
            $data['tax_id'] !== '' ? $data['tax_id'] : null,
            $status,
            $id,
            $companyId,
        ]);
        return true;
    }

    public static function taxIdExists(int $companyId, string $taxId, ?int $excludeId = null): bool
    {
        if ($taxId === '') {
            return false;
        }
        $db  = Database::getInstance();
        $sql = 'SELECT COUNT(*) FROM suppliers WHERE company_id = ? AND tax_id = ?';
        $params = [$companyId, $taxId];
        if ($excludeId !== null) {
            $sql     .= ' AND id != ?';
            $params[] = $excludeId;
        }
        $st = $db->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn() > 0;
    }

    /** Payable = sum of confirmed credit-terms purchases. No supplier-payments ledger yet (out of 08.2 scope). */
    /** Net amount still owed: confirmed credit purchases minus real supplier payments (PHASE 10.2). */
    public static function payable(int $supplierId, int $companyId): string
    {
        $net = bcsub(self::grossPayable($supplierId, $companyId), \App\Services\FinanceService::supplierPaid($companyId, $supplierId), 2);
        return bccomp($net, '0', 2) < 0 ? '0.00' : $net;
    }

    /** Σ confirmed credit-terms purchases, before any payment is deducted. */
    public static function grossPayable(int $supplierId, int $companyId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT COALESCE(SUM(total_amount), 0) FROM purchases
             WHERE supplier_id = ? AND company_id = ? AND status = 'confirmed' AND payment_terms = 'credit'"
        );
        $st->execute([$supplierId, $companyId]);
        return number_format((float)$st->fetchColumn(), 2, '.', '');
    }
}
