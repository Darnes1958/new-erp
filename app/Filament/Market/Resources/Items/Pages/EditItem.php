<?php

namespace App\Filament\Market\Resources\Items\Pages;

use App\Filament\Market\Resources\Items\ItemResource;
use App\Models\Item;
use App\Services\Inventory\ItemBarcodeSyncService;
use App\Services\SystemOperationLogger;
use App\Support\SystemOperationContext;
use App\Support\SystemOperationType;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditItem extends EditRecord
{
    protected static string $resource = ItemResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Item $record */
        $oldBarcode = $record->barcode;
        $connection = $record->getConnectionName() ?: (string) config('database.default');

        return DB::connection($connection)->transaction(function () use ($record, $data, $oldBarcode): Model {
            $record->update($data);

            app(ItemBarcodeSyncService::class)->replaceOldBarcode(
                $record,
                $oldBarcode,
                $record->barcode,
            );

            return $record;
        });
    }

    protected function afterSave(): void
    {
        SystemOperationLogger::updated(
            SystemOperationType::ITEM,
            $this->record->id,
            SystemOperationContext::item((int) $this->record->id),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
