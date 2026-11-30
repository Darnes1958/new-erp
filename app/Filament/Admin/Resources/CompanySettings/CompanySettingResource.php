<?php

namespace App\Filament\Admin\Resources\CompanySettings;

use App\Filament\Admin\Resources\CompanySettings\Pages\EditCompanySetting;
use App\Filament\Admin\Resources\CompanySettings\Pages\ListCompanySettings;
use App\Filament\Admin\Resources\CompanySettings\Schemas\CompanySettingForm;
use App\Filament\Admin\Resources\CompanySettings\Tables\CompanySettingsTable;
use App\Filament\Admin\Support\ProgrammerAccess;
use App\Models\CompanySetting;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompanySettingResource extends Resource
{
    protected static ?string $model = CompanySetting::class;

    protected static ?string $slug = 'company-settings';

    protected static ?string $navigationLabel = 'إعدادات الشركة';

    protected static ?string $modelLabel = 'إعدادات شركة';

    protected static ?string $pluralModelLabel = 'إعدادات الشركة';

    protected static ?string $recordTitleAttribute = 'company';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|\UnitEnum|null $navigationGroup = 'إعدادات النظام';

    protected static ?int $navigationSort = 2;

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function canAccess(): bool
    {
        return ProgrammerAccess::allowed();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return ProgrammerAccess::allowed();
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('ourCompany');
    }

    public static function form(Schema $schema): Schema
    {
        return CompanySettingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompanySettingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanySettings::route('/'),
            'edit' => EditCompanySetting::route('/{record}/edit'),
        ];
    }
}
