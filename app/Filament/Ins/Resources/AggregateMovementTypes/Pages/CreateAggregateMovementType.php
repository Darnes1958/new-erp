<?php

namespace App\Filament\Ins\Resources\AggregateMovementTypes\Pages;

use App\Filament\Ins\Resources\AggregateMovementTypes\AggregateMovementTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAggregateMovementType extends CreateRecord
{
    protected static string $resource = AggregateMovementTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
