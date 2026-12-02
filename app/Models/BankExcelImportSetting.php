<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankExcelImportSetting extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
        'heading_row',
        'column_account_number',
        'column_customer_name',
        'column_amount',
        'column_deduction_date',
    ];

    public function getConnectionName(): ?string
    {
        return (string) config('erp.central_connection', config('database.default'));
    }

    protected function casts(): array
    {
        return [
            'heading_row' => 'integer',
        ];
    }
}
