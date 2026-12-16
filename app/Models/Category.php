<?php

namespace App\Models;

use App\Core\Database;

class Category
{
    public static function allForCompany(int $companyId, string $status = ''): array
    {
        $db     = Database::getInstance();
        $where  = 'c.company_id = ?';
        $params = [$companyId];
        if (in_array($status, ['active', 'inactive'], true)) {
            $where   .= ' AND c.status = ?';
            $params[] = $status;
        }
        $st = $db->prepare(
            "SELECT c.*, parent.name AS parent_name,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
             FROM categories c
             LEFT JOIN categories parent ON parent.id = c.parent_id
             WHERE {$where} ORDER BY c.name ASC"
        );
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function findForCompany(int $id, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM categories WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$id, $companyId]);
        return $st->fetch() ?: null;
    }

    public static function create(int $companyId, string $name, ?int $parentId = null, string $description = ''): int
    {
        $db = Database::getInstance();
        $db->prepare(
            "INSERT INTO categories (company_id, parent_id, name, description, status) VALUES (?, ?, ?, ?, 'active')"
        )->execute([$companyId, $parentId, $name, $description !== '' ? $description : null]);
        return (int)$db->lastInsertId();
    }

    public static function update(int $id, int $companyId, string $name, string $status, ?int $parentId = null, string $description = ''): bool
    {
        if (!self::findForCompany($id, $companyId)) {
            return false;
        }
        $status = in_array($status, ['active', 'inactive'], true) ? $status : 'active';
        // Forbid self-parenting and parenting under one's own descendant (cycle guard).
        if ($parentId !== null) {
            if ($parentId === $id) {
                $parentId = null;
            } elseif (self::isDescendant($companyId, $parentId, $id)) {
                $parentId = null;
            }
        }
        $db = Database::getInstance();
        $db->prepare(
            'UPDATE categories SET name = ?, description = ?, status = ?, parent_id = ?, updated_at = NOW() WHERE id = ? AND company_id = ?'
        )->execute([$name, $description !== '' ? $description : null, $status, $parentId, $id, $companyId]);
        return true;
    }

    /** True if $candidateId is $ancestorId or a descendant of $ancestorId (cycle prevention). */
    public static function isDescendant(int $companyId, int $candidateId, int $ancestorId): bool
    {
        $db  = Database::getInstance();
        $seen = [];
        $cur  = $candidateId;
        for ($i = 0; $i < 20; $i++) {
            if ($cur === $ancestorId) {
                return true;
            }
            if (isset($seen[$cur])) {
                return false;
            }
            $seen[$cur] = true;
            $st = $db->prepare('SELECT parent_id FROM categories WHERE id = ? AND company_id = ?');
            $st->execute([$cur, $companyId]);
            $row = $st->fetch();
            if (!$row || $row['parent_id'] === null) {
                return false;
            }
            $cur = (int)$row['parent_id'];
        }
        return false;
    }

    public static function nameExists(int $companyId, string $name, ?int $excludeId = null): bool
    {
        $db  = Database::getInstance();
        $sql = 'SELECT COUNT(*) FROM categories WHERE company_id = ? AND name = ?';
        $params = [$companyId, $name];
        if ($excludeId !== null) {
            $sql     .= ' AND id != ?';
            $params[] = $excludeId;
        }
        $st = $db->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn() > 0;
    }
}
