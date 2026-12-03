<?php

namespace App\Models;

class AggregateBankLedgerEntry extends CompanyModel
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'aggregate_bank_ledger_entries';

    protected $primaryKey = 'row_key';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'rep_date' => 'date',
        ];
    }
}
