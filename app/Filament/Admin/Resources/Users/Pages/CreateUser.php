<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Filament\Admin\Resources\Users\Schemas\UserForm;
use App\Filament\Admin\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $currentCompany = UserForm::currentSessionCompany();

        if (! filled($currentCompany)) {
            return $data;
        }

        if (! (bool) Auth::user()?->is_prog || blank($data['company'] ?? null)) {
            $data['company'] = $currentCompany;
        }

        return $data;
    }
}
