/*
| Fix BenTaher_erp mapping corrections:
|
| 1) warehouse_type: stores=0, halls=1 (ERP standard, not 1/2)
| 2) created_by: unmapped emp → smallest BenTaher_erp user id
|
| Payment methods are already swapped by the PHP converter
| (INS 2 تقسيط → ERP 3, INS 3 صك → ERP 2). Do not swap them again here:
| the sales form shows the bank list only when payment_method_id = 2.
*/

DECLARE @TargetCompany NVARCHAR(64) = N'BenTaher_erp';
DECLARE @FallbackUserId BIGINT = (
    SELECT MIN(id)
    FROM new_erp.dbo.users
    WHERE company = @TargetCompany
);

-- 1) Warehouse types
UPDATE BenTaher_erp.dbo.warehouses
SET warehouse_type = 0, updated_at = GETDATE()
WHERE id < 10000;

UPDATE BenTaher_erp.dbo.warehouses
SET warehouse_type = 1, updated_at = GETDATE()
WHERE id >= 10000;

-- created_by fallback for unmapped emp
UPDATE BenTaher_erp.dbo.sales_invoices
SET created_by = @FallbackUserId, updated_at = GETDATE()
WHERE created_by IS NULL;

UPDATE BenTaher_erp.dbo.sales_invoice_lines
SET created_by = @FallbackUserId, updated_at = GETDATE()
WHERE created_by IS NULL;

UPDATE BenTaher_erp.dbo.purchase_invoices
SET created_by = @FallbackUserId, updated_at = GETDATE()
WHERE created_by IS NULL;

UPDATE BenTaher_erp.dbo.purchase_invoice_lines
SET created_by = @FallbackUserId, updated_at = GETDATE()
WHERE created_by IS NULL;

UPDATE BenTaher_erp.dbo.purchase_returns
SET created_by = @FallbackUserId, updated_at = GETDATE()
WHERE created_by IS NULL;

UPDATE BenTaher_erp.dbo.installment_contracts
SET created_by = @FallbackUserId, updated_at = GETDATE()
WHERE created_by IS NULL;
