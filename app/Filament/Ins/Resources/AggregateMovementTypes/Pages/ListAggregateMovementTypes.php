<?php

namespace App\Filament\Ins\Resources\AggregateMovementTypes\Pages;

use App\Filament\Ins\Resources\AggregateMovementTypes\AggregateMovementTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAggregateMovementTypes extends ListRecords
{
    protected static string $resource = AggregateMovementTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
