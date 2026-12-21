<?php

namespace App\Models;

use App\Core\Database;

class Invoice
{
    public const PAYMENT_METHODS = ['cash', 'card', 'bank', 'transfer'];
    public const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid'];
    public const STATUSES = ['draft', 'unpaid', 'partial', 'paid', 'cancelled'];
    /** 'returned' is set by ReturnService only: filterable, never submitted by a form. */
    public const FILTER_STATUSES = ['draft', 'unpaid', 'partial', 'paid', 'returned', 'cancelled'];
    public const HAS_RETURNS_ERROR = 'По накладной оформлен возврат: изменить, отменить или удалить её нельзя (товар уже вернулся на склад).';

    public static function all(
        int $companyId,
        string $search = '',
        string $status = '',
        int $clientId = 0,
        int $page = 1,
        int $perPage = 20,
        string $dateFrom = '',
        string $dateTo = ''
    ): array {
        $db = Database::getInstance();
        $offset = ($page - 1) * $perPage;
        $where = "i.company_id = ? AND i.deleted_at IS NULL";
        $params = [$companyId];

        if ($search !== '') {
            $like = '%' . $search . '%';
            $where .= " AND (i.invoice_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)";
            array_push($params, $like, $like, $like);
        }

        if (in_array($status, self::FILTER_STATUSES, true)) {
            $where .= " AND i.status = ?";
            $params[] = $status;
        }

        if ($clientId > 0) {
            $where .= " AND i.client_id = ?";
            $params[] = $clientId;
        }

        if (self::isValidDate($dateFrom)) {
            $where .= " AND i.invoice_date >= ?";
            $params[] = $dateFrom;
        }

        if (self::isValidDate($dateTo)) {
            $where .= " AND i.invoice_date <= ?";
            $params[] = $dateTo;
        }

        $countSt = $db->prepare(
            "SELECT COUNT(*)
             FROM invoices i
             LEFT JOIN clients c ON c.id = i.client_id
             WHERE {$where}"
        );
        $countSt->execute($params);
        $total = (int)$countSt->fetchColumn();

        $rowParams = $params;
        $rowParams[] = $perPage;
        $rowParams[] = $offset;

        $rows = $db->prepare(
            "SELECT i.*, c.name AS client_name, c.phone AS client_phone
             FROM invoices i
             LEFT JOIN clients c ON c.id = i.client_id
             WHERE {$where}
             ORDER BY i.invoice_date DESC, i.id DESC
             LIMIT ? OFFSET ?"
        );
        $rows->execute($rowParams);

        return [
            'items' => $rows->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int)ceil($total / max(1, $perPage))),
            'search' => $search,
            'status' => $status,
            'client_id' => $clientId,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    public static function findForCompany(int $id, int $companyId, bool $includeDeleted = false): ?array
    {
        $db = Database::getInstance();
        $whereDeleted = $includeDeleted ? '' : ' AND i.deleted_at IS NULL';
        $st = $db->prepare(
            "SELECT i.*, c.name AS client_name, c.phone AS client_phone, c.address AS client_address,
                    u.first_name, u.last_name
             FROM invoices i
             LEFT JOIN clients c ON c.id = i.client_id
             LEFT JOIN users u ON u.id = i.created_by
             WHERE i.id = ? AND i.company_id = ?{$whereDeleted}
             LIMIT 1"
        );
        $st->execute([$id, $companyId]);
        return $st->fetch() ?: null;
    }

    public static function getItems(int $invoiceId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT ii.*, p.stock_quantity AS current_stock
             FROM invoice_items ii
             LEFT JOIN products p ON p.id = ii.product_id
             WHERE ii.invoice_id = ?
             ORDER BY ii.id ASC"
        );
        $st->execute([$invoiceId]);
        return $st->fetchAll();
    }

    public static function getPayments(int $invoiceId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT p.*, u.first_name, u.last_name
             FROM payments p
             JOIN users u ON u.id = p.created_by
             WHERE p.invoice_id = ?
             ORDER BY p.id ASC"
        );
        $st->execute([$invoiceId]);
        return $st->fetchAll();
    }

    public static function create(int $companyId, int $userId, array $data): array
    {
        return self::save($companyId, $userId, $data);
    }

    public static function update(int $invoiceId, int $companyId, int $userId, array $data): array
    {
        return self::save($companyId, $userId, $data, $invoiceId);
    }

    public static function duplicate(int $invoiceId, int $companyId, int $userId): array
    {
        $invoice = self::findForCompany($invoiceId, $companyId);
        if (!$invoice) {
            throw new \RuntimeException('Накладная не найдена.');
        }

        $items = self::getItems($invoiceId);
        $payload = [
            'client_id' => (int)($invoice['client_id'] ?? 0),
            'invoice_date' => date('Y-m-d'),
            'discount' => (float)$invoice['discount'],
            'paid_amount' => 0,
            'payment_method' => 'cash',
            'notes' => trim((string)($invoice['notes'] ?? '')),
            'status' => 'draft',
            'items' => array_map(static function (array $item): array {
                return [
                    'product_id' => (int)($item['product_id'] ?? 0),
                    'product_name' => $item['product_name'] ?? '',
                    'unit' => $item['unit'] ?? 'шт',
                    'quantity' => (float)$item['quantity'],
                    'unit_price' => (float)$item['unit_price'],
                    'discount' => (float)($item['discount'] ?? 0),
                ];
            }, $items),
        ];

        return self::create($companyId, $userId, $payload);
    }

    public static function cancel(int $invoiceId, int $companyId, int $userId): bool
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $invoice = self::findForUpdateInTx($db, $invoiceId, $companyId);
            if (!$invoice) {
                $db->rollBack();
                throw new \RuntimeException('Накладная не найдена.');
            }
            if ($invoice['status'] === 'cancelled') {
                $db->commit();
                return true;
            }
            self::assertNoReturns($db, $companyId, $invoiceId);
            if (($invoice['source_type'] ?? null) === 'agent_order') {
                throw new \RuntimeException('Отмена накладной по заказу агента пока не поддерживается.');
            }

            // SM-01: cancel allowed only when Σ REAL MONEY received = 0.
            // Return credit and reversal rows are ledger adjustments, not cash,
            // so they are excluded — a fully-returned invoice can still cancel.
            // We probe for the `source` column so the main DB (where 027b has
            // not yet landed) keeps the earlier strict rule.
            $hasSource = (int)$db->query(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'source'"
            )->fetchColumn();
            if ($hasSource > 0) {
                $paidSt = $db->prepare(
                    "SELECT COALESCE(SUM(amount), 0) FROM payments
                     WHERE invoice_id = ? AND company_id = ? AND source NOT IN ('return_credit','reversal','advance','advance_use')"
                );
            } else {
                $paidSt = $db->prepare(
                    "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE invoice_id = ? AND company_id = ?"
                );
            }
            $paidSt->execute([$invoiceId, $companyId]);
            $sumPaid = (float)$paidSt->fetchColumn();
            if ($sumPaid > 0.0) {
                $db->rollBack();
                throw new \RuntimeException('Отмена невозможна: накладная имеет оплаты. Оформите возврат.');
            }

            // Only invoices that affected stock need stock restored.
            if (!in_array($invoice['status'], ['draft', 'cancelled'], true)) {
                self::restoreStock($db, $companyId, $invoiceId, $userId);
            }
            $db->prepare(
                "UPDATE invoices
                 SET status = 'cancelled',
                     payment_status = 'unpaid',
                     debt_amount = 0,
                     updated_at = NOW()
                 WHERE id = ? AND company_id = ? AND deleted_at IS NULL"
            )->execute([$invoiceId, $companyId]);
            $db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }

    private static function findForUpdateInTx(\PDO $db, int $invoiceId, int $companyId): ?array
    {
        $st = $db->prepare(
            "SELECT * FROM invoices
             WHERE id = ? AND company_id = ? AND deleted_at IS NULL
             LIMIT 1 FOR UPDATE"
        );
        $st->execute([$invoiceId, $companyId]);
        return $st->fetch() ?: null;
    }

    public static function softDelete(int $invoiceId, int $companyId, int $userId): bool
    {
        $db = Database::getInstance();
        $invoice = self::findForUpdate($invoiceId, $companyId);
        if (!$invoice) {
            throw new \RuntimeException('Накладная не найдена.');
        }

        if (($invoice['source_type'] ?? null) === 'agent_order' && $invoice['status'] !== 'cancelled') {
            throw new \RuntimeException('Удаление накладной по заказу агента пока не поддерживается.');
        }

        $db->beginTransaction();
        try {
            self::findForUpdateInTx($db, $invoiceId, $companyId); // same row lock a concurrent return takes
            self::assertNoReturns($db, $companyId, $invoiceId);
            if ($invoice['status'] !== 'cancelled') {
                self::restoreStock($db, $companyId, $invoiceId, $userId);
            }

            $db->prepare(
                "UPDATE invoices
                 SET deleted_at = NOW(), deleted_by = ?, debt_amount = 0, updated_at = NOW()
                 WHERE id = ? AND company_id = ? AND deleted_at IS NULL"
            )->execute([$userId, $invoiceId, $companyId]);
            $db->commit();
            return true;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function shareUrl(array $invoice): string
    {
        return InvoiceQrCode::publicUrlForInvoice($invoice);
    }

    private static function save(int $companyId, int $userId, array $data, ?int $invoiceId = null): array
    {
        $db = Database::getInstance();
        $isUpdate = $invoiceId !== null;

        if (!$isUpdate) {
            $iKey = substr(trim((string)($data['idempotency_key'] ?? '')), 0, 64);
            if ($iKey !== '') {
                $dup = $db->prepare(
                    "SELECT id, invoice_number
                     FROM invoices
                     WHERE idempotency_key = ? AND company_id = ? AND deleted_at IS NULL
                     LIMIT 1"
                );
                $dup->execute([$iKey, $companyId]);
                if ($existing = $dup->fetch()) {
                    return ['id' => (int)$existing['id'], 'number' => $existing['invoice_number'], 'duplicate' => true];
                }
            }
        }

        $db->beginTransaction();
        try {
            $existing = null;
            $oldAffectedStock = false;
            if ($isUpdate) {
                $existing = self::findForUpdate($invoiceId, $companyId);
                if (!$existing) {
                    throw new \RuntimeException('Накладная не найдена.');
                }
                if ($existing['status'] === 'cancelled') {
                    throw new \RuntimeException('Отменённую накладную нельзя редактировать.');
                }
                self::assertNoReturns($db, $companyId, $invoiceId);
                $oldAffectedStock = !in_array($existing['status'], ['draft', 'cancelled'], true);
                if ($oldAffectedStock) {
                    self::restoreStock($db, $companyId, $invoiceId, $userId);
                }
            }

            $normalized = self::normalizePayload($db, $companyId, $data, $existing);
            $invoiceNumber = $existing['invoice_number'] ?? self::reserveInvoiceNumber($db, $companyId);

            $hasDueDate = self::hasDueDateColumn($db);
            if ($isUpdate) {
                $sqlDue = $hasDueDate ? ", due_date = ?" : '';
                $sql = "UPDATE invoices
                        SET client_id = ?, invoice_date = ?{$sqlDue}, subtotal = ?, discount = ?, total = ?,
                            paid_amount = ?, debt_amount = ?, payment_status = ?, status = ?, notes = ?,
                            pdf_path = NULL, updated_at = NOW()
                        WHERE id = ? AND company_id = ? AND deleted_at IS NULL";
                $args = [$normalized['client_id'], $normalized['invoice_date']];
                if ($hasDueDate) { $args[] = $normalized['due_date']; }
                array_push($args,
                    $normalized['subtotal'],
                    $normalized['discount'],
                    $normalized['total'],
                    $normalized['paid_amount'],
                    $normalized['debt_amount'],
                    $normalized['payment_status'],
                    $normalized['status'],
                    $normalized['notes'],
                    $invoiceId,
                    $companyId
                );
                $db->prepare($sql)->execute($args);
                $db->prepare("DELETE FROM invoice_items WHERE invoice_id = ?")->execute([$invoiceId]);
                // Keep payment history (incl. debt payments). Only append delta if paid increased.
                self::insertPaymentDeltaIfNeeded(
                    $db,
                    $companyId,
                    $invoiceId,
                    $normalized,
                    $userId,
                    (float)($existing['paid_amount'] ?? 0)
                );
            } else {
                $cols = 'company_id, client_id, created_by, invoice_number, invoice_date, subtotal, discount, total, paid_amount, debt_amount, payment_status, notes, status, idempotency_key';
                $placeholders = '?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?';
                $args = [
                    $companyId,
                    $normalized['client_id'],
                    $userId,
                    $invoiceNumber,
                    $normalized['invoice_date'],
                    $normalized['subtotal'],
                    $normalized['discount'],
                    $normalized['total'],
                    $normalized['paid_amount'],
                    $normalized['debt_amount'],
                    $normalized['payment_status'],
                    $normalized['notes'],
                    $normalized['status'],
                    $normalized['idempotency_key'],
                ];
                if ($hasDueDate) {
                    $cols .= ', due_date';
                    $placeholders .= ', ?';
                    $args[] = $normalized['due_date'];
                }
                $db->prepare("INSERT INTO invoices ({$cols}) VALUES ({$placeholders})")->execute($args);
                $invoiceId = (int)$db->lastInsertId();
                self::insertPaymentIfNeeded($db, $companyId, $invoiceId, $normalized, $userId);
            }

            $newAffectsStock = !in_array($normalized['status'], ['draft', 'cancelled'], true);
            self::insertItemsAndAdjustStock($db, $companyId, $invoiceId, $normalized['items'], $newAffectsStock, $userId);

            $db->commit();
            return ['id' => $invoiceId, 'number' => $invoiceNumber, 'duplicate' => false];
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private static function normalizePayload(\PDO $db, int $companyId, array $data, ?array $existing = null): array
    {
        $clientId = (int)($data['client_id'] ?? 0);
        if ($clientId > 0) {
            $clientSt = $db->prepare("SELECT id FROM clients WHERE id = ? AND company_id = ? AND status = 'active' LIMIT 1");
            $clientSt->execute([$clientId, $companyId]);
            if (!$clientSt->fetch()) {
                throw new \RuntimeException('Клиент не найден.');
            }
        } else {
            $clientId = null;
        }

        $invoiceDate = trim((string)($data['invoice_date'] ?? date('Y-m-d')));
        if (!self::isValidDate($invoiceDate)) {
            throw new \RuntimeException('Некорректная дата накладной.');
        }

        $dueDateRaw = trim((string)($data['due_date'] ?? ''));
        $dueDate = null;
        if ($dueDateRaw !== '') {
            if (!self::isValidDate($dueDateRaw)) {
                throw new \RuntimeException('Некорректный срок оплаты.');
            }
            if ($dueDateRaw < $invoiceDate) {
                throw new \RuntimeException('Срок оплаты не может быть раньше даты накладной.');
            }
            $dueDate = $dueDateRaw;
        }

        $requestedStatus = trim((string)($data['status'] ?? ''));
        $requestedStatus = in_array($requestedStatus, self::STATUSES, true) ? $requestedStatus : '';

        $items = self::normalizeItems($db, $companyId, $data['items'] ?? []);
        if (empty($items)) {
            throw new \RuntimeException('Добавьте хотя бы один товар.');
        }

        $subtotal = '0.00';
        foreach ($items as $item) {
            $subtotal = bcadd($subtotal, $item['line_total'], 2);
        }

        $discount = min((float)($data['discount'] ?? 0), (float)$subtotal);
        if ($discount < 0) {
            throw new \RuntimeException('Скидка не может быть отрицательной.');
        }

        $total = bcsub($subtotal, self::decimal($discount), 2);
        $paidAmount = max(0.0, (float)($data['paid_amount'] ?? 0));
        $paidAmount = min($paidAmount, (float)$total);
        $debtAmount = max(0.0, (float)bcsub($total, self::decimal($paidAmount), 2));

        $paymentMethod = trim((string)($data['payment_method'] ?? 'cash'));
        if (!in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            $paymentMethod = 'cash';
        }

        $statusData = self::resolveStatuses($requestedStatus, $total, $paidAmount, $debtAmount);

        // I-04: draft invoices never carry a pre-paid amount or debt.
        if ($statusData['status'] === 'draft') {
            $paidAmount = 0.0;
            $debtAmount = 0.0;
        }

        return [
            'client_id' => $clientId,
            'invoice_date' => $invoiceDate,
            'due_date' => $dueDate,
            'items' => $items,
            'subtotal' => $subtotal,
            'discount' => self::decimal($discount),
            'total' => $total,
            'paid_amount' => self::decimal($paidAmount),
            'debt_amount' => self::decimal($debtAmount),
            'payment_status' => $statusData['payment_status'],
            'status' => $statusData['status'],
            'payment_method' => $paymentMethod,
            'notes' => trim((string)($data['notes'] ?? '')),
            'idempotency_key' => substr(trim((string)($data['idempotency_key'] ?? '')), 0, 64) ?: null,
        ];
    }

    private static function normalizeItems(\PDO $db, int $companyId, array $rawItems): array
    {
        $items = [];
        foreach ($rawItems as $index => $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $quantity = (float)($item['quantity'] ?? 0);
            $quantity = round($quantity, 3);
            if ($quantity <= 0) {
                throw new \RuntimeException('Количество товара должно быть больше 0.');
            }

            $lineDiscount = max(0.0, (float)($item['discount'] ?? 0));
            if ($productId <= 0) {
                throw new \RuntimeException('Выберите товар для каждой позиции.');
            }

            $prodSt = $db->prepare(
                "SELECT id, name, unit, sale_price, stock_quantity
                 FROM products
                 WHERE id = ? AND company_id = ? AND status = 'active'
                 LIMIT 1"
            );
            $prodSt->execute([$productId, $companyId]);
            $product = $prodSt->fetch();
            if (!$product) {
                throw new \RuntimeException('Один из товаров не найден.');
            }

            $unitPrice = isset($item['unit_price']) ? (float)$item['unit_price'] : (float)$product['sale_price'];
            if ($unitPrice < 0) {
                throw new \RuntimeException('Цена товара не может быть отрицательной.');
            }

            $availableStock = (float)$product['stock_quantity'];
            if ($quantity > $availableStock) {
                throw new \RuntimeException('Недостаточно остатка для товара: ' . $product['name']);
            }

            $lineSubtotal = bcmul(self::decimal($quantity, 3), self::decimal($unitPrice), 2);
            $lineTotal = max(0.0, (float)bcsub($lineSubtotal, self::decimal($lineDiscount), 2));

            $items[] = [
                'product_id' => $productId,
                'product_name' => $product['name'],
                'unit' => $product['unit'],
                'quantity' => self::decimal($quantity, 3),
                'unit_price' => self::decimal($unitPrice),
                'discount' => self::decimal($lineDiscount),
                'line_total' => self::decimal($lineTotal),
            ];
        }

        return $items;
    }

    private static function insertItemsAndAdjustStock(\PDO $db, int $companyId, int $invoiceId, array $items, bool $decrementStock, int $userId): void
    {
        $insItem = $db->prepare(
            "INSERT INTO invoice_items
             (invoice_id, product_id, product_name, unit, quantity, unit_price, discount, line_total, cost_price)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $updateStock = $db->prepare(
            "UPDATE products
             SET stock_quantity = stock_quantity - ?
             WHERE id = ? AND company_id = ? AND stock_quantity >= ?"
        );
        $readWac = $db->prepare('SELECT purchase_price FROM products WHERE id = ? AND company_id = ? LIMIT 1');
        $warehouseId = $decrementStock ? (\App\Models\Warehouse::defaultForCompany($companyId)['id'] ?? null) : null;

        foreach ($items as $item) {
            // Phase 08.4: freeze the product's current WAC into this line the
            // moment it actually debits stock — a draft never does, so its
            // cost_price stays NULL until/unless it is later confirmed (the
            // same moment insertItemsAndAdjustStock runs again with
            // $decrementStock=true for the replaced item row). NULL means
            // "cost unknown", never 0 — see PurchaseService::recomputeWac.
            $costPrice = null;
            if ($decrementStock && (int)$item['product_id'] > 0) {
                $readWac->execute([$item['product_id'], $companyId]);
                $wac = $readWac->fetchColumn();
                $costPrice = ($wac === false || $wac === null) ? null : (string)$wac;
            }

            $insItem->execute([
                $invoiceId,
                $item['product_id'],
                $item['product_name'],
                $item['unit'],
                $item['quantity'],
                $item['unit_price'],
                $item['discount'],
                $item['line_total'],
                $costPrice,
            ]);

            // I-04: a draft invoice must not change stock, debt, or reports.
            if (!$decrementStock) {
                continue;
            }
            $updateStock->execute([
                $item['quantity'],
                $item['product_id'],
                $companyId,
                $item['quantity'],
            ]);
            if ($updateStock->rowCount() !== 1) {
                throw new \RuntimeException('Не удалось списать остаток товара.');
            }
            if ($warehouseId !== null && (int)$item['product_id'] > 0) {
                \App\Services\StockService::issueSale($companyId, (int)$warehouseId, (int)$item['product_id'], (string)$item['quantity'], $userId, $invoiceId);
            }
        }
    }

    private static function insertPaymentIfNeeded(\PDO $db, int $companyId, int $invoiceId, array $data, int $userId): void
    {
        if ((float)$data['paid_amount'] <= 0) {
            return;
        }

        $db->prepare(
            "INSERT INTO payments
             (company_id, invoice_id, client_id, amount, payment_method, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $companyId,
            $invoiceId,
            $data['client_id'],
            $data['paid_amount'],
            $data['payment_method'],
            $data['notes'] !== '' ? $data['notes'] : null,
            $userId,
        ]);
        \App\Services\FinanceService::creditClientPayment(
            $db, $companyId, (string)$data['payment_method'], self::decimal((float)$data['paid_amount']), $userId, (int)$db->lastInsertId()
        );
    }

    /** On edit: append only positive paid delta; never wipe debt payment history. */
    private static function insertPaymentDeltaIfNeeded(
        \PDO $db,
        int $companyId,
        int $invoiceId,
        array $data,
        int $userId,
        float $previousPaid
    ): void {
        $newPaid = (float)$data['paid_amount'];
        $delta = round($newPaid - $previousPaid, 2);
        if ($delta <= 0.001) {
            return;
        }

        $db->prepare(
            "INSERT INTO payments
             (company_id, invoice_id, client_id, amount, payment_method, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $companyId,
            $invoiceId,
            $data['client_id'],
            self::decimal($delta),
            $data['payment_method'],
            'Корректировка оплаты при редактировании',
            $userId,
        ]);
        \App\Services\FinanceService::creditClientPayment(
            $db, $companyId, (string)$data['payment_method'], self::decimal($delta), $userId, (int)$db->lastInsertId()
        );
    }

    private static function reserveInvoiceNumber(\PDO $db, int $companyId): string
    {
        $lock = $db->prepare("SELECT next_invoice_number FROM companies WHERE id = ? FOR UPDATE");
        $lock->execute([$companyId]);
        $next = (int)$lock->fetchColumn();
        if ($next <= 0) {
            $next = 1;
        }

        $number = 'NK-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
        $db->prepare("UPDATE companies SET next_invoice_number = next_invoice_number + 1 WHERE id = ?")
            ->execute([$companyId]);

        return $number;
    }

    private static function restoreStock(\PDO $db, int $companyId, int $invoiceId, int $userId): void
    {
        $items = $db->prepare("SELECT product_id, quantity FROM invoice_items WHERE invoice_id = ?");
        $items->execute([$invoiceId]);
        $restore = $db->prepare(
            "UPDATE products
             SET stock_quantity = stock_quantity + ?
             WHERE id = ? AND company_id = ?"
        );
        $warehouse = \App\Models\Warehouse::defaultForCompany($companyId);
        $warehouseId = $warehouse['id'] ?? null;

        foreach ($items->fetchAll() as $item) {
            if ((int)$item['product_id'] <= 0) {
                continue;
            }
            $restore->execute([$item['quantity'], $item['product_id'], $companyId]);
            if ($warehouseId !== null) {
                \App\Services\StockService::reverseSale($companyId, (int)$warehouseId, (int)$item['product_id'], (string)$item['quantity'], $userId, $invoiceId);
            }
        }
    }

    /** Cancel/edit/delete restore the SOLD quantity, so after a return they would put goods into stock twice. */
    public static function hasReturns(int $companyId, int $invoiceId): bool
    {
        $st = Database::getInstance()->prepare("SELECT 1 FROM returns WHERE company_id = ? AND source_invoice_id = ? AND status <> 'cancelled' LIMIT 1");
        $st->execute([$companyId, $invoiceId]);
        return (bool)$st->fetchColumn();
    }

    private static function assertNoReturns(\PDO $db, int $companyId, int $invoiceId): void
    {
        if (self::hasReturns($companyId, $invoiceId)) {
            throw new \RuntimeException(self::HAS_RETURNS_ERROR);
        }
    }

    private static function findForUpdate(int $invoiceId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT *
             FROM invoices
             WHERE id = ? AND company_id = ? AND deleted_at IS NULL
             LIMIT 1
             FOR UPDATE"
        );
        $st->execute([$invoiceId, $companyId]);
        return $st->fetch() ?: null;
    }

    private static function resolveStatuses(string $requestedStatus, string $total, float $paidAmount, float $debtAmount): array
    {
        if ($requestedStatus === 'cancelled') {
            return ['status' => 'cancelled', 'payment_status' => 'unpaid'];
        }

        if ($requestedStatus === 'draft') {
            return ['status' => 'draft', 'payment_status' => 'unpaid'];
        }

        if ((float)$total <= 0.0) {
            return ['status' => 'draft', 'payment_status' => 'unpaid'];
        }

        if ($paidAmount >= (float)$total) {
            return ['status' => 'paid', 'payment_status' => 'paid'];
        }

        if ($paidAmount > 0.0 && $debtAmount > 0.0) {
            return ['status' => 'partial', 'payment_status' => 'partial'];
        }

        return ['status' => 'unpaid', 'payment_status' => 'unpaid'];
    }

    private static ?bool $dueDateColumnCache = null;
    private static function hasDueDateColumn(\PDO $db): bool
    {
        if (self::$dueDateColumnCache !== null) {
            return self::$dueDateColumnCache;
        }
        $st = $db->prepare(
            "SELECT 1 FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'invoices' AND column_name = 'due_date'
             LIMIT 1"
        );
        $st->execute();
        self::$dueDateColumnCache = (bool)$st->fetchColumn();
        return self::$dueDateColumnCache;
    }

    public static function resetSchemaCache(): void
    {
        self::$dueDateColumnCache = null;
    }

    private static function isValidDate(string $date): bool
    {
        if ($date === '') {
            return false;
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    private static function decimal(float|int|string $value, int $scale = 2): string
    {
        return number_format((float)$value, $scale, '.', '');
    }
}
