<?php

namespace App\Console\Commands;

use App\Services\Conversion\InsCompanyDataConverter;
use App\Support\Conversion\LegacyConnectionNaming;
use Illuminate\Console\Command;

class InsConvertFinanceCommand extends Command
{
    protected $signature = 'ins:convert-finance
        {legacy : Legacy INS company connection name (e.g. Elhrer)}
        {--target= : ERP connection name. Defaults to the legacy name plus _erp}';

    protected $description = 'Import INS expenses and salaries into an already converted company database without wiping existing work';

    public function handle(): int
    {
        $legacy = LegacyConnectionNaming::legacyName((string) $this->argument('legacy'));
        $target = filled($this->option('target'))
            ? LegacyConnectionNaming::legacyName((string) $this->option('target'))
            : LegacyConnectionNaming::targetName($legacy);

        $this->info("INS finance import: [{$legacy}] → [{$target}]");

        try {
            $converter = new InsCompanyDataConverter($legacy, $target);
            $converter->convert(only: ['finance']);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Finance import completed.');

        return self::SUCCESS;
    }
}
