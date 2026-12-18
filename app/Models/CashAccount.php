<?php

namespace App\Models;

use App\Core\Database;

class CashAccount
{
    public const ROLE_LABELS = [
        'payment_in'       => 'Оплата от клиента',
        'return_refund'    => 'Возврат денег клиенту',
        'expense'          => 'Расход',
        'supplier_payment' => 'Оплата поставщику',
        'handover_in'      => 'Сдача агента',
        'handover_out'     => 'Передача',
        'adjustment'       => 'Внесение / выдача',
        'reconciliation'   => 'Сверка кассы',
    ];

    /** The company's default cash account, created on first use if a company predates migration 045. */
    public static function defaultForCompany(int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT * FROM cash_accounts WHERE company_id = ? AND owner_type = 'company' AND is_default = 1 LIMIT 1"
        );
        $st->execute([$companyId]);
        $row = $st->fetch();
        if ($row) {
            return $row;
        }
        $db->prepare(
            "INSERT INTO cash_accounts (company_id, name, owner_type, is_default) VALUES (?, 'Касса владельца', 'company', 1)"
        )->execute([$companyId]);
        $st->execute([$companyId]);
        return $st->fetch();
    }

    public static function findForCompany(int $id, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM cash_accounts WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$id, $companyId]);
        return $st->fetch() ?: null;
    }

    /** opening_balance + Σ amount_in − Σ amount_out (BUSINESS-LOGIC.md §2.6). */
    public static function balance(int $companyId, int $accountId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT ca.opening_balance
                    + COALESCE((SELECT SUM(amount_in) FROM cash_movements WHERE company_id = ca.company_id AND cash_account_id = ca.id), 0)
                    - COALESCE((SELECT SUM(amount_out) FROM cash_movements WHERE company_id = ca.company_id AND cash_account_id = ca.id), 0)
             FROM cash_accounts ca WHERE ca.id = ? AND ca.company_id = ?'
        );
        $st->execute([$accountId, $companyId]);
        $v = $st->fetchColumn();
        return $v === false ? '0.00' : number_format((float)$v, 2, '.', '');
    }

    public static function movements(int $companyId, int $accountId, int $limit = 100): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT * FROM cash_movements WHERE company_id = ? AND cash_account_id = ? ORDER BY id DESC LIMIT ?'
        );
        $st->bindValue(1, $companyId, \PDO::PARAM_INT);
        $st->bindValue(2, $accountId, \PDO::PARAM_INT);
        $st->bindValue(3, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    /** Σ of every agent's current cash-on-hand (Phase 09 ledger, read-only here). */
    public static function agentCashTotal(int $companyId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT COALESCE(SUM(balance), 0) FROM agent_cash WHERE company_id = ?');
        $st->execute([$companyId]);
        return number_format((float)$st->fetchColumn(), 2, '.', '');
    }

    /**
     * Append one ledger row. Must run inside the caller's own transaction.
     * Takes the account row lock first so concurrent outflows cannot both
     * pass the non-negative check. Idempotent on (company_id, key): a replay
     * returns the existing movement id and writes nothing.
     */
    public static function record(
        \PDO $db,
        int $companyId,
        int $accountId,
        string $amountIn,
        string $amountOut,
        string $role,
        int $userId,
        ?string $refType = null,
        ?int $refId = null,
        ?string $note = null,
        ?string $idempotencyKey = null,
        ?int $adjustmentOf = null
    ): int {
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $dup = $db->prepare('SELECT id FROM cash_movements WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
            $dup->execute([$companyId, $idempotencyKey]);
            if (($existing = $dup->fetchColumn()) !== false) {
                return (int)$existing;
            }
        }

        $in = bccomp($amountIn, '0', 2) > 0;
        $out = bccomp($amountOut, '0', 2) > 0;
        if ($in === $out) {
            throw new \RuntimeException('Движение денег должно быть либо приходом, либо расходом.');
        }

        $lock = $db->prepare('SELECT id FROM cash_accounts WHERE id = ? AND company_id = ? AND status = \'active\' FOR UPDATE');
        $lock->execute([$accountId, $companyId]);
        if (!$lock->fetchColumn()) {
            throw new \RuntimeException('Счёт не найден.');
        }

        if ($out) {
            $balSt = $db->prepare(
                'SELECT ca.opening_balance
                        + COALESCE((SELECT SUM(amount_in) FROM cash_movements WHERE company_id = ca.company_id AND cash_account_id = ca.id), 0)
                        - COALESCE((SELECT SUM(amount_out) FROM cash_movements WHERE company_id = ca.company_id AND cash_account_id = ca.id), 0)
                 FROM cash_accounts ca WHERE ca.id = ?'
            );
            $balSt->execute([$accountId]);
            $balance = number_format((float)$balSt->fetchColumn(), 2, '.', '');
            if (bccomp($amountOut, $balance, 2) > 0) {
                throw new \RuntimeException('Недостаточно денег на счёте: остаток ' . $balance . ' с.');
            }
        }

        $db->prepare(
            'INSERT INTO cash_movements
             (company_id, cash_account_id, amount_in, amount_out, role, ref_type, ref_id, note, idempotency_key, adjustment_of, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $companyId, $accountId, $in ? $amountIn : '0.00', $out ? $amountOut : '0.00', $role,
            $refType, $refId, $note, $idempotencyKey ?: null, $adjustmentOf, $userId,
        ]);
        return (int)$db->lastInsertId();
    }
}
