<?php

namespace App\Services\Conversion;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Fills previous_contract_id and merged_amount on contracts already converted
 * into the new schema. Legacy INS stores the previous contract in main.last_order
 * (and MainArc.last_order). Legacy ERP stores it in mains.last_cont (and main_arcs.last_cont).
 * The merged amount is contract_total minus the invoice remainder, and only when
 * that previous contract exists in the archive and the remainder is smaller.
 */
class MergedContractAmountConverter
{
    /**
     * @return array{linked: int, with_amount: int, missing_target: int}
     */
    public function convert(string $target, string $source, bool $dryRun = false): array
    {
        $this->assertTarget($target);
        $spec = $this->legacySpec($source);

        $archiveIds = DB::connection($target)
            ->table('installment_contract_archives')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $archivedContracts = $this->archivedContractNumbers($source, $spec, $archiveIds);

        $stats = ['linked' => 0, 'with_amount' => 0, 'missing_target' => 0];

        $this->apply(
            $target,
            $source,
            'installment_contracts',
            $spec['active_table'],
            $spec['id'],
            $spec['previous'],
            $archivedContracts,
            $dryRun,
            $stats,
            false,
        );

        if ($spec['archive_table'] !== null) {
            $this->apply(
                $target,
                $source,
                'installment_contract_archives',
                $spec['archive_table'],
                $spec['archive_id'],
                $spec['previous'],
                $archivedContracts,
                $dryRun,
                $stats,
                true,
            );
        }

        return $stats;
    }

    /**
     * @param  Collection<int, true>  $archivedContracts
     * @param  array{linked: int, with_amount: int, missing_target: int}  $stats
     */
    protected function apply(
        string $target,
        string $source,
        string $targetTable,
        string $legacyTable,
        string $idColumn,
        string $previousColumn,
        Collection $archivedContracts,
        bool $dryRun,
        array &$stats,
        bool $targetMayUseOffset,
    ): void {
        $select = [$idColumn, $previousColumn];
        $schema = Schema::connection($source);

        if ($targetMayUseOffset && $idColumn !== 'id' && $schema->hasColumn($legacyTable, 'id')) {
            $select[] = 'id';
        }

        if ($targetMayUseOffset && $idColumn !== 'order_no' && $schema->hasColumn($legacyTable, 'order_no')) {
            $select[] = 'order_no';
        }

        DB::connection($source)
            ->table($legacyTable)
            ->where($previousColumn, '>', 0)
            ->select($select)
            ->orderBy($idColumn)
            ->chunk(400, function ($rows) use ($target, $targetTable, $idColumn, $previousColumn, $archivedContracts, $dryRun, &$stats, $targetMayUseOffset): void {
                $ids = $rows->map(fn ($row) => (int) $row->{$idColumn})->filter(fn (int $id) => $id > 0)->unique()->values();

                if ($targetMayUseOffset) {
                    $ids = $ids
                        ->merge($ids->map(fn (int $id) => InsMainArc::ID_OFFSET + $id))
                        ->merge($rows->map(fn ($row) => isset($row->id) ? (int) $row->id : 0))
                        ->merge($rows->map(fn ($row) => filled($row->order_no ?? null) ? InsMainArc::ID_OFFSET + (int) $row->order_no : 0))
                        ->filter(fn (int $id) => $id > 0)
                        ->unique()
                        ->values();
                }

                if ($ids->isEmpty()) {
                    return;
                }

                $targets = DB::connection($target)
                    ->table($targetTable)
                    ->whereIn('id', $ids->all())
                    ->get(['id', 'contract_total', 'sales_invoice_id'])
                    ->keyBy(fn ($row) => (int) $row->id);

                $invoiceIds = $targets
                    ->pluck('sales_invoice_id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();

                $invoices = $invoiceIds->isEmpty()
                    ? collect()
                    : DB::connection($target)
                        ->table('sales_invoices')
                        ->whereIn('id', $invoiceIds->all())
                        ->get(['id', 'balance', 'grand_total', 'amount_paid'])
                        ->keyBy(fn ($invoice) => (int) $invoice->id);

                foreach ($rows as $row) {
                    $legacyId = (int) $row->{$idColumn};
                    $previousId = (int) $row->{$previousColumn};

                    if ($legacyId <= 0 || $previousId <= 0) {
                        continue;
                    }

                    $targetId = $targetMayUseOffset
                        ? $this->resolveArchiveTargetId(
                            $targets,
                            $legacyId,
                            isset($row->id) ? (int) $row->id : null,
                            filled($row->order_no ?? null) ? (int) $row->order_no : null,
                        )
                        : ($targets->has($legacyId) ? $legacyId : null);

                    $writeTable = $targetTable;
                    $targetRow = $targetId !== null ? $targets->get($targetId) : null;

                    if ($targetRow === null) {
                        $fallback = $this->fallbackTarget($target, $targetTable, $row, $idColumn);

                        if ($fallback === null) {
                            $stats['missing_target']++;

                            continue;
                        }

                        $targetId = (int) $fallback->id;
                        $targetRow = $fallback;
                        $writeTable = $targetTable === 'installment_contracts'
                            ? 'installment_contract_archives'
                            : 'installment_contracts';
                    }

                    $invoiceId = (int) ($targetRow->sales_invoice_id ?? 0);

                    if ($invoiceId > 0 && ! $invoices->has($invoiceId)) {
                        $invoice = DB::connection($target)
                            ->table('sales_invoices')
                            ->where('id', $invoiceId)
                            ->first(['id', 'balance', 'grand_total', 'amount_paid']);

                        if ($invoice) {
                            $invoices->put($invoiceId, $invoice);
                        }
                    }
                    $amount = $this->mergedAmount($targetRow, $invoices, $archivedContracts, $previousId);

                    $stats['linked']++;

                    if ($amount > 0) {
                        $stats['with_amount']++;
                    }

                    if ($dryRun) {
                        continue;
                    }

                    DB::connection($target)->table($writeTable)->where('id', $targetId)->update([
                        'previous_contract_id' => $previousId,
                        'merged_amount' => $amount,
                    ]);
                }
            });
    }

    /**
     * @param  Collection<int, object>  $targets
     */
    protected function fallbackTarget(string $target, string $targetTable, object $row, string $idColumn): ?object
    {
        $legacyId = (int) $row->{$idColumn};
        $candidates = array_values(array_unique(array_filter([
            $legacyId,
            isset($row->id) ? (int) $row->id : 0,
            $legacyId > 0 ? InsMainArc::ID_OFFSET + $legacyId : 0,
            filled($row->order_no ?? null) ? InsMainArc::ID_OFFSET + (int) $row->order_no : 0,
        ])));

        if ($candidates === []) {
            return null;
        }

        $other = $targetTable === 'installment_contracts'
            ? 'installment_contract_archives'
            : 'installment_contracts';

        return DB::connection($target)
            ->table($other)
            ->whereIn('id', $candidates)
            ->first(['id', 'contract_total', 'sales_invoice_id']);
    }

    protected function resolveArchiveTargetId(Collection $targets, int $contractNo, ?int $surrogateId, ?int $orderNo): ?int
    {
        $candidates = [$contractNo, $surrogateId ?? 0];

        if ($contractNo > 0) {
            $candidates[] = InsMainArc::ID_OFFSET + $contractNo;
        }

        if ($orderNo) {
            $candidates[] = InsMainArc::ID_OFFSET + $orderNo;
        }

        foreach ($candidates as $candidate) {
            if ($candidate > 0 && $targets->has($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, object>  $invoices
     * @param  Collection<int, true>  $archivedContracts
     */
    protected function mergedAmount(object $contract, Collection $invoices, Collection $archivedContracts, int $previousId): float
    {
        if (! $archivedContracts->has($previousId) || ! $contract->sales_invoice_id) {
            return 0;
        }

        $invoice = $invoices->get((int) $contract->sales_invoice_id);

        if (! $invoice) {
            return 0;
        }

        $total = (float) $contract->contract_total;
        $balance = (float) $invoice->balance;
        $remainder = $balance > 0
            ? $balance
            : max((float) $invoice->grand_total - (float) $invoice->amount_paid, 0);

        if ($remainder >= $total) {
            return 0;
        }

        return round($total - $remainder, 3);
    }

    /**
     * Contract numbers that exist in the new archive, including rows still stored
     * under the legacy surrogate id or the collision offset.
     *
     * @param  array{archive_table: ?string, previous: string}  $spec
     * @param  Collection<int, int>  $archiveIds
     * @return Collection<int, true>
     */
    protected function archivedContractNumbers(string $source, array $spec, Collection $archiveIds): Collection
    {
        if ($spec['previous'] === 'last_cont' || $spec['archive_table'] === null) {
            return $archiveIds->map(fn (): bool => true);
        }

        $schema = Schema::connection($source);
        $table = $spec['archive_table'];
        $select = [];

        foreach (['no', 'id', 'order_no'] as $column) {
            if ($schema->hasColumn($table, $column)) {
                $select[] = $column;
            }
        }

        if ($select === []) {
            return $archiveIds->map(fn (): bool => true);
        }

        $numbers = [];

        foreach (DB::connection($source)->table($table)->select($select)->cursor() as $row) {
            $no = (int) ($row->no ?? 0);
            $surrogate = (int) ($row->id ?? 0);
            $orderNo = (int) ($row->order_no ?? 0);
            $candidates = array_filter([
                $no,
                $surrogate,
                $no > 0 ? InsMainArc::ID_OFFSET + $no : 0,
                $orderNo > 0 ? InsMainArc::ID_OFFSET + $orderNo : 0,
            ]);

            $present = false;

            foreach ($candidates as $candidate) {
                if ($archiveIds->has($candidate)) {
                    $present = true;
                    break;
                }
            }

            if (! $present) {
                continue;
            }

            $key = $no > 0 ? $no : $surrogate;

            if ($key > 0) {
                $numbers[$key] = true;
            }
        }

        return collect($numbers);
    }

    protected function assertTarget(string $target): void
    {
        foreach (['installment_contracts', 'installment_contract_archives'] as $table) {
            if (! Schema::connection($target)->hasTable($table)) {
                throw new RuntimeException("[{$target}] لا يحتوي جدول {$table}.");
            }

            if (! Schema::connection($target)->hasColumn($table, 'previous_contract_id')
                || ! Schema::connection($target)->hasColumn($table, 'merged_amount')) {
                throw new RuntimeException("[{$target}] شغّل php artisan migrate أولاً حتى يُضاف عمود القيمة المدمجة.");
            }
        }
    }

    /**
     * @return array{active_table: string, archive_table: ?string, id: string, archive_id: string, previous: string}
     */
    protected function legacySpec(string $source): array
    {
        $schema = Schema::connection($source);

        if ($schema->hasTable('mains') && $schema->hasColumn('mains', 'last_cont')) {
            return [
                'active_table' => 'mains',
                'archive_table' => $schema->hasTable('main_arcs') && $schema->hasColumn('main_arcs', 'last_cont') ? 'main_arcs' : null,
                'id' => 'id',
                'archive_id' => 'id',
                'previous' => 'last_cont',
            ];
        }

        if ($schema->hasTable('main') && $schema->hasColumn('main', 'last_order')) {
            $archive = null;
            $archiveId = 'no';

            if ($schema->hasTable('MainArc') && $schema->hasColumn('MainArc', 'last_order')) {
                $archive = 'MainArc';
                $archiveId = $schema->hasColumn('MainArc', 'no') ? 'no' : 'id';
            }

            return [
                'active_table' => 'main',
                'archive_table' => $archive,
                'id' => 'no',
                'archive_id' => $archiveId,
                'previous' => 'last_order',
            ];
        }

        throw new RuntimeException("[{$source}] ليست قاعدة أقساط (main.last_order) ولا قاعدة ERP (mains.last_cont).");
    }
};
