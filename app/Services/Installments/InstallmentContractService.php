<?php

namespace App\Services\Installments;

use App\Models\InstallmentBank;
use App\Models\InstallmentCancelledContract;
use App\Models\InstallmentContract;
use App\Models\InstallmentContractArchive;
use App\Models\InstallmentDeduction;
use App\Models\InstallmentSurplus;
use App\Models\InstallmentSuspended;
use App\Models\SalesInvoice;
use App\Services\Conversion\InsMainArc;
use App\Services\SystemOperationLogger;
use App\Support\SystemOperationContext;
use App\Support\SystemOperationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstallmentContractService
{
    public function __construct(
        protected InstallmentContractMetricsService $metrics,
    ) {}

    public static function nextContractId(): int
    {
        return max(
            self::maxOperationalContractId(InstallmentContract::query()),
            self::maxOperationalContractId(InstallmentContractArchive::query()),
            self::maxOperationalContractId(InstallmentCancelledContract::query()),
        ) + 1;
    }

    /**
     * Archive rows converted from legacy MainArc may use ID_OFFSET + order_no.
     * Those ids must not advance the live contract sequence.
     */
    protected static function maxOperationalContractId(Builder $query): int
    {
        return (int) ($query->where('id', '<', InsMainArc::ID_OFFSET)->max('id') ?? 0);
    }

    public static function eligibleSalesInvoicesQuery()
    {
        return static::constrainEligibleSalesInvoices(SalesInvoice::query());
    }

    public static function eligibleMergeSalesInvoicesQuery()
    {
        return static::constrainToCustomersWithActiveContract(
            static::eligibleSalesInvoicesQuery(),
        );
    }

    public static function eligibleSalesInvoicesQueryForEdit(int $currentInvoiceId)
    {
        return static::constrainEligibleSalesInvoices(SalesInvoice::query(), $currentInvoiceId);
    }

    protected static function constrainToCustomersWithActiveContract(Builder $query): Builder
    {
        return $query->whereIn(
            'customer_id',
            InstallmentContract::query()->select('customer_id'),
        );
    }

    public static function constrainEligibleSalesInvoices(Builder $query, ?int $keepInvoiceId = null): Builder
    {
        $query
            ->where('payment_method_id', (int) config('erp.payment_method_codes.installment'))
            ->with('customer')
            ->reorder()
            ->orderByDesc($query->getModel()->getQualifiedKeyName());

        if ($keepInvoiceId) {
            $query->where(function (Builder $inner) use ($keepInvoiceId): void {
                $inner->where(function (Builder $eligible): void {
                    static::withoutLinkedContract($eligible);
                })->orWhere($inner->getModel()->getQualifiedKeyName(), $keepInvoiceId);
            });
        } else {
            static::withoutLinkedContract($query);
        }

        return $query;
    }

    public static function invoiceOptionLabel(SalesInvoice $record, bool $useBalance = false): string
    {
        $amount = $useBalance ? (float) $record->balance : (float) $record->grand_total;

        return sprintf(
            '%s %s %s',
            (string) $record->invoice_number,
            (string) ($record->customer?->name ?? ''),
            number_format($amount, 3, '.', ','),
        );
    }

    public static function invoiceCustomerValueLabel(SalesInvoice $record): string
    {
        return sprintf(
            '%s — %s — %s',
            (string) ($record->customer?->name ?? ''),
            number_format((float) $record->grand_total, 3, '.', ','),
            (string) $record->invoice_number,
        );
    }

    protected static function withoutLinkedContract(Builder $query): Builder
    {
        $invoiceKey = $query->getModel()->getQualifiedKeyName();

        foreach ([InstallmentContract::class, InstallmentContractArchive::class, InstallmentCancelledContract::class] as $contractModel) {
            $query->whereNotIn(
                $invoiceKey,
                $contractModel::query()->whereNotNull('sales_invoice_id')->select('sales_invoice_id'),
            );
        }

        return $query;
    }

    public static function invoiceRemainder(SalesInvoice $invoice): float
    {
        $balance = (float) $invoice->balance;

        if ($balance > 0) {
            return $balance;
        }

        return max((float) $invoice->grand_total - (float) $invoice->amount_paid, 0);
    }

    public static function mergedAmount(InstallmentContract $contract): float
    {
        $merged = round((float) ($contract->merged_amount ?? 0), 3);

        if ($merged > 0 || filled($contract->previous_contract_id)) {
            return max($merged, 0);
        }

        return 0.0;
    }

    public static function linkedContractTotal(
        SalesInvoice $invoice,
        InstallmentContract $contract,
        ?float $invoicePortion = null,
    ): float {
        $portion = $invoicePortion ?? static::invoiceRemainder($invoice);

        return round($portion + static::mergedAmount($contract), 3);
    }

    /**
     * @return array<int, string>
     */
    public static function searchEligibleInvoiceOptions(
        ?string $search,
        ?int $keepInvoiceId = null,
        bool $mergeOnly = false,
        bool $useBalance = false,
        bool $customerValueLabel = false,
    ): array {
        $query = $keepInvoiceId
            ? static::constrainEligibleSalesInvoices(SalesInvoice::query(), $keepInvoiceId)
            : static::eligibleSalesInvoicesQuery();

        if ($mergeOnly) {
            static::constrainToCustomersWithActiveContract($query);
        }

        if (filled($search)) {
            $term = '%'.trim($search).'%';

            $query->where(function (Builder $inner) use ($term): void {
                $inner->where($inner->qualifyColumn('invoice_number'), 'like', $term)
                    ->orWhereHas(
                        'customer',
                        fn (Builder $customer): Builder => $customer->where('name', 'like', $term),
                    );
            });
        }

        return $query
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (SalesInvoice $invoice): array => [
                $invoice->id => $customerValueLabel
                    ? static::invoiceCustomerValueLabel($invoice)
                    : static::invoiceOptionLabel($invoice, useBalance: $useBalance || $mergeOnly),
            ])
            ->all();
    }

    public function create(array $data): InstallmentContract
    {
        $invoice = SalesInvoice::query()->find($data['sales_invoice_id'] ?? null);

        if (! $invoice) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'يجب اختيار فاتورة مبيعات.',
            ]);
        }

        if ((int) $invoice->payment_method_id !== (int) config('erp.payment_method_codes.installment')) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'يجب أن تكون الفاتورة بيع تقسيط.',
            ]);
        }

        if ($invoice->hasInstallmentContract()) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'يوجد عقد مسبق لهذه الفاتورة.',
            ]);
        }

        $contractId = (int) ($data['id'] ?? 0);

        if ($contractId <= 0) {
            throw ValidationException::withMessages([
                'id' => 'رقم العقد غير صالح.',
            ]);
        }

        if (
            InstallmentContract::query()->whereKey($contractId)->exists()
            || InstallmentContractArchive::query()->whereKey($contractId)->exists()
            || InstallmentCancelledContract::query()->whereKey($contractId)->exists()
        ) {
            throw ValidationException::withMessages([
                'id' => 'رقم العقد مستخدم مسبقاً.',
            ]);
        }

        $installmentCount = (int) ($data['installment_count'] ?? 0);

        if ($installmentCount <= 0) {
            throw ValidationException::withMessages([
                'installment_count' => 'عدد الأقساط مطلوب.',
            ]);
        }

        $contractTotal = static::invoiceRemainder($invoice);

        if ($contractTotal <= 0) {
            throw ValidationException::withMessages([
                'contract_total' => 'لا يوجد باقي على الفاتورة.',
            ]);
        }

        $installmentAmount = (float) ($data['installment_amount'] ?? 0);

        if ($installmentAmount <= 0) {
            $installmentAmount = round($contractTotal / $installmentCount, 3);
        }

        $installmentBankId = $data['installment_bank_id'] ?? null;
        $payrollBankId = $data['payroll_bank_id'] ?? null;

        if ($installmentBankId && ! $payrollBankId) {
            $payrollBankId = InstallmentBank::query()
                ->whereKey($installmentBankId)
                ->value('payroll_bank_id');
        }

        $contract = InstallmentContract::query()->create([
            'id' => $contractId,
            'customer_id' => (int) ($data['customer_id'] ?? $invoice->customer_id),
            'installment_bank_id' => $installmentBankId,
            'workplace_id' => $data['workplace_id'] ?? null,
            'payroll_bank_id' => $payrollBankId,
            'bank_account_number' => $data['bank_account_number'] ?? null,
            'contract_start' => $data['contract_start'] ?? now()->toDateString(),
            'contract_end' => InstallmentContractMetricsService::contractEndDate(
                $data['contract_start'] ?? now()->toDateString(),
                $installmentCount,
            ),
            'contract_total' => $contractTotal,
            'installment_count' => $installmentCount,
            'installment_amount' => $installmentAmount,
            'total_paid' => 0,
            'balance' => $contractTotal,
            'sales_invoice_id' => $invoice->id,
            'cheques_in' => (int) ($data['cheques_in'] ?? 0),
            'cheques_out' => 0,
            'next_installment_date' => InstallmentContractMetricsService::initialNextInstallmentDate(
                $data['contract_start'] ?? now()->toDateString()
            ),
            'late_amount' => 0,
            'installments_remaining' => $installmentCount,
            'surplus_count' => 0,
            'surplus_amount' => 0,
            'suspended_count' => 0,
            'suspended_amount' => 0,
            'notes' => $data['notes'] ?? null,
            'created_by' => Auth::id(),
        ]);

        return $contract;
    }

    public function previousCustomerContract(int $customerId): ?InstallmentContract
    {
        return InstallmentContract::query()
            ->where('customer_id', $customerId)
            ->orderBy('contract_start')
            ->first();
    }

    public function activeCustomerContract(int $customerId): ?InstallmentContract
    {
        return InstallmentContract::query()
            ->where('customer_id', $customerId)
            ->orderBy('contract_start')
            ->first();
    }

    public function updateLinked(InstallmentContract $contract, array $data): InstallmentContract
    {
        $invoice = SalesInvoice::query()->find($data['sales_invoice_id'] ?? null);

        if (! $invoice) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'يجب اختيار فاتورة مبيعات.',
            ]);
        }

        if ((int) $invoice->payment_method_id !== (int) config('erp.payment_method_codes.installment')) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'يجب أن تكون الفاتورة بيع تقسيط.',
            ]);
        }

        if (
            (int) $invoice->id !== (int) $contract->sales_invoice_id
            && $invoice->hasInstallmentContract()
        ) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'يوجد عقد مسبق لهذه الفاتورة.',
            ]);
        }

        $contractId = (int) ($data['id'] ?? $contract->id);
        $this->assertContractIdAvailable($contractId, $contract->id);

        $installmentCount = (int) ($data['installment_count'] ?? 0);

        if ($installmentCount <= 0) {
            throw ValidationException::withMessages([
                'installment_count' => 'عدد الأقساط مطلوب.',
            ]);
        }

        $contractTotal = static::linkedContractTotal($invoice, $contract);

        if ($contractTotal <= 0) {
            throw ValidationException::withMessages([
                'contract_total' => 'لا يوجد باقي على الفاتورة.',
            ]);
        }

        $installmentAmount = (float) ($data['installment_amount'] ?? 0);

        if ($installmentAmount <= 0) {
            $installmentAmount = round($contractTotal / $installmentCount, 3);
        }

        [$installmentBankId, $payrollBankId] = $this->resolveBankIds($data);

        $attributes = [
            'customer_id' => (int) ($data['customer_id'] ?? $invoice->customer_id),
            'installment_bank_id' => $installmentBankId,
            'workplace_id' => $data['workplace_id'] ?? null,
            'payroll_bank_id' => $payrollBankId,
            'bank_account_number' => $data['bank_account_number'] ?? null,
            'contract_start' => $data['contract_start'] ?? $contract->contract_start,
            'contract_end' => InstallmentContractMetricsService::contractEndDate(
                $data['contract_start'] ?? $contract->contract_start,
                $installmentCount,
            ),
            'contract_total' => $contractTotal,
            'installment_count' => $installmentCount,
            'installment_amount' => $installmentAmount,
            'sales_invoice_id' => $invoice->id,
            'cheques_in' => (int) ($data['cheques_in'] ?? 0),
            'notes' => $data['notes'] ?? null,
        ];

        if ($contractId !== (int) $contract->id) {
            $attributes['id'] = $contractId;
        }

        $contract->fill($attributes);
        $contract->save();

        SystemOperationLogger::updated(
            SystemOperationType::INSTALLMENT_CONTRACT,
            $contract->id,
            SystemOperationContext::fromContract($contract),
        );

        return $contract->refresh();
    }

    /**
     * Validates sales invoice edit when linked to an active installment contract.
     */
    public function validateSalesInvoiceUpdate(SalesInvoice $invoice, float $grandTotal, float $balance): ?string
    {
        $contract = $invoice->installmentContract;

        if (! $contract) {
            return null;
        }

        $totalPaid = (float) $contract->total_paid;

        if ($grandTotal + 0.0001 < $totalPaid || $balance + 0.0001 < $totalPaid) {
            return 'يجب أن لا يكون اجمالي الفاتورة أصغر من المدفوع في العقد';
        }

        return null;
    }

    /**
     * Sync contract totals after the linked sales invoice is saved.
     */
    public function syncFromSalesInvoice(SalesInvoice $invoice): void
    {
        $contract = $invoice->installmentContract;

        if (! $contract) {
            return;
        }

        $invoice->loadMissing('customer');

        $contract->forceFill([
            'customer_id' => $invoice->customer_id,
            'contract_total' => static::linkedContractTotal($invoice, $contract, (float) $invoice->balance),
        ])->saveQuietly();

        $this->metrics->recalculate($contract->refresh());
    }

    public function createStandalone(array $data): InstallmentContract
    {
        $contractId = (int) ($data['id'] ?? 0);
        $this->assertContractIdAvailable($contractId, 0);

        $installmentCount = (int) ($data['installment_count'] ?? 0);

        if ($installmentCount <= 0) {
            throw ValidationException::withMessages([
                'installment_count' => 'عدد الأقساط مطلوب.',
            ]);
        }

        $invoice = SalesInvoice::query()->find($data['sales_invoice_id'] ?? null);

        if (! $invoice || (int) $invoice->payment_method_id !== (int) config('erp.payment_method_codes.installment') || $invoice->hasInstallmentContract()) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'يجب اختيار فاتورة تقسيط غير مرتبطة بعقد.',
            ]);
        }

        $contractTotal = static::invoiceRemainder($invoice);

        if ($contractTotal <= 0) {
            throw ValidationException::withMessages([
                'contract_total' => 'لا يوجد باقي على الفاتورة.',
            ]);
        }

        $installmentAmount = (float) ($data['installment_amount'] ?? 0);

        if ($installmentAmount <= 0) {
            $installmentAmount = round($contractTotal / $installmentCount, 3);
        }

        [$installmentBankId, $payrollBankId] = $this->resolveBankIds($data);
        $contractStart = $data['contract_start'] ?? now()->toDateString();

        return InstallmentContract::query()->create([
            'id' => $contractId,
            'customer_id' => (int) $invoice->customer_id,
            'sales_invoice_id' => $invoice->id,
            'installment_bank_id' => $installmentBankId,
            'workplace_id' => $data['workplace_id'] ?? null,
            'payroll_bank_id' => $payrollBankId,
            'bank_account_number' => $data['bank_account_number'] ?? null,
            'contract_start' => $contractStart,
            'contract_end' => InstallmentContractMetricsService::contractEndDate($contractStart, $installmentCount),
            'contract_total' => $contractTotal,
            'installment_count' => $installmentCount,
            'installment_amount' => $installmentAmount,
            'total_paid' => 0,
            'balance' => $contractTotal,
            'cheques_in' => (int) ($data['cheques_in'] ?? 0),
            'cheques_out' => 0,
            'next_installment_date' => InstallmentContractMetricsService::initialNextInstallmentDate($contractStart),
            'late_amount' => 0,
            'installments_remaining' => $installmentCount,
            'surplus_count' => 0,
            'surplus_amount' => 0,
            'suspended_count' => 0,
            'suspended_amount' => 0,
            'notes' => $data['notes'] ?? null,
            'created_by' => Auth::id(),
        ]);
    }

    public function updateStandalone(InstallmentContract $contract, array $data): InstallmentContract
    {
        $contractId = (int) ($data['id'] ?? $contract->id);
        $this->assertContractIdAvailable($contractId, $contract->id);

        $installmentCount = (int) ($data['installment_count'] ?? 0);

        if ($installmentCount <= 0) {
            throw ValidationException::withMessages([
                'installment_count' => 'عدد الأقساط مطلوب.',
            ]);
        }

        $contractTotal = (float) ($data['contract_total'] ?? 0);

        if ($contractTotal <= 0) {
            throw ValidationException::withMessages([
                'contract_total' => 'قيمة العقد يجب أن تكون أكبر من صفر.',
            ]);
        }

        $installmentAmount = (float) ($data['installment_amount'] ?? 0);

        if ($installmentAmount <= 0) {
            $installmentAmount = round($contractTotal / $installmentCount, 3);
        }

        [$installmentBankId, $payrollBankId] = $this->resolveBankIds($data);

        $attributes = [
            'customer_id' => (int) ($data['customer_id'] ?? $contract->customer_id),
            'installment_bank_id' => $installmentBankId,
            'workplace_id' => $data['workplace_id'] ?? null,
            'payroll_bank_id' => $payrollBankId,
            'bank_account_number' => $data['bank_account_number'] ?? null,
            'contract_start' => $data['contract_start'] ?? $contract->contract_start,
            'contract_end' => InstallmentContractMetricsService::contractEndDate(
                $data['contract_start'] ?? $contract->contract_start,
                $installmentCount,
            ),
            'contract_total' => $contractTotal,
            'installment_count' => $installmentCount,
            'installment_amount' => $installmentAmount,
            'cheques_in' => (int) ($data['cheques_in'] ?? 0),
            'notes' => $data['notes'] ?? null,
        ];

        if ($contractId !== (int) $contract->id) {
            $attributes['id'] = $contractId;
        }

        $contract->fill($attributes);
        $contract->save();

        SystemOperationLogger::updated(
            SystemOperationType::INSTALLMENT_CONTRACT,
            $contract->id,
            SystemOperationContext::fromContract($contract),
        );

        return $contract->refresh();
    }

    public function cancelAfterContract(InstallmentContract $contract): InstallmentCancelledContract
    {
        return app(InstallmentCancelledContractService::class)->moveFromActive($contract);
    }

    public function cancel(InstallmentContract $contract): void
    {
        $contractId = $contract->id;
        $context = SystemOperationContext::fromContract($contract);

        DB::connection($contract->getConnectionName())->transaction(function () use ($contract): void {
            InstallmentDeduction::query()
                ->where('installment_contract_id', $contract->id)
                ->delete();

            $contract->surpluses()->delete();
            $contract->suspendedEntries()->delete();

            DB::connection($contract->getConnectionName())
                ->table('installment_stops')
                ->where('installment_contract_id', $contract->id)
                ->delete();

            DB::connection($contract->getConnectionName())
                ->table('installment_cheques')
                ->where('installment_contract_id', $contract->id)
                ->delete();

            $contract->delete();
        });

        SystemOperationLogger::cancelled(SystemOperationType::INSTALLMENT_CONTRACT, $contractId, $context);
    }

    protected function assertContractIdAvailable(int $contractId, int|string $currentId): void
    {
        if ($contractId <= 0) {
            throw ValidationException::withMessages([
                'id' => 'رقم العقد غير صالح.',
            ]);
        }

        if ((string) $contractId === (string) $currentId) {
            return;
        }

        if (
            InstallmentContract::query()->whereKey($contractId)->exists()
            || InstallmentContractArchive::query()->whereKey($contractId)->exists()
            || InstallmentCancelledContract::query()->whereKey($contractId)->exists()
        ) {
            throw ValidationException::withMessages([
                'id' => 'رقم العقد مستخدم مسبقاً.',
            ]);
        }
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    protected function resolveBankIds(array $data): array
    {
        $installmentBankId = $data['installment_bank_id'] ?? null;
        $payrollBankId = $data['payroll_bank_id'] ?? null;

        if ($installmentBankId && ! $payrollBankId) {
            $payrollBankId = InstallmentBank::query()
                ->whereKey($installmentBankId)
                ->value('payroll_bank_id');
        }

        return [$installmentBankId, $payrollBankId];
    }
}
