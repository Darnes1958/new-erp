<?php

namespace App\Filament\Ins\Resources\InstallmentContracts\Pages;

use App\Filament\Ins\Concerns\FocusesFormField;
use App\Filament\Ins\Resources\InstallmentContracts\InstallmentContractResource;
use App\Services\Installments\InstallmentContractService;
use App\Support\CompanySettings;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateInstallmentContractRecord extends CreateRecord
{
    use FocusesFormField;

    protected static string $resource = InstallmentContractResource::class;

    protected string $view = 'filament.ins.pages.create-installment-contract-record';

    protected static bool $canCreateAnother = false;

    protected ?string $heading = '';

    public static function canAccess(array $parameters = []): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        return \App\Support\Authz::can('ادخال عقود') && ! CompanySettings::linkSalesToInstallments();
    }

    public function getTitle(): string
    {
        return 'ادخال عقد';
    }

    public function getBreadcrumbs(): array
    {
        return [''];
    }

    protected function afterFill(): void
    {
        $this->form->fill([
            'id' => InstallmentContractService::nextContractId(),
            'contract_start' => now()->toDateString(),
            'cheques_in' => 0,
            'cheques_out' => 0,
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(InstallmentContractService::class)->createStandalone($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
