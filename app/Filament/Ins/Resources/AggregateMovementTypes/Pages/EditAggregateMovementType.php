<?php

namespace App\Filament\Ins\Resources\AggregateMovementTypes\Pages;

use App\Filament\Ins\Resources\AggregateMovementTypes\AggregateMovementTypeResource;
use Filament\Resources\Pages\EditRecord;

class EditAggregateMovementType extends EditRecord
{
    protected static string $resource = AggregateMovementTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
