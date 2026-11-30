<?php

namespace App\Filament\Admin\Resources\CompanySettings\Pages;

use App\Filament\Admin\Resources\CompanySettings\CompanySettingResource;
use Filament\Resources\Pages\ListRecords;

class ListCompanySettings extends ListRecords
{
    protected static string $resource = CompanySettingResource::class;
}
