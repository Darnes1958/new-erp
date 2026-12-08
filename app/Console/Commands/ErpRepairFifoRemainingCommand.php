<?php

namespace App\Console\Commands;

use App\Services\Inventory\FifoRemainingRepair;
use Illuminate\Console\Command;
use RuntimeException;

class ErpRepairFifoRemainingCommand extends Command
{
    protected $signature = 'erp:repair-fifo-remaining
        {target : اتصال قاعدة الشركة، مثل Karen_erp}
        {--dry-run : عرض الأثر دون كتابة}';

    protected $description = 'يطابق الكمية المتبقية في فواتير الشراء مع رصيد المخزن دون تغيير الرصيد أو مبالغ الفواتير';

    public function handle(FifoRemainingRepair $repair): int
    {
        $target = (string) $this->argument('target');
        $dryRun = (bool) $this->option('dry-run');

        $this->info(($dryRun ? 'معاينة' : 'تنفيذ')." مطابقة متبقي الشراء مع رصيد المخزن على {$target}");

        try {
            $stats = $repair->repair($target, $dryRun);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line('أصناف يُزاد متبقيها: '.$stats['increased_items'].' بكمية '.number_format($stats['increased_qty'], 3).' وتكلفة '.number_format($stats['increased_cost'], 3));
        $this->line('أصناف يُنقَص متبقيها: '.$stats['decreased_items'].' بكمية '.number_format($stats['decreased_qty'], 3).' وتكلفة '.number_format($stats['decreased_cost'], 3));
        $this->line('سطور فواتير تُحدَّث: '.$stats['lines']);
        $this->line('أصناف لم يكفِ فيها كمية الفاتورة: '.$stats['uncovered_items'].' بكمية '.number_format($stats['uncovered_qty'], 3));
        $this->line('أصناف تُركت لأن سعر الفاتورة بعيد عن سعر الشراء: '.$stats['skipped_items']);

        if ($stats['examples'] !== []) {
            $this->newLine();
            $this->line('أكبر فروق التكلفة:');
            $this->table(
                ['الصنف', 'الرصيد', 'المتبقي قبل', 'المتبقي بعد', 'فرق التكلفة'],
                array_map(fn (array $row): array => [
                    $row['item_id'],
                    number_format($row['stock'], 3),
                    number_format($row['before'], 3),
                    number_format($row['after'], 3),
                    number_format($row['cost_delta'], 3),
                ], $stats['examples']),
            );
        }

        $this->info($dryRun ? 'لم تُكتب أي بيانات.' : 'تم الحفظ. رصيد المخزن ومبالغ الفواتير لم تتغير.');

        return self::SUCCESS;
    }
}
