-- 052: a fully returned sale writes status AND payment_status = 'returned', but payment_status never learned the
-- value (non-strict servers stored ''; strict servers rejected the return). Label-only repair: no amounts change.
ALTER TABLE invoices MODIFY COLUMN payment_status ENUM('unpaid','partial','paid','returned') NOT NULL DEFAULT 'unpaid';

UPDATE invoices SET payment_status = 'returned' WHERE status = 'returned' AND payment_status = '';
