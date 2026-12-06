<?php

namespace App\Console\Commands;

use App\Services\Conversion\MergedContractAmountConverter;
use Illuminate\Console\Command;
use RuntimeException;

class ErpConvertMergedAmountsCommand extends Command
{
    protected $signature = 'erp:convert-merged-amounts
        {target : اتصال قاعدة الشركة في النظام الجديد}
        {source : اتصال القاعدة القديمة (ins: main.last_order أو erp: mains.last_cont)}
        {--dry-run : حساب الأرقام دون كتابة}';

    protected $description = 'يملأ رقم العقد السابق والقيمة المدمجة للعقود المحوّلة مسبقاً';

    public function handle(MergedContractAmountConverter $converter): int
    {
        $target = (string) $this->argument('target');
        $source = (string) $this->argument('source');
        $dryRun = (bool) $this->option('dry-run');

        $this->info(($dryRun ? 'معاينة' : 'تحويل')." القيمة المدمجة: {$source} → {$target}");

        try {
            $stats = $converter->convert($target, $source, $dryRun);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line('عقود رُبطت بعقد سابق: '.$stats['linked']);
        $this->line('عقود لها قيمة مدمجة: '.$stats['with_amount']);
        $this->line('صفوف قديمة بلا مقابل في الهدف: '.$stats['missing_target']);
        $this->info($dryRun ? 'لم تُكتب أي بيانات.' : 'تم الحفظ.');

        return self::SUCCESS;
    }
};
