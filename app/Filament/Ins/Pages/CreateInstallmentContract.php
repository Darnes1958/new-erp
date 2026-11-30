<?php

namespace App\Filament\Ins\Pages;

use App\Filament\Ins\Concerns\FocusesFormField;
use App\Filament\Ins\Concerns\RecalculatesInstallmentAmount;
use App\Filament\Ins\Support\InstallmentContractFieldAttributes;
use Filament\Forms\Components\Select as SelectField;
use App\Filament\Ins\Resources\InstallmentContracts\InstallmentContractResource;
use App\Models\InstallmentBank;
use App\Models\InstallmentContract;
use App\Models\InstallmentContractArchive;
use App\Models\SalesInvoice;
use App\Models\Workplace;
use App\Services\Installments\InstallmentContractService;
use App\Support\CompanySettings;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreateInstallmentContract extends Page implements HasSchemas
{
    use FocusesFormField;
    use InteractsWithSchemas;
    use RecalculatesInstallmentAmount;

    protected static ?string $navigationLabel = 'ادخال عقد';

    protected static ?string $slug = 'create-installment-contract';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-plus';

    protected string $view = 'filament.ins.pages.create-installment-contract';

    protected ?string $heading = '';

    public array $contractData = [];

    public static function canAccess(): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        return \App\Support\Authz::can('ادخال عقود');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function mount(): void
    {
        if (! CompanySettings::linkSalesToInstallments()) {
            $this->redirect(InstallmentContractResource::getUrl('create'));

            return;
        }

        $defaults = $this->defaultFormState();

        if ($salesInvoiceId = request()->integer('sales_invoice_id')) {
            $invoice = SalesInvoice::query()->find($salesInvoiceId);

            if ($invoice && ! $invoice->hasInstallmentContract()) {
                $defaults = array_merge($defaults, $this->stateFromInvoice($invoice));
            }
        }

        $this->contractForm->fill($defaults);
    }

    public function contractForm(Schema $schema): Schema
    {
        return $schema
            ->model(InstallmentContract::class)
            ->statePath('contractData')
            ->components([
                Grid::make()
                    ->schema([
                        Section::make()
                            ->schema([
                                Select::make('sales_invoice_id')
                                    ->hiddenLabel()
                                    ->prefix('الفاتورة')
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->options(fn (): array => InstallmentContractService::searchEligibleInvoiceOptions(null, customerValueLabel: true))
                                    ->getSearchResultsUsing(
                                        fn (?string $search): array => InstallmentContractService::searchEligibleInvoiceOptions($search, customerValueLabel: true),
                                    )
                                    ->getOptionLabelUsing(function ($value): ?string {
                                        if (blank($value)) {
                                            return null;
                                        }

                                        $invoice = SalesInvoice::query()->with('customer')->find($value);

                                        return $invoice ? InstallmentContractService::invoiceCustomerValueLabel($invoice) : null;
                                    })
                                    ->optionsLimit(50)
                                    ->suffixAction(
                                        Action::make('newInstallmentInvoice')
                                            ->icon('heroicon-m-plus')
                                            ->url(fn (): string => CreateInstallmentSalesInvoice::getUrl()),
                                    )
                                    ->id('sales_invoice_id')
                                    ->afterStateUpdated(function (?int $state, Set $set, Get $get, SelectField $component): void {
                                        if (! $state) {
                                            return;
                                        }

                                        $invoice = SalesInvoice::query()->find($state);

                                        if (! $invoice) {
                                            return;
                                        }

                                        $remainder = InstallmentContractService::invoiceRemainder($invoice);

                                        $set('customer_id', $invoice->customer_id);
                                        $set('invoice_balance', $remainder);
                                        $set('contract_total', $remainder);
                                        $set('id', InstallmentContractService::nextContractId());

                                        $installmentCount = (int) $get('installment_count');

                                        if ($remainder > 0 && $installmentCount > 0) {
                                            $set('installment_amount', round($remainder / $installmentCount, 3));
                                        }

                                        $previous = app(InstallmentContractService::class)
                                            ->previousCustomerContract((int) $invoice->customer_id);

                                        if ($previous) {
                                            $set('installment_bank_id', $previous->installment_bank_id);
                                            $set('payroll_bank_id', $previous->payroll_bank_id);
                                            $set('bank_account_number', $previous->bank_account_number);
                                        }

                                        $component->getLivewire()->focusField('contract_id');
                                    })
                                    ->columnSpanFull(),
                                Hidden::make('customer_id'),
                                TextInput::make('invoice_balance')
                                    ->prefix('الباقي')
                                    ->hiddenLabel()
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->columnSpan(2),
                                TextInput::make('id')
                                    ->prefix('رقم العقد')
                                    ->hiddenLabel()
                                    ->required()
                                    ->numeric()
                                    ->unique(ignoreRecord: true)
                                    ->unique(table: InstallmentContractArchive::class, column: 'id')
                                    ->columnSpan(2)
                                    ->id('contract_id')
                                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('installment_bank_id')),
                            ])
                            ->columnSpan(2)
                            ->columns(4),
                        Section::make()
                            ->schema([
                                Select::make('installment_bank_id')
                                    ->prefix('المصرف')
                                    ->hiddenLabel()
                                    ->columnSpan(2)
                                    ->searchable()
                                    ->preload()
                                    ->relationship('installmentBank', 'name')
                                    ->createOptionForm([
                                        Section::make('ادخال مصرف')
                                            ->schema([
                                                TextInput::make('name')
                                                    ->label('اسم المصرف')
                                                    ->required()
                                                    ->maxLength(255),
                                                Select::make('payroll_bank_id')
                                                    ->label('المصرف التجميعي')
                                                    ->relationship('payrollBank', 'name')
                                                    ->searchable()
                                                    ->preload()
                                                    ->createOptionForm([
                                                        TextInput::make('name')
                                                            ->label('المصرف التجميعي')
                                                            ->required()
                                                            ->maxLength(255),
                                                        TextInput::make('account_number')
                                                            ->label('رقم الحساب'),
                                                    ])
                                                    ->required(),
                                            ]),
                                    ])
                                    ->live()
                                    ->afterStateUpdated(function (?int $state, Set $set, SelectField $component): void {
                                        if (! $state) {
                                            return;
                                        }

                                        $payrollBankId = InstallmentBank::query()
                                            ->whereKey($state)
                                            ->value('payroll_bank_id');

                                        $set('payroll_bank_id', $payrollBankId);
                                        $component->getLivewire()->focusField('bank_account_number');
                                    })
                                    ->required()
                                    ->id('installment_bank_id'),
                                Hidden::make('payroll_bank_id'),
                                TextInput::make('bank_account_number')
                                    ->prefix('رقم الحساب')
                                    ->hiddenLabel()
                                    ->required()
                                    ->columnSpan(2)
                                    ->id('bank_account_number')
                                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('workplace_id')),
                                Select::make('workplace_id')
                                    ->prefix('مكان العمل')
                                    ->hiddenLabel()
                                    ->columnSpan(4)
                                    ->required()
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->id('workplace_id')
                                    ->afterStateUpdated(function (?int $state, SelectField $component): void {
                                        if (! $state) {
                                            return;
                                        }

                                        $component->getLivewire()->focusField('contract_start');
                                    })
                                    ->relationship('workplace', 'name')
                                    ->createOptionForm([
                                        TextInput::make('name')
                                            ->label('مكان العمل')
                                            ->required(),
                                    ]),
                                DatePicker::make('contract_start')
                                    ->label('تاريخ العقد')
                                    ->required()
                                    ->maxDate(now())
                                    ->columnSpan(2)
                                    ->id('contract_start')
                                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('installment_count')),
                                TextInput::make('contract_total')
                                    ->label('قيمة العقد')
                                    ->numeric()
                                    ->disabled()
                                    ->dehydrated()
                                    ->columnSpan(2)
                                    ->id('contract_total'),
                                TextInput::make('installment_count')
                                    ->prefix('عدد الأقساط')
                                    ->hiddenLabel()
                                    ->numeric()
                                    ->minValue(1)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                                        static::syncInstallmentAmount($get, $set, $state);
                                    })
                                    ->extraInputAttributes(InstallmentContractFieldAttributes::installmentCountEnterKey())
                                    ->required()
                                    ->columnSpan(2)
                                    ->id('installment_count'),
                                TextInput::make('installment_amount')
                                    ->prefix('القسط')
                                    ->hiddenLabel()
                                    ->numeric()
                                    ->required()
                                    ->columnSpan(2)
                                    ->id('installment_amount')
                                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('cheques_in')),
                                TextInput::make('cheques_in')
                                    ->prefix('عدد الصكوك المستلمة')
                                    ->hiddenLabel()
                                    ->numeric()
                                    ->minValue(0)
                                    ->required()
                                    ->columnSpan(2)
                                    ->id('cheques_in')
                                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('notes')),
                                Hidden::make('cheques_out')
                                    ->default(0),
                                Textarea::make('notes')
                                    ->label('ملاحظات')
                                    ->id('notes')
                                    ->columnSpanFull(),
                                Actions::make([
                                    Action::make('storeContract')
                                        ->label('تخزين')
                                        ->color('success')
                                        ->action(fn () => $this->storeContract()),
                                    Action::make('cancelContract')
                                        ->label('تجاهل')
                                        ->color('info')
                                        ->action(fn () => $this->resetForm()),
                                ])->columnSpanFull(),
                            ])
                            ->columnSpan(2)
                            ->columns(4),
                    ])
                    ->columns(3),
            ]);
    }

    public function storeContract(): void
    {
        $invoiceId = (int) ($this->contractData['sales_invoice_id'] ?? 0);
        $invoice = $invoiceId ? SalesInvoice::query()->find($invoiceId) : null;

        if ($invoice) {
            $this->contractData['contract_total'] = InstallmentContractService::invoiceRemainder($invoice);
            $this->contractData['customer_id'] = $invoice->customer_id;
            $this->contractForm->fill($this->contractData);
        }

        $this->contractForm->validate();

        try {
            app(InstallmentContractService::class)->create($this->contractData);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first() ?? 'تعذر حفظ العقد')
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('تم تخزين العقد بنجاح')
            ->success()
            ->send();

        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->contractForm->fill($this->defaultFormState());
    }

    protected function defaultFormState(): array
    {
        return [
            'contract_start' => now()->toDateString(),
            'id' => InstallmentContractService::nextContractId(),
            'workplace_id' => Workplace::query()->min('id'),
            'cheques_in' => 0,
            'cheques_out' => 0,
        ];
    }

    protected function stateFromInvoice(SalesInvoice $invoice): array
    {
        $state = [
            'sales_invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'invoice_balance' => InstallmentContractService::invoiceRemainder($invoice),
            'contract_total' => InstallmentContractService::invoiceRemainder($invoice),
        ];

        $previous = app(InstallmentContractService::class)
            ->previousCustomerContract((int) $invoice->customer_id);

        if ($previous) {
            $state['installment_bank_id'] = $previous->installment_bank_id;
            $state['payroll_bank_id'] = $previous->payroll_bank_id;
            $state['bank_account_number'] = $previous->bank_account_number;
        }

        return $state;
    }
}
