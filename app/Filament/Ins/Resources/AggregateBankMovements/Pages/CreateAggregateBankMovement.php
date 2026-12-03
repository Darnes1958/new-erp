<?php

namespace App\Filament\Ins\Resources\AggregateBankMovements\Pages;

use App\Filament\Ins\Resources\AggregateBankMovements\AggregateBankMovementResource;
use App\Services\Installments\AggregateBankLedgerService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateAggregateBankMovement extends CreateRecord
{
    protected static string $resource = AggregateBankMovementResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        app(AggregateBankLedgerService::class)->assertMovementDate(
            (int) $data['payroll_bank_id'],
            (string) $data['movement_date'],
        );

        $data['created_by'] = Auth::id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
