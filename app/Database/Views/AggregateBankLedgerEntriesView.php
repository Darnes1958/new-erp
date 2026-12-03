<?php

namespace App\Database\Views;

class AggregateBankLedgerEntriesView
{
    public function createSql(): string
    {
        return <<<'SQL'
CREATE VIEW aggregate_bank_ledger_entries AS
SELECT
    CAST(pb.id AS varchar(20)) + N'-open' AS row_key,
    pb.id AS payroll_bank_id,
    pb.bank_ledger_from AS rep_date,
    N'رصيد منقول' AS kind_label,
    CAST(NULL AS nvarchar(255)) AS description,
    CAST(COALESCE(pb.opening_balance, 0) AS decimal(14, 3)) AS mden,
    CAST(0 AS decimal(14, 3)) AS daen,
    CAST(NULL AS bigint) AS document_no,
    CAST(NULL AS nvarchar(500)) AS notes,
    CAST(0 AS int) AS source_order,
    pb.id AS sort_id
FROM payroll_banks pb
WHERE pb.bank_ledger_from IS NOT NULL

UNION ALL

SELECT
    N'batch-' + CAST(db.id AS varchar(20)),
    db.payroll_bank_id,
    db.batch_date,
    N'تحصيل أقساط',
    CAST(NULL AS nvarchar(255)),
    CAST(
        CASE
            WHEN COALESCE(db.total_amount, 0) > 0 THEN db.total_amount
            ELSE COALESCE(lines.amount, 0)
        END AS decimal(14, 3)
    ),
    CAST(0 AS decimal(14, 3)),
    db.id,
    CAST(db.notes AS nvarchar(500)),
    CAST(1 AS int),
    db.id
FROM deduction_batches db
INNER JOIN payroll_banks pb ON pb.id = db.payroll_bank_id
LEFT JOIN (
    SELECT deduction_batch_id, SUM(amount) AS amount
    FROM deduction_batch_lines
    GROUP BY deduction_batch_id
) lines ON lines.deduction_batch_id = db.id
WHERE db.status = 1
  AND db.payroll_bank_id IS NOT NULL
  AND pb.bank_ledger_from IS NOT NULL
  AND db.batch_date >= pb.bank_ledger_from
  AND (
      COALESCE(db.total_amount, 0) > 0
      OR COALESCE(lines.amount, 0) > 0
  )

UNION ALL

SELECT
    N'move-' + CAST(m.id AS varchar(20)),
    m.payroll_bank_id,
    m.movement_date,
    t.name,
    CAST(NULL AS nvarchar(255)),
    CASE WHEN t.direction = 1 THEN m.amount ELSE CAST(0 AS decimal(14, 3)) END,
    CASE WHEN t.direction = 0 THEN m.amount ELSE CAST(0 AS decimal(14, 3)) END,
    m.id,
    CAST(m.notes AS nvarchar(500)),
    CAST(2 AS int),
    m.id
FROM aggregate_bank_movements m
INNER JOIN aggregate_movement_types t ON t.id = m.movement_type_id
INNER JOIN payroll_banks pb ON pb.id = m.payroll_bank_id
WHERE pb.bank_ledger_from IS NOT NULL
  AND m.movement_date >= pb.bank_ledger_from
SQL;
    }
}
