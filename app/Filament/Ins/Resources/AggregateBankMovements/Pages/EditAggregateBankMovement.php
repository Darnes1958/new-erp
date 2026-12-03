<?php

namespace App\Filament\Ins\Resources\AggregateBankMovements\Pages;

use App\Filament\Ins\Resources\AggregateBankMovements\AggregateBankMovementResource;
use App\Models\AggregateBankMovement;
use App\Models\FundTransfer;
use App\Services\Installments\AggregateBankLedgerService;
use Filament\Resources\Pages\EditRecord;

class EditAggregateBankMovement extends EditRecord
{
    protected static string $resource = AggregateBankMovementResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        app(AggregateBankLedgerService::class)->assertMovementDate(
            (int) $data['payroll_bank_id'],
            (string) $data['movement_date'],
        );

        return $data;
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof AggregateBankMovement || ! $record->fund_transfer_id) {
            return;
        }

        FundTransfer::query()->whereKey($record->fund_transfer_id)->update([
            'transfer_date' => $record->movement_date,
            'amount' => $record->amount,
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
