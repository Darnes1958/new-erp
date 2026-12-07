<?php

namespace App\Filament\Market\Resources\InventoryCountLines\Pages;

use App\Filament\Market\Resources\InventoryCountLines\InventoryCountLineResource;
use App\Filament\Market\Resources\InventoryCountSessions\InventoryCountSessionResource;
use App\Models\InventoryCountSession;
use App\Services\Inventory\InventoryCountService;
use App\Support\ProgrammingError;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use RuntimeException;
use Throwable;

class CreateInventoryCountLine extends CreateRecord
{
    protected static string $resource = InventoryCountLineResource::class;

    protected ?string $heading = '';

    protected static bool $canCreateAnother = false;

    protected string $view = 'filament.market.pages.create-inventory-count-line';

    public function mount(): void
    {
        if (InventoryCountSession::activeSessionId() === null) {
            Notification::make()
                ->title('جهّز جلسة الجرد أولاً')
                ->warning()
                ->send();

            $this->redirect(InventoryCountSessionResource::getUrl('index'));

            return;
        }

        parent::mount();
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('create');
    }

    protected function getSubmitFormLivewireMethodName(): string
    {
        return 'createAnother';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('تخزين')
            ->extraAttributes(['id' => 'store_count_line']);
    }

    protected function afterCreate(): void
    {
        $this->dispatch('focus-field', field: 'item_id');
    }

    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return [
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'inventory_count_session_id' => $data['inventory_count_session_id'] ?? null,
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        try {
            return app(InventoryCountService::class)->prepareLineAttributes($data);
        } catch (RuntimeException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->warning()
                ->send();

            $this->halt();
        } catch (Throwable $exception) {
            ProgrammingError::notify($exception);

            $this->halt();
        }
    }
}
