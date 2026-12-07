<?php

namespace App\Filament\Market\Resources\InventoryCountSessions\Pages;

use App\Filament\Market\Resources\InventoryCountSessions\InventoryCountSessionResource;
use App\Models\InventoryCountSession;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateInventoryCountSession extends CreateRecord
{
    protected static string $resource = InventoryCountSessionResource::class;

    public function mount(): void
    {
        if (InventoryCountSession::openSessionId() !== null) {
            Notification::make()
                ->title('توجد جلسة جرد لم تُرحَّل بعد')
                ->warning()
                ->send();

            $this->redirect(InventoryCountSessionResource::getUrl('index'));

            return;
        }

        parent::mount();
    }
}
