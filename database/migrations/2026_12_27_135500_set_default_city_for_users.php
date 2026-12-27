<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): string
    {
        return (string) config('erp.central_connection', 'sqlsrv');
    }

    public function up(): void
    {
        $central = $this->getConnection();
        $db = DB::connection($central);

        if ($db->getDriverName() === 'sqlsrv') {
            $table = $db->getQueryGrammar()->wrapTable('users');
            $exists = $db->selectOne("SELECT 1 AS found FROM sys.default_constraints WHERE name = 'users_city_default'");
            if (! $exists) {
                $db->statement("ALTER TABLE {$table} ADD CONSTRAINT [users_city_default] DEFAULT N'درنه' FOR [city]");
            }
        } else {
            Schema::connection($central)->table('users', function (Blueprint $table): void {
                $table->string('city', 100)->nullable()->default('درنه')->change();
            });
        }

        $column = $db->getQueryGrammar()->wrap('city');

        $db->table('users')
            ->where(function ($query) use ($column): void {
                $query->whereNull('city')->orWhereRaw("LTRIM(RTRIM({$column})) = ''");
            })
            ->update(['city' => 'درنه']);
    }

    public function down(): void
    {
        $central = $this->getConnection();
        $db = DB::connection($central);

        if ($db->getDriverName() === 'sqlsrv') {
            $table = $db->getQueryGrammar()->wrapTable('users');
            $exists = $db->selectOne("SELECT 1 AS found FROM sys.default_constraints WHERE name = 'users_city_default'");
            if ($exists) {
                $db->statement("ALTER TABLE {$table} DROP CONSTRAINT [users_city_default]");
            }
        } else {
            Schema::connection($central)->table('users', function (Blueprint $table): void {
                $table->string('city', 100)->nullable()->default(null)->change();
            });
        }
    }
};
