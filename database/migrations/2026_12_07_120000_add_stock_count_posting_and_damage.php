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
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! $this->companyHasTables($connection, ['warehouses', 'items', 'purchase_invoices', 'purchase_invoice_lines'])) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('purchase_invoices', 'is_adjustment')) {
                Schema::connection($connection)->table('purchase_invoices', function (Blueprint $table): void {
                    $table->boolean('is_adjustment')->default(false);
                });
            }

            if (Schema::connection($connection)->hasTable('inventory_count_lines')
                && ! Schema::connection($connection)->hasColumn('inventory_count_lines', 'posted_at')) {
                Schema::connection($connection)->table('inventory_count_lines', function (Blueprint $table): void {
                    $table->timestamp('posted_at')->nullable();
                });

                DB::connection($connection)->table('inventory_count_lines')
                    ->whereNull('posted_at')
                    ->update(['posted_at' => DB::raw('created_at')]);
            }

            if (Schema::connection($connection)->hasTable('inventory_count_sessions')
                && ! Schema::connection($connection)->hasColumn('inventory_count_sessions', 'posted_at')) {
                Schema::connection($connection)->table('inventory_count_sessions', function (Blueprint $table): void {
                    $table->timestamp('posted_at')->nullable();
                });

                DB::connection($connection)->table('inventory_count_sessions')
                    ->whereNotNull('ended_at')
                    ->whereNull('posted_at')
                    ->update(['posted_at' => DB::raw('ended_at')]);
            }

            if (! Schema::connection($connection)->hasTable('stock_layer_consumptions')) {
                Schema::connection($connection)->create('stock_layer_consumptions', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('purchase_invoice_id')->constrained('purchase_invoices')->noActionOnDelete();
                    $table->foreignId('purchase_invoice_line_id')->constrained('purchase_invoice_lines')->noActionOnDelete();
                    $table->foreignId('item_id')->constrained('items')->noActionOnDelete();
                    $table->foreignId('warehouse_id')->constrained('warehouses')->noActionOnDelete();
                    $table->decimal('qty_primary', 14, 3);
                    $table->decimal('unit_cost', 14, 3)->default(0);
                    $table->string('reference_type');
                    $table->unsignedBigInteger('reference_id');
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->timestamps();

                    $table->index(['reference_type', 'reference_id'], 'stock_layer_consumptions_reference_idx');
                });
            }

            if (! Schema::connection($connection)->hasTable('stock_damages')) {
                Schema::connection($connection)->create('stock_damages', function (Blueprint $table): void {
                    $table->id();
                    $table->date('damage_date');
                    $table->foreignId('warehouse_id')->constrained('warehouses')->noActionOnDelete();
                    $table->string('reason', 20);
                    $table->string('notes')->nullable();
                    $table->decimal('total_cost', 14, 3)->default(0);
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('stock_damage_lines')) {
                Schema::connection($connection)->create('stock_damage_lines', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('stock_damage_id')->constrained('stock_damages')->noActionOnDelete();
                    $table->foreignId('item_id')->constrained('items')->noActionOnDelete();
                    $table->decimal('qty_primary', 14, 3);
                    $table->decimal('unit_cost', 14, 3)->default(0);
                    $table->decimal('value_amount', 14, 3)->default(0);
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->timestamps();
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('stock_damage_lines');
            Schema::connection($connection)->dropIfExists('stock_damages');
            Schema::connection($connection)->dropIfExists('stock_layer_consumptions');

            if (Schema::connection($connection)->hasTable('inventory_count_lines')
                && Schema::connection($connection)->hasColumn('inventory_count_lines', 'posted_at')) {
                Schema::connection($connection)->table('inventory_count_lines', function (Blueprint $table): void {
                    $table->dropColumn('posted_at');
                });
            }

            if (Schema::connection($connection)->hasTable('inventory_count_sessions')
                && Schema::connection($connection)->hasColumn('inventory_count_sessions', 'posted_at')) {
                Schema::connection($connection)->table('inventory_count_sessions', function (Blueprint $table): void {
                    $table->dropColumn('posted_at');
                });
            }

            if (Schema::connection($connection)->hasTable('purchase_invoices')
                && Schema::connection($connection)->hasColumn('purchase_invoices', 'is_adjustment')) {
                Schema::connection($connection)->table('purchase_invoices', function (Blueprint $table): void {
                    $table->dropColumn('is_adjustment');
                });
            }
        });
    }
};
