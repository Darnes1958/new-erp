<?php

namespace App\Services\Conversion;

use App\Support\Conversion\LegacyInvoiceNumberGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CompanyDataConverter
{
    protected string $source;

    protected string $target;

    /** @var array<string, callable> */
    protected array $steps = [];

    public function __construct(
        string $source = 'Motafoek',
        string $target = 'testERP',
    ) {
        $this->source = $source;
        $this->target = $target;

        $this->steps = [
            'register_company' => fn () => $this->registerCompany(),
            'users' => fn () => $this->convertUsers(),
            'company_settings' => fn () => $this->convertCompanySettings(),
            'payment_methods' => fn () => $this->convertPaymentMethods(),
            'master' => fn () => $this->convertMasterData(),
            'items' => fn () => $this->convertItems(),
            'purchases' => fn () => $this->convertPurchases(),
            'sales' => fn () => $this->convertSales(),
            'fifo' => fn () => $this->convertFifo(),
            'payments' => fn () => $this->convertPayments(),
            'installments' => fn () => $this->convertInstallments(),
            'finance' => fn () => $this->convertFinance(),
            'excel_settings' => fn () => $this->convertBankExcelImportSettings(),
            'operation_logs' => fn () => $this->convertSystemOperationLogs(),
        ];
    }

    public function availableSteps(): array
    {
        return array_keys($this->steps);
    }

    public function convert(bool $fresh = false, ?array $only = null): void
    {
        $this->assertConnections();

        foreach (['purchases' => 'buys', 'sales' => 'sells'] as $step => $table) {
            if (($only === null || in_array($step, $only, true)) && Schema::connection($this->source)->hasTable($table)) {
                LegacyInvoiceNumberGuard::assertUnique($this->source, $table, $this->invoiceNumberColumn($table));
            }
        }

        if ($fresh) {
            $this->clearTarget();
        }

        $steps = $only
            ? array_intersect_key($this->steps, array_flip($only))
            : $this->steps;

        $this->disableForeignKeys();

        try {
            foreach ($steps as $name => $step) {
                $this->log("Converting: {$name}");

                if (in_array($name, ['register_company', 'company_settings', 'users'], true)) {
                    $step();
                } else {
                    DB::connection($this->target)->transaction($step);
                }

                $this->log("Done: {$name}");
            }
        } finally {
            $this->enableForeignKeys();
        }
    }

    protected function assertConnections(): void
    {
        foreach ([$this->source, $this->target] as $connection) {
            if (! config("database.connections.{$connection}")) {
                throw new RuntimeException("Database connection [{$connection}] is not configured.");
            }

            DB::connection($connection)->getPdo();
        }
    }

    protected function clearTarget(): void
    {
        $this->log('Clearing target database...');

        $tables = [
            'wrong_deduction_accounts', 'wrong_deductions', 'deduction_import_date_ranges',
            'deduction_import_staging_lines', 'deduction_batch_lines', 'deduction_batches',
            'installment_suspended', 'installment_cheques', 'installment_stops_without_contract',
            'installment_stops', 'installment_surplus_archives', 'installment_surplus',
            'installment_deduction_archives', 'installment_deductions',
            'installment_contract_archives', 'installment_contracts',
            'workplaces', 'installment_banks', 'payroll_banks',
            'sales_quotation_lines', 'sales_quotations', 'fund_transfers',
            'supplier_payments', 'customer_receipts', 'stock_movements',
            'fifo_allocations', 'purchase_invoice_lines', 'purchase_returns',
            'purchase_invoices', 'sales_invoice_lines', 'sales_returns', 'sales_invoices',
            'warehouse_stocks', 'item_prices', 'item_barcodes', 'items',
            'bank_accounts', 'cash_boxes', 'suppliers', 'customers',
            'rent_transactions', 'rent_profiles', 'salary_transactions', 'salary_profiles',
            'expenses', 'expense_types',
            'system_operation_logs',
            'customer_types', 'warehouses', 'brands', 'item_types', 'units',
        ];

        DB::connection($this->target)->statement('EXEC sp_MSforeachtable "ALTER TABLE ? NOCHECK CONSTRAINT ALL"');

        foreach ($tables as $table) {
            DB::connection($this->target)->table($table)->delete();
        }

        DB::connection($this->target)->statement('EXEC sp_MSforeachtable "ALTER TABLE ? WITH CHECK CHECK CONSTRAINT ALL"');

        $this->reseedPaymentMethods();
    }

    protected function reseedPaymentMethods(): void
    {
        DB::connection($this->target)->table('payment_methods')->delete();
    }

    protected function convertUsers(): void
    {
        $legacyAuth = config('erp.legacy_auth_connection', 'InsFila');

        (new AuthDataConverter($legacyAuth))->convertCompanyUsers($this->source, $this->target);
    }

    protected function registerCompany(): void
    {
        $profile = $this->resolveCompanyProfile();

        DB::connection((string) config('erp.central_connection', 'sqlsrv'))
            ->table('our_companies')
            ->updateOrInsert(
                ['connection_name' => $this->target],
                $profile,
            );

        $this->log("Registered our_companies [{$this->target}] from [{$this->source}] ({$profile['display_name']})");
    }

    /**
     * @return array{
     *     display_name: string,
     *     display_name_suffix: ?string,
     *     comp_code: ?string,
     *     address: ?string,
     *     phone: ?string,
     *     logo_path: ?string,
     *     is_active: bool
     * }
     */
    protected function resolveCompanyProfile(): array
    {
        $central = (string) config('erp.central_connection', 'sqlsrv');
        $existing = DB::connection($central)
            ->table('our_companies')
            ->where('connection_name', $this->source)
            ->first();

        if ($existing) {
            return [
                'display_name' => (string) ($existing->display_name ?: $this->source),
                'display_name_suffix' => $this->nullableString($existing->display_name_suffix ?? null),
                'comp_code' => $this->nullableString($existing->comp_code ?? null),
                'address' => $this->nullableString($existing->address ?? null),
                'phone' => $this->nullableString($existing->phone ?? null),
                'logo_path' => $this->nullableString($existing->logo_path ?? null),
                'is_active' => true,
            ];
        }

        $legacy = $this->findLegacyOurCompanyRow();

        if ($legacy) {
            return [
                'display_name' => $this->nullableString($legacy->CompanyName ?? null) ?? $this->source,
                'display_name_suffix' => $this->nullableString($legacy->CompanyNameSuffix ?? null),
                'comp_code' => $this->nullableString($legacy->CompCode ?? null),
                'address' => $this->nullableString($legacy->address ?? $legacy->Address ?? null),
                'phone' => $this->nullableString($legacy->phone ?? $legacy->Phone ?? null),
                'logo_path' => null,
                'is_active' => true,
            ];
        }

        return [
            'display_name' => $this->source,
            'display_name_suffix' => null,
            'comp_code' => null,
            'address' => null,
            'phone' => null,
            'logo_path' => null,
            'is_active' => true,
        ];
    }

    protected function findLegacyOurCompanyRow(): ?object
    {
        $connections = array_values(array_unique([
            (string) config('erp.legacy_auth_connection', 'InsFila'),
            $this->source,
        ]));

        foreach ($connections as $connection) {
            if (! config("database.connections.{$connection}")) {
                continue;
            }

            try {
                if (! Schema::connection($connection)->hasTable('OurCompany')) {
                    continue;
                }

                $query = DB::connection($connection)->table('OurCompany');
                $row = (clone $query)->where('Company', $this->source)->first()
                    ?? (clone $query)->where('Company', $this->target)->first();

                if ($row) {
                    return $row;
                }

                $only = $query->get();

                if ($only->count() === 1) {
                    return $only->first();
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    protected function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    protected function convertCompanySettings(): void
    {
        $legacyConnection = config('erp.legacy_auth_connection', 'InsFila');

        if (! config("database.connections.{$legacyConnection}")) {
            throw new RuntimeException("Legacy auth connection [{$legacyConnection}] is not configured.");
        }

        $row = DB::connection($legacyConnection)
            ->table('settings')
            ->where('company', $this->source)
            ->first();

        if (! $row) {
            $this->log("No legacy settings found for [{$this->source}]");

            return;
        }

        DB::connection((string) config('erp.central_connection', 'sqlsrv'))->table('company_settings')->updateOrInsert(
            ['company' => $this->target],
            [
                'has_expiry_dates' => (bool) ((int) ($row->has_exp ?? 0)),
                'has_dual_unit' => (bool) ((int) ($row->has_two ?? 0)),
                'multi_warehouse' => (bool) ((int) ($row->many_place ?? 0)),
                'wholesale_retail' => (bool) ((int) ($row->jomla ?? 0)),
                'barcode_enabled' => (bool) ((int) ($row->barcode ?? 0)),
                'link_sales_to_installments' => (bool) ((int) ($row->is_together ?? 0)),
                'installment_by_payroll_bank' => true,
                'auto_price_update' => false,
                'user_message' => null,
                'alert_message' => $row->alertMessage ?? null,
            ],
        );

        $this->log("Company settings migrated: {$this->source} -> {$this->target}");
    }

    protected function convertPaymentMethods(): void
    {
        $codes = [
            1 => 'cash',
            2 => 'bank',
            3 => 'installment',
            4 => 'discount',
        ];

        $rows = $this->sourceQuery('price_types')
            ->map(function ($row) use ($codes) {
                return [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'code' => $codes[(int) $row->id] ?? 'other_'.$row->id,
                    'rate' => $row->rate ?? 0,
                    'adjustment_value' => $row->val ?? 0,
                    'adjustment_direction' => (int) ($row->inc_dec ?? 0),
                    'is_active' => true,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            })
            ->all();

        $this->insertWithIdentity('payment_methods', $rows);
    }

    protected function convertMasterData(): void
    {
        $this->insertWithIdentity('units', $this->sourceQuery('unitas')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'abbreviation' => null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        foreach ($this->sourceQuery('unitbs') as $row) {
            $exists = DB::connection($this->target)->table('units')->where('id', $row->id)->exists();
            if (! $exists) {
                $this->insertWithIdentity('units', [[
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'abbreviation' => null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]]);
            }
        }

        $this->insertWithIdentity('item_types', $this->mapSimple('item_types'));
        $this->insertWithIdentity('brands', $this->sourceQuery('companies')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('warehouses', $this->sourceQuery('places')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'warehouse_type' => (int) ($row->place_type ?? 1),
            'is_active' => true,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('customer_types', $this->mapSimple('customer_types'));

        $this->insertWithIdentity('customers', $this->sourceQuery('customers')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'address' => $row->address ?? null,
            'mdar' => $row->mdar ?? null,
            'libyana' => $row->libyana ?? null,
            'card_no' => $row->card_no ?? null,
            'others' => $row->others ?? null,
            'customer_type_id' => $row->customer_type_id ?? null,
            'created_by' => $row->user_id ?? null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('suppliers', $this->sourceQuery('suppliers')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'address' => $row->address ?? null,
            'mdar' => $row->mdar ?? null,
            'libyana' => $row->libyana ?? null,
            'card_no' => null,
            'others' => null,
            'created_by' => $row->user_id ?? null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('cash_boxes', $this->sourceQuery('kazenas')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'opening_balance' => $row->balance ?? 0,
            'assigned_user_id' => $row->user_id,
            'is_active' => true,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('bank_accounts', $this->sourceQuery('accs')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'account_number' => $row->acc,
            'opening_balance' => $row->raseed ?? 0,
            'is_active' => true,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());
    }

    protected function convertItems(): void
    {
        $this->insertWithIdentity('items', $this->sourceQuery('items')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'barcode' => $row->barcode,
            'item_type_id' => $row->item_type_id,
            'brand_id' => $row->company_id,
            'primary_unit_id' => $row->unita_id,
            'secondary_unit_id' => $row->unitb_id,
            'has_dual_unit' => (bool) ((int) ($row->two_unit ?? 0)),
            'conversion_factor' => $row->count ?? 1,
            'default_buy_price' => $row->price_buy ?? 0,
            'is_active' => true,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('item_barcodes', $this->itemBarcodeRows());

        $buyPrices = $this->uniqueItemPrices($this->sourceQuery('price_buys')->map(fn ($row) => [
            'item_id' => (int) $row->item_id,
            'payment_method_id' => (int) $row->price_type_id,
            'price_kind' => 'buy',
            'price_primary' => $row->price1 ?? 0,
            'price_secondary' => $row->price2 ?? 0,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $sellPrices = $this->uniqueItemPrices($this->sourceQuery('price_sells')->map(fn ($row) => [
            'item_id' => (int) $row->item_id,
            'payment_method_id' => (int) $row->price_type_id,
            'price_kind' => 'sell',
            'price_primary' => $row->price1 ?? 0,
            'price_secondary' => $row->price2 ?? 0,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertRows('item_prices', $buyPrices);
        $this->insertRows('item_prices', $sellPrices);

        $this->insertWithIdentity('warehouse_stocks', $this->sourceQuery('place_stocks')->map(fn ($row) => [
            'id' => (int) $row->id,
            'warehouse_id' => (int) $row->place_id,
            'item_id' => (int) $row->item_id,
            'quantity_primary' => $row->stock1 ?? 0,
            'quantity_secondary' => $row->stock2 ?? 0,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());
    }

    /**
     * Legacy ERP sells/buys tables usually have no order_id column; id is the invoice number there.
     * The order_id column of the acc_trans view belongs to receipts and is not used.
     */
    protected function invoiceNumberColumn(string $table): string
    {
        return Schema::connection($this->source)->hasColumn($table, 'order_id') ? 'order_id' : 'id';
    }

    protected function convertPurchases(): void
    {
        $numberColumn = $this->invoiceNumberColumn('buys');

        $invoices = $this->sourceQuery('buys')->map(fn ($row) => [
            'id' => (int) $row->id,
            'invoice_number' => LegacyInvoiceNumberGuard::value($row->{$numberColumn}, "buys.{$numberColumn}"),
            'invoice_date' => $row->order_date,
            'supplier_id' => $row->supplier_id,
            'payment_method_id' => (int) $row->price_type_id,
            'warehouse_id' => (int) $row->place_id,
            'lines_subtotal' => $row->tot ?? 0,
            'amount_paid' => $row->pay ?? 0,
            'balance' => $row->baky ?? 0,
            'notes' => $row->notes,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ]);

        $this->insertWithIdentity('purchase_invoices', $invoices->all());
        $invoiceIds = $invoices->pluck('id')->flip();

        $buyLinesByReturn = $this->sourceQuery('buy_trans')
            ->filter(fn ($row) => filled($row->tar_buy_id ?? null) && (int) $row->tar_buy_id !== 0)
            ->keyBy('tar_buy_id');

        $lines = $this->sourceQuery('buy_trans')
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'purchase_invoice_id' => (int) $row->buy_id,
                'item_id' => (int) $row->item_id,
                'barcode' => $row->barcode_id,
                'qty_primary' => $row->q1 ?? 0,
                'qty_secondary' => $row->q2 ?? 0,
                'unit_cost_primary' => $row->price_input ?? 0,
                'line_cost_total' => $row->sub_input ?? 0,
                'remaining_qty_primary' => $row->qs1 ?? 0,
                'remaining_qty_secondary' => $row->qs2 ?? 0,
                'purchase_return_id' => $row->tar_buy_id,
                'expiry_date' => $row->exp_date ?? null,
                'created_by' => $row->user_id,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])
            ->filter(fn (array $row) => $invoiceIds->has($row['purchase_invoice_id']));

        $this->insertWithIdentity('purchase_invoice_lines', $lines->map(function (array $row) {
            $row['purchase_return_id'] = null;

            return $row;
        })->all());

        $lineIds = $lines->pluck('id')->flip();
        $returnIds = $this->sourceQuery('tar_buys')
            ->map(function ($row) use ($buyLinesByReturn, $invoiceIds, $lineIds) {
                if (! $invoiceIds->has((int) $row->buy_id)) {
                    return null;
                }

                $line = $buyLinesByReturn->get($row->id);
                $lineId = $line ? (int) $line->id : null;

                return [
                    'id' => (int) $row->id,
                    'purchase_invoice_id' => (int) $row->buy_id,
                    'purchase_invoice_line_id' => ($lineId !== null && $lineIds->has($lineId)) ? $lineId : null,
                    'item_id' => (int) $row->item_id,
                    'return_date' => $row->tar_date ?? $row->created_at,
                    'qty_primary' => $row->q1 ?? 0,
                    'qty_secondary' => $row->q2 ?? 0,
                    'unit_cost_primary' => $row->p1 ?? 0,
                    'line_total' => $row->sub_tot ?? 0,
                    'notes' => null,
                    'created_by' => $row->user_id ?? null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            })
            ->filter()
            ->values();

        $this->insertWithIdentity('purchase_returns', $returnIds->all());

        $importedReturnIds = $returnIds->pluck('id')->flip();

        foreach ($lines as $line) {
            $returnId = $line['purchase_return_id'] ?? null;

            if (! filled($returnId) || ! $importedReturnIds->has((int) $returnId)) {
                continue;
            }

            DB::connection($this->target)->table('purchase_invoice_lines')
                ->where('id', $line['id'])
                ->update(['purchase_return_id' => (int) $returnId]);
        }
    }

    protected function convertSales(): void
    {
        $numberColumn = $this->invoiceNumberColumn('sells');

        $invoices = $this->sourceQuery('sells')->map(fn ($row) => [
            'id' => (int) $row->id,
            'invoice_number' => LegacyInvoiceNumberGuard::value($row->{$numberColumn}, "sells.{$numberColumn}"),
            'invoice_date' => $row->order_date,
            'customer_id' => $row->customer_id,
            'payment_method_id' => (int) $row->price_type_id,
            'warehouse_id' => (int) $row->place_id,
            'is_retail' => (bool) ((int) ($row->single ?? 1)),
            'lines_subtotal' => $row->tot ?? 0,
            'extra_cost' => $row->cost ?? 0,
            'rate_markup' => $row->rate ?? 0,
            'difference_amount' => $row->differ ?? 0,
            'discount' => $row->ksm ?? 0,
            'grand_total' => $row->total ?? 0,
            'amount_paid' => $row->pay ?? 0,
            'balance' => $row->baky ?? 0,
            'deferred_amount' => $row->pay_after ?? 0,
            'refund_amount' => $row->morajeh ?? 0,
            'unpaid_date' => $row->not_pay_date,
            'notes' => $row->notes,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ]);

        $this->insertWithIdentity('sales_invoices', $invoices->all());
        $invoiceIds = $invoices->pluck('id')->flip();

        $sellLinesByReturn = $this->sourceQuery('sell_trans')
            ->filter(fn ($row) => filled($row->tar_sell_id ?? null) && (int) $row->tar_sell_id !== 0)
            ->keyBy('tar_sell_id');

        $lines = $this->sourceQuery('sell_trans')
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'sales_invoice_id' => (int) $row->sell_id,
                'item_id' => (int) $row->item_id,
                'barcode' => $row->barcode_id,
                'qty_primary' => $row->q1 ?? 0,
                'qty_secondary' => $row->q2 ?? 0,
                'unit_price_primary' => $row->price1 ?? 0,
                'unit_price_secondary' => $row->price2 ?? 0,
                'line_total' => $row->sub_tot ?? 0,
                'profit' => $row->profit ?? 0,
                'sales_return_id' => $row->tar_sell_id,
                'created_by' => $row->user_id,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])
            ->filter(fn (array $row) => $invoiceIds->has($row['sales_invoice_id']));

        $this->insertWithIdentity('sales_invoice_lines', $lines->map(function (array $row) {
            $row['sales_return_id'] = null;

            return $row;
        })->all());

        $lineIds = $lines->pluck('id')->flip();
        $sourceReturns = $this->sourceQuery('tar_sells');
        $returns = $sourceReturns
            ->map(function ($row) use ($sellLinesByReturn, $invoiceIds, $lineIds) {
                if (! $invoiceIds->has((int) $row->sell_id)) {
                    return null;
                }

                $line = $sellLinesByReturn->get($row->id);
                $lineId = $line ? (int) $line->id : null;

                return [
                    'id' => (int) $row->id,
                    'sales_invoice_id' => (int) $row->sell_id,
                    'sales_invoice_line_id' => ($lineId !== null && $lineIds->has($lineId)) ? $lineId : null,
                    'item_id' => (int) $row->item_id,
                    'return_date' => $row->tar_date ?? $row->created_at,
                    'qty_primary' => $row->q1 ?? 0,
                    'qty_secondary' => $row->q2 ?? 0,
                    'unit_price_primary' => $row->p1 ?? 0,
                    'line_total' => $row->sub_tot ?? 0,
                    'notes' => null,
                    'created_by' => $row->user_id ?? null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            })
            ->filter()
            ->values();

        $skippedReturns = $sourceReturns->count() - $returns->count();

        if ($skippedReturns > 0) {
            $this->log("Skipped {$skippedReturns} sales return(s) with missing sales invoices.");
        }

        $this->insertWithIdentity('sales_returns', $returns->all());

        $importedReturnIds = $returns->pluck('id')->flip();

        foreach ($lines as $line) {
            $returnId = $line['sales_return_id'] ?? null;

            if (! filled($returnId) || ! $importedReturnIds->has((int) $returnId)) {
                continue;
            }

            DB::connection($this->target)->table('sales_invoice_lines')
                ->where('id', $line['id'])
                ->update(['sales_return_id' => (int) $returnId]);
        }
    }

    protected function convertFifo(): void
    {
        $this->insertWithIdentity('fifo_allocations', $this->sourceQuery('buy_sells')->map(fn ($row) => [
            'id' => (int) $row->id,
            'purchase_invoice_id' => (int) $row->buy_id,
            'sales_invoice_id' => (int) $row->sell_id,
            'sales_invoice_line_id' => (int) $row->sell_tran_id,
            'item_id' => (int) $row->item_id,
            'qty_primary' => $row->q1 ?? 0,
            'qty_secondary' => $row->q2 ?? 0,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());
    }

    protected function convertPayments(): void
    {
        $this->insertWithIdentity('customer_receipts', $this->sourceQuery('receipts')->map(fn ($row) => [
            'id' => (int) $row->id,
            'receipt_date' => $row->receipt_date,
            'customer_id' => (int) $row->customer_id,
            'sales_invoice_id' => $row->sell_id,
            'payment_method_id' => (int) $row->price_type_id,
            'transaction_kind' => (int) $row->rec_who,
            'flow_direction' => (int) ($row->imp_exp ?? 1),
            'amount' => $row->val ?? 0,
            'notes' => $row->notes,
            'sequence_no' => $row->index ?? null,
            'cash_box_id' => $row->kazena_id,
            'bank_account_id' => $row->acc_id,
            'warehouse_id' => $row->place_id,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('supplier_payments', $this->sourceQuery('recsupps')->map(fn ($row) => [
            'id' => (int) $row->id,
            'payment_date' => $row->receipt_date,
            'supplier_id' => (int) $row->supplier_id,
            'purchase_invoice_id' => $row->buy_id,
            'payment_method_id' => (int) $row->price_type_id,
            'transaction_kind' => (int) $row->rec_who,
            'flow_direction' => (int) ($row->imp_exp ?? 1),
            'amount' => $row->val ?? 0,
            'notes' => $row->notes,
            'sequence_no' => $row->index ?? null,
            'cash_box_id' => $row->kazena_id,
            'bank_account_id' => $row->acc_id,
            'warehouse_id' => $row->place_id,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('fund_transfers', $this->sourceQuery('money')->map(fn ($row) => [
            'id' => (int) $row->id,
            'transfer_date' => $row->tran_date,
            'transfer_kind' => (int) $row->rec_who,
            'from_cash_box_id' => $row->kazena_id,
            'to_cash_box_id' => $row->kazena2_id,
            'from_bank_account_id' => $row->acc_id,
            'to_bank_account_id' => $row->acc2_id,
            'payment_method_id' => $row->price_type_id,
            'amount' => $row->amount ?? 0,
            'notes' => $row->notes,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());
    }

    protected function convertInstallments(): void
    {
        $this->insertWithIdentity('payroll_banks', $this->sourceQuery('tajs')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->TajName,
            'account_number' => $row->TajAcc,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_banks', $this->sourceQuery('banks')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->BankName,
            'payroll_bank_id' => $row->taj_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('workplaces', $this->sourceQuery('jobs')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertRows('installment_contracts', $this->sourceQuery('mains')->map(fn ($row) => [
            'id' => (int) $row->id,
            'customer_id' => (int) $row->customer_id,
            'installment_bank_id' => $row->bank_id,
            'workplace_id' => $row->job_id,
            'payroll_bank_id' => $row->taj_id,
            'bank_account_number' => $row->acc,
            'contract_start' => $row->sul_begin,
            'contract_end' => $row->sul_end,
            'contract_total' => $row->sul ?? 0,
            'installment_count' => (int) ($row->kst_count ?? 0),
            'installment_amount' => $row->kst ?? 0,
            'total_paid' => $row->pay ?? 0,
            'balance' => $row->raseed ?? 0,
            'sales_invoice_id' => $row->sell_id,
            'previous_contract_id' => filled($row->last_cont ?? null) && (int) $row->last_cont > 0 ? (int) $row->last_cont : null,
            'merged_amount' => 0,
            'cheques_in' => (int) ($row->chk_in ?? 0),
            'cheques_out' => (int) ($row->chk_out ?? 0),
            'last_deduction_month' => $row->LastKsm,
            'next_installment_date' => $row->NextKst,
            'late_amount' => $row->Late ?? 0,
            'installments_remaining' => (int) ($row->kst_baky ?? 0),
            'surplus_count' => (int) ($row->over_count ?? 0),
            'surplus_amount' => $row->over_kst ?? 0,
            'suspended_count' => (int) ($row->tar_count ?? 0),
            'suspended_amount' => $row->tar_kst ?? 0,
            'notes' => $row->notes,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertRows('installment_contract_archives', $this->sourceQuery('main_arcs')->map(fn ($row) => [
            'id' => (int) $row->id,
            'customer_id' => (int) $row->customer_id,
            'installment_bank_id' => $row->bank_id,
            'workplace_id' => $row->job_id,
            'payroll_bank_id' => $row->taj_id,
            'bank_account_number' => $row->acc,
            'contract_start' => $row->sul_begin,
            'contract_end' => $row->sul_end,
            'contract_total' => $row->sul ?? 0,
            'installment_count' => (int) ($row->kst_count ?? 0),
            'installment_amount' => $row->kst ?? 0,
            'total_paid' => $row->pay ?? 0,
            'balance' => $row->raseed ?? 0,
            'sales_invoice_id' => $row->sell_id,
            'previous_contract_id' => filled($row->last_cont ?? null) && (int) $row->last_cont > 0 ? (int) $row->last_cont : null,
            'merged_amount' => 0,
            'cheques_in' => (int) ($row->chk_in ?? 0),
            'cheques_out' => (int) ($row->chk_out ?? 0),
            'archived_at' => $row->updated_at,
            'notes' => $row->notes,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_deductions', $this->sourceQuery('trans')->map(fn ($row) => [
            'id' => (int) $row->id,
            'installment_contract_id' => (int) $row->main_id,
            'sequence' => (int) ($row->ser ?? 0),
            'deducted_amount' => $row->ksm ?? 0,
            'deduction_date' => $row->ksm_date,
            'installment_due_date' => $row->kst_date,
            'deduction_type_id' => (int) ($row->ksm_type_id ?? 0),
            'notes' => $row->ksm_notes,
            'batch_id' => $row->haf_id,
            'surplus_id' => $row->over_id,
            'remaining_balance' => $row->baky ?? 0,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_deduction_archives', $this->sourceQuery('trans_arcs')->map(fn ($row) => [
            'id' => (int) $row->id,
            'installment_contract_id' => (int) $row->main_id,
            'sequence' => (int) ($row->ser ?? 0),
            'deducted_amount' => $row->ksm ?? 0,
            'deduction_date' => $row->ksm_date,
            'installment_due_date' => $row->kst_date,
            'deduction_type_id' => (int) ($row->ksm_type_id ?? 0),
            'notes' => $row->ksm_notes,
            'batch_id' => $row->haf_id,
            'remaining_balance' => $row->baky ?? 0,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_surplus', $this->sourceQuery('overksts')->map(fn ($row) => [
            'id' => (int) $row->id,
            'contractable_type' => $this->mapMorphType($row->overkstable_type),
            'contractable_id' => (int) $row->overkstable_id,
            'surplus_date' => $row->over_date,
            'amount' => $row->kst ?? 0,
            'status' => (int) ($row->status ?? 0),
            'suspended_id' => $row->tar_id,
            'batch_id' => $row->haf_id,
            'deduction_id' => $row->tran_id,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_surplus_archives', $this->sourceQuery('overkst_arcs')->map(fn ($row) => [
            'id' => (int) $row->id,
            'installment_contract_id' => (int) $row->main_id,
            'surplus_date' => $row->over_date,
            'amount' => $row->kst ?? 0,
            'status' => (int) ($row->status ?? 0),
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_stops', $this->sourceQuery('stops')->map(fn ($row) => [
            'id' => (int) $row->id,
            'installment_contract_id' => (int) $row->main_id,
            'stop_date' => $row->stop_date,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_stops_without_contract', $this->sourceQuery('StopsWithoutMains')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'payroll_bank_id' => $row->taj_id ?? null,
            'account_number' => $row->acc,
            'stop_date' => $row->stop_date,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_cheques', $this->sourceQuery('chks')->map(fn ($row) => [
            'id' => (int) $row->id,
            'installment_contract_id' => (int) $row->main_id,
            'cheque_count' => (int) ($row->chks_count ?? 0),
            'cheque_date' => $row->date,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('installment_suspended', $this->sourceQuery('tarksts')->map(function ($row) {
            $contractableType = $this->mapMorphType($row->tarkstable_type);
            $contractableId = (int) $row->tarkstable_id;
            $contractId = filled($row->main_id ?? null)
                ? (int) $row->main_id
                : match ($contractableType) {
                    'installment_contract' => $contractableId,
                    default => null,
                };

            return [
                'id' => (int) $row->id,
                'contractable_type' => $contractableType,
                'contractable_id' => $contractableId,
                'installment_contract_id' => $contractId,
                'suspended_date' => $row->tar_date ?? null,
                'amount' => $row->kst ?? 0,
                'status' => (int) ($row->tar_type ?? 0),
                'batch_id' => $row->haf_id,
                'created_by' => $row->user_id,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        })->all());

        $this->insertWithIdentity('deduction_batches', $this->sourceQuery('hafithas')->map(fn ($row) => [
            'id' => (int) $row->id,
            'payroll_bank_id' => $row->taj_id,
            'installment_bank_id' => null,
            'status' => (int) ($row->status ?? 0),
            'batch_date' => $row->from_date ?? null,
            'from_date' => $row->from_date ?? null,
            'to_date' => $row->to_date ?? null,
            'total_amount' => $row->tot ?? 0,
            'posted_normal_amount' => $row->morahel ?? 0,
            'posted_archive_amount' => $row->over_kst_arc ?? 0,
            'posted_surplus_amount' => $row->over_kst ?? 0,
            'posted_partial_amount' => $row->half ?? 0,
            'wrong_amount' => $row->wrong_kst ?? 0,
            'notes' => null,
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('deduction_batch_lines', $this->sourceQuery('hafitha_trans')->map(fn ($row) => [
            'id' => (int) $row->id,
            'deduction_batch_id' => (int) $row->hafitha_id,
            'contractable_type' => $this->mapMorphType($row->hafithaable_type),
            'contractable_id' => (int) $row->hafithaable_id,
            'account_number' => $row->acc,
            'amount' => $row->ksm ?? 0,
            'deduction_date' => $row->ksm_date,
            'notes' => $row->ksm_notes,
            'entry_type' => (int) ($row->haf_kst_type ?? 1),
            'posted_type' => (int) ($row->haf_kst_type ?? 1),
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('wrong_deductions', $this->sourceQuery('wrongksts')->map(fn ($row) => [
            'id' => (int) $row->id,
            'payroll_bank_id' => $row->taj_id,
            'account_number' => $row->acc,
            'name' => $row->name,
            'amount' => $row->kst ?? 0,
            'deduction_date' => $row->wrong_date ?? null,
            'batch_id' => filled($row->haf_id ?? null) ? (int) $row->haf_id : null,
            'status' => (int) ($row->status ?? 0),
            'created_by' => $row->user_id,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->convertWrongDeductionAccounts();
        $this->convertBankExcelImportSettings();
        $this->fillMergedContractAmounts();
    }

    protected function fillMergedContractAmounts(): void
    {
        try {
            $stats = (new MergedContractAmountConverter)->convert($this->target, $this->source);
            $this->log("Merged contract amounts: {$stats['with_amount']} with a value, {$stats['linked']} linked.");
        } catch (RuntimeException $exception) {
            $this->log($exception->getMessage());
        }
    }

    protected function convertBankExcelImportSettings(): void
    {
        try {
            (new ExcelImportSettingsConverter($this->target, $this->source))->convert();
        } catch (RuntimeException $exception) {
            $this->log($exception->getMessage());
        }

        try {
            (new DeductionImportDateRangesConverter($this->source, $this->target))->convert();
        } catch (RuntimeException $exception) {
            $this->log($exception->getMessage());
        }
    }

    protected function convertSystemOperationLogs(): void
    {
        try {
            (new SystemOperationLogsConverter($this->source, $this->target))->convert();
        } catch (RuntimeException $exception) {
            $this->log($exception->getMessage());
        }
    }

    protected function convertWrongDeductionAccounts(): void
    {
        if ($this->sourceTableExists('wrong_names')) {
            $this->insertWithIdentity('wrong_deduction_accounts', $this->sourceQuery('wrong_names')->map(fn ($row) => [
                'id' => (int) $row->id,
                'payroll_bank_id' => $row->taj_id,
                'installment_bank_id' => null,
                'account_number' => $row->acc,
                'name' => $row->name,
                'created_by' => $row->user_id,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])->all());

            return;
        }

        $rows = DB::connection($this->target)
            ->table('wrong_deductions')
            ->whereNotNull('account_number')
            ->where('account_number', '!=', '')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('id')
            ->get(['payroll_bank_id', 'account_number', 'name', 'created_by']);

        $payload = [];
        $seen = [];

        foreach ($rows as $row) {
            $key = ($row->payroll_bank_id ?? 0).'|'.$row->account_number;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $payload[] = [
                'payroll_bank_id' => $row->payroll_bank_id,
                'installment_bank_id' => null,
                'account_number' => $row->account_number,
                'name' => $row->name,
                'created_by' => $row->created_by,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($payload !== []) {
            DB::connection($this->target)->table('wrong_deduction_accounts')->insert($payload);
        }
    }

    protected function sourceTableExists(string $table): bool
    {
        try {
            return DB::connection($this->source)->table($table)->limit(1)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    protected function mapMorphType(?string $type): string
    {
        return match ($type) {
            'App\Models\Main' => 'installment_contract',
            'App\Models\Main_arc' => 'installment_contract_archive',
            'App\Models\Wrongkst' => 'wrong_deduction',
            'App\Models\Overkst' => 'installment_surplus',
            default => (string) $type,
        };
    }

    protected function mapSimple(string $table): array
    {
        return $this->sourceQuery($table)->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function itemBarcodeRows(): array
    {
        $itemIds = array_fill_keys(
            $this->sourceQuery('items')->map(fn ($row) => (int) $row->id)->all(),
            true,
        );
        $idIsBarcode = in_array($this->sourceColumnType('barcodes', 'id'), ['nvarchar', 'varchar', 'nchar', 'char'], true);
        $rows = [];
        $seenIds = [];
        $seenBarcodes = [];
        $nextId = 1;
        $skipped = 0;

        foreach ($this->sourceQuery('barcodes') as $row) {
            $itemId = (int) $row->item_id;

            if (! isset($itemIds[$itemId])) {
                $skipped++;

                continue;
            }

            if ($idIsBarcode) {
                $barcode = trim((string) $row->id);

                if ($barcode === '' || isset($seenBarcodes[$barcode])) {
                    $skipped++;

                    continue;
                }

                $seenBarcodes[$barcode] = true;
                $rows[] = [
                    'id' => $nextId++,
                    'item_id' => $itemId,
                    'barcode' => mb_substr($barcode, 0, 255),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];

                continue;
            }

            $id = (int) $row->id;

            if ($id <= 0 || isset($seenIds[$id])) {
                $skipped++;

                continue;
            }

            $item = DB::connection($this->source)->table('items')->where('id', $itemId)->first();
            $barcode = trim((string) ($item->barcode ?? $itemId));

            if ($barcode === '' || isset($seenBarcodes[$barcode])) {
                $skipped++;

                continue;
            }

            $seenIds[$id] = true;
            $seenBarcodes[$barcode] = true;
            $rows[] = [
                'id' => $id,
                'item_id' => $itemId,
                'barcode' => mb_substr($barcode, 0, 255),
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        }

        if ($skipped > 0) {
            $this->log("Skipped {$skipped} item barcode row(s).");
        }

        return $rows;
    }

    protected function sourceColumnType(string $table, string $column): string
    {
        $row = DB::connection($this->source)->selectOne(
            'SELECT t.name AS type_name
             FROM sys.columns c
             JOIN sys.types t ON c.user_type_id = t.user_type_id
             WHERE c.object_id = OBJECT_ID(?) AND c.name = ?',
            [$table, $column],
        );

        return strtolower((string) ($row->type_name ?? ''));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function uniqueItemPrices(array $rows): array
    {
        $unique = [];

        foreach ($rows as $row) {
            $unique[$row['item_id'].'|'.$row['payment_method_id'].'|'.$row['price_kind']] = $row;
        }

        return array_values($unique);
    }

    protected function sourceQuery(string $table): Collection
    {
        return DB::connection($this->source)->table($table)->orderBy('id')->get();
    }

    protected function insertRows(string $table, array $rows): void
    {
        foreach ($rows as $row) {
            DB::connection($this->target)->table($table)->insert($row);
        }
    }

    protected function insertWithIdentity(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $connection = DB::connection($this->target);

        foreach (array_chunk($rows, 100) as $chunk) {
            $connection->unprepared("SET IDENTITY_INSERT [{$table}] ON");

            try {
                foreach ($chunk as $row) {
                    $connection->table($table)->insert($row);
                }
            } finally {
                $connection->unprepared("SET IDENTITY_INSERT [{$table}] OFF");
            }
        }
    }

    protected function convertFinance(): void
    {
        $this->clearFinanceTarget();

        $this->insertWithIdentity('expense_types', $this->sourceQuery('masr_types')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('expenses', $this->sourceQuery('masrofats')->map(fn ($row) => [
            'id' => (int) $row->id,
            'expense_type_id' => (int) $row->masr_type_id,
            'payment_method' => (int) ($row->pay_type ?? 1),
            'bank_account_id' => $row->acc_id,
            'cash_box_id' => $row->kazena_id,
            'warehouse_id' => $row->place_id,
            'expense_date' => $row->masr_date,
            'amount' => $row->val ?? 0,
            'notes' => $row->notes,
            'created_by' => $row->user_id ?? null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('salary_profiles', $this->sourceQuery('salaries')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'salary_amount' => $row->sal ?? 0,
            'warehouse_id' => $row->place_id,
            'is_active' => (bool) ($row->status ?? true),
            'balance' => $row->raseed ?? 0,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('salary_transactions', $this->sourceQuery('salarytrans')->map(fn ($row) => [
            'id' => (int) $row->id,
            'salary_profile_id' => (int) $row->salary_id,
            'transaction_date' => $row->tran_date,
            'transaction_type' => $row->tran_type,
            'amount' => $row->val ?? 0,
            'period_month' => $row->month ?? '0',
            'bank_account_id' => $row->acc_id,
            'cash_box_id' => $row->kazena_id,
            'notes' => $row->notes,
            'created_by' => $row->user_id ?? null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('rent_profiles', $this->sourceQuery('rents')->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'rent_amount' => $row->amount ?? 0,
            'warehouse_id' => $row->place_id,
            'is_active' => (bool) ($row->status ?? true),
            'balance' => $row->raseed ?? 0,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());

        $this->insertWithIdentity('rent_transactions', $this->sourceQuery('renttrans')->map(fn ($row) => [
            'id' => (int) $row->id,
            'rent_profile_id' => (int) $row->rent_id,
            'transaction_date' => $row->tran_date,
            'transaction_type' => $row->tran_type,
            'amount' => $row->val ?? 0,
            'period_month' => $row->month ?? '0',
            'bank_account_id' => $row->acc_id,
            'cash_box_id' => $row->kazena_id,
            'notes' => $row->notes,
            'created_by' => $row->user_id ?? null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all());
    }

    protected function clearFinanceTarget(): void
    {
        $this->log('Clearing finance tables on target...');

        $tables = [
            'rent_transactions',
            'salary_transactions',
            'expenses',
            'rent_profiles',
            'salary_profiles',
            'expense_types',
        ];

        DB::connection($this->target)->statement('EXEC sp_MSforeachtable "ALTER TABLE ? NOCHECK CONSTRAINT ALL"');

        foreach ($tables as $table) {
            if (Schema::connection($this->target)->hasTable($table)) {
                DB::connection($this->target)->table($table)->delete();
            }
        }

        DB::connection($this->target)->statement('EXEC sp_MSforeachtable "ALTER TABLE ? WITH CHECK CHECK CONSTRAINT ALL"');
    }

    protected function disableForeignKeys(): void
    {
        DB::connection($this->target)->statement('EXEC sp_MSforeachtable "ALTER TABLE ? NOCHECK CONSTRAINT ALL"');
    }

    protected function enableForeignKeys(): void
    {
        DB::connection($this->target)->statement('EXEC sp_MSforeachtable "ALTER TABLE ? WITH NOCHECK CHECK CONSTRAINT ALL"');
    }

    protected function log(string $message): void
    {
        if (app()->runningInConsole()) {
            echo $message.PHP_EOL;
        }
    }
}
