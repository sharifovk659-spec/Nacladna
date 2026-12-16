<?php

namespace App\Models;

use App\Core\Database;

class Warehouse
{
    public static function allForCompany(int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT w.*, COALESCE((SELECT SUM(ps.quantity) FROM product_stocks ps WHERE ps.warehouse_id = w.id), 0) AS total_quantity,
                    (SELECT COUNT(*) FROM product_stocks ps WHERE ps.warehouse_id = w.id AND ps.quantity > 0) AS stocked_products
             FROM warehouses w WHERE w.company_id = ? ORDER BY w.is_default DESC, w.name ASC"
        );
        $st->execute([$companyId]);
        return $st->fetchAll();
    }

    public static function findForCompany(int $id, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM warehouses WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$id, $companyId]);
        return $st->fetch() ?: null;
    }

    public static function defaultForCompany(int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM warehouses WHERE company_id = ? AND is_default = 1 LIMIT 1');
        $st->execute([$companyId]);
        return $st->fetch() ?: null;
    }

    public static function create(int $companyId, string $name, string $address = '', string $responsibleName = ''): int
    {
        $db = Database::getInstance();
        $db->prepare(
            "INSERT INTO warehouses (company_id, name, address, responsible_name, is_default, status) VALUES (?, ?, ?, ?, 0, 'active')"
        )->execute([$companyId, $name, $address !== '' ? $address : null, $responsibleName !== '' ? $responsibleName : null]);
        return (int)$db->lastInsertId();
    }

    public static function update(int $id, int $companyId, string $name, string $status, string $address = '', string $responsibleName = ''): bool
    {
        if (!self::findForCompany($id, $companyId)) {
            return false;
        }
        $status = in_array($status, ['active', 'inactive'], true) ? $status : 'active';
        $db = Database::getInstance();
        $db->prepare(
            'UPDATE warehouses SET name = ?, address = ?, responsible_name = ?, status = ?, updated_at = NOW() WHERE id = ? AND company_id = ?'
        )->execute([$name, $address !== '' ? $address : null, $responsibleName !== '' ? $responsibleName : null, $status, $id, $companyId]);
        return true;
    }

    public static function nameExists(int $companyId, string $name, ?int $excludeId = null): bool
    {
        $db  = Database::getInstance();
        $sql = 'SELECT COUNT(*) FROM warehouses WHERE company_id = ? AND name = ?';
        $params = [$companyId, $name];
        if ($excludeId !== null) {
            $sql     .= ' AND id != ?';
            $params[] = $excludeId;
        }
        $st = $db->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn() > 0;
    }

    /** Mirrors a product's stock_quantity into its company's default warehouse. */
    public static function syncProductStock(int $companyId, int $productId, string $quantity): void
    {
        $default = self::defaultForCompany($companyId);
        if (!$default) {
            return;
        }
        $db = Database::getInstance();
        $db->prepare(
            'INSERT INTO product_stocks (product_id, warehouse_id, quantity) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), updated_at = NOW()'
        )->execute([$productId, (int)$default['id'], $quantity]);
    }
}
