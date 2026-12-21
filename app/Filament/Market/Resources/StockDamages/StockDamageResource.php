<?php

namespace App\Filament\Market\Resources\StockDamages;

use App\Filament\Admin\Support\AdminNavigationGroup;
use App\Filament\Market\Resources\StockDamages\Pages\CreateStockDamage;
use App\Filament\Market\Resources\StockDamages\Pages\ListStockDamages;
use App\Filament\Market\Resources\StockDamages\Tables\StockDamagesTable;
use App\Models\StockDamage;
use App\Support\Authz;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class StockDamageResource extends Resource
{
    protected static bool $isDiscovered = false;

    protected static ?string $model = StockDamage::class;

    protected static ?string $navigationLabel = 'بضاعة تالفة';

    protected static ?string $modelLabel = 'وثيقة تالف';

    protected static ?string $pluralModelLabel = 'بضاعة تالفة';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::InventoryAndDamage;

    protected static ?int $navigationSort = 5;

    public static function shouldRegisterNavigation(): bool
    {
        return Authz::can('المخزون');
    }

    public static function canAccess(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public static function table(Table $table): Table
    {
        return StockDamagesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockDamages::route('/'),
            'create' => CreateStockDamage::route('/create'),
        ];
    }
}
