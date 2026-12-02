<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $central = (string) config('erp.central_connection', config('database.default'));

        if (! Schema::connection($central)->hasTable('bank_excel_import_settings')) {
            Schema::connection($central)->create('bank_excel_import_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->unsignedSmallInteger('heading_row')->default(1);
                $table->string('column_account_number');
                $table->string('column_customer_name');
                $table->string('column_amount');
                $table->string('column_deduction_date');
            });
        }

        $seen = [];

        $this->onEachCompanyConnection(function (string $connection) use ($central, &$seen): void {
            try {
                DB::connection($connection)->getPdo();
            } catch (\Throwable) {
                return;
            }

            if (! Schema::connection($connection)->hasTable('bank_excel_import_settings')) {
                return;
            }

            $rows = DB::connection($connection)->table('bank_excel_import_settings')->orderBy('id')->get();

            foreach ($rows as $row) {
                $key = implode('|', [
                    (string) $row->name,
                    (string) $row->heading_row,
                    (string) $row->column_account_number,
                    (string) $row->column_customer_name,
                    (string) $row->column_amount,
                    (string) $row->column_deduction_date,
                ]);

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;

                DB::connection($central)->table('bank_excel_import_settings')->insert([
                    'name' => $row->name,
                    'heading_row' => $row->heading_row,
                    'column_account_number' => $row->column_account_number,
                    'column_customer_name' => $row->column_customer_name,
                    'column_amount' => $row->column_amount,
                    'column_deduction_date' => $row->column_deduction_date,
                ]);
            }

            Schema::connection($connection)->dropIfExists('bank_excel_import_settings');
        });
    }

    public function down(): void
    {
        $central = (string) config('erp.central_connection', config('database.default'));

        Schema::connection($central)->dropIfExists('bank_excel_import_settings');
    }
};
