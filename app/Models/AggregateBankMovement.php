<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AggregateBankMovement extends CompanyModel
{
    protected $fillable = [
        'payroll_bank_id',
        'movement_type_id',
        'movement_date',
        'amount',
        'notes',
        'fund_transfer_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'movement_date' => 'date',
            'amount' => 'decimal:3',
        ];
    }

    public function payrollBank(): BelongsTo
    {
        return $this->belongsTo(PayrollBank::class);
    }

    public function movementType(): BelongsTo
    {
        return $this->belongsTo(AggregateMovementType::class, 'movement_type_id');
    }

    public function fundTransfer(): BelongsTo
    {
        return $this->belongsTo(FundTransfer::class);
    }
}
