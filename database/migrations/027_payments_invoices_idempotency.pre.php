<?php
/**
 * Pre-check for migration 027.
 *
 * Refuses application when existing rows already violate the
 * `(company_id, idempotency_key)` uniqueness the migration is about to
 * enforce. Historical duplicates are never deleted automatically — the
 * operator must reconcile them first.
 *
 * Executes inside bin/migrate.php with $pdo and $name in scope.
 *
 * @var PDO    $pdo
 * @var string $name
 */

// Invoices table may already carry the column from migration 008; probe it.
$hasInvIdem = (bool)$pdo->query(
    "SELECT 1 FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name='invoices' AND column_name='idempotency_key'
      LIMIT 1"
)->fetchColumn();

if ($hasInvIdem) {
    $dups = $pdo->query(
        "SELECT company_id, idempotency_key, COUNT(*) c
           FROM invoices
          WHERE idempotency_key IS NOT NULL AND idempotency_key <> ''
          GROUP BY company_id, idempotency_key
         HAVING c > 1
          LIMIT 5"
    )->fetchAll(PDO::FETCH_ASSOC);
    if ($dups) {
        $msg = "invoices has " . count($dups) . "+ pre-existing (company_id, idempotency_key) duplicate groups; first:\n";
        foreach ($dups as $d) {
            $msg .= sprintf("    company=%d key=%s count=%d\n",
                (int)$d['company_id'], $d['idempotency_key'], (int)$d['c']);
        }
        $msg .= "Reconcile these rows manually (never delete historical financial records without a documented adjustment).";
        throw new RuntimeException($msg);
    }
}

$hasPayIdem = (bool)$pdo->query(
    "SELECT 1 FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name='payments' AND column_name='idempotency_key'
      LIMIT 1"
)->fetchColumn();

if ($hasPayIdem) {
    $dups = $pdo->query(
        "SELECT company_id, idempotency_key, COUNT(*) c
           FROM payments
          WHERE idempotency_key IS NOT NULL AND idempotency_key <> ''
          GROUP BY company_id, idempotency_key
         HAVING c > 1
          LIMIT 5"
    )->fetchAll(PDO::FETCH_ASSOC);
    if ($dups) {
        $msg = "payments has " . count($dups) . "+ pre-existing (company_id, idempotency_key) duplicate groups; first:\n";
        foreach ($dups as $d) {
            $msg .= sprintf("    company=%d key=%s count=%d\n",
                (int)$d['company_id'], $d['idempotency_key'], (int)$d['c']);
        }
        $msg .= "Reconcile these rows manually (never delete historical financial records without a documented adjustment).";
        throw new RuntimeException($msg);
    }
}
