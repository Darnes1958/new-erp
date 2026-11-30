<?php

namespace App\Filament\Ins\Resources\InstallmentContracts\Schemas;

use App\Filament\Ins\Concerns\RecalculatesInstallmentAmount;
use App\Filament\Ins\Support\InstallmentContractFieldAttributes;
use App\Models\Customer;
use App\Models\InstallmentContract;
use App\Models\InstallmentContractArchive;
use App\Models\SalesInvoice;
use App\Services\Installments\InstallmentContractService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select as SelectField;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class InstallmentContractForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('id')
                    ->label('رقم العقد')
                    ->required()
                    ->numeric()
                    ->unique(ignoreRecord: true)
                    ->unique(table: InstallmentContractArchive::class, column: 'id')
                    ->autofocus()
                    ->id('contract_id')
                    ->extraInputAttributes([
                        'x-on:keydown.enter.prevent' => "\$wire.focusField(document.getElementById('sales_invoice_id') ? 'sales_invoice_id' : 'customer_id')",
                    ]),
                Select::make('sales_invoice_id')
                    ->label('الفاتورة')
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->id('sales_invoice_id')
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
                    ->afterStateUpdated(function (?int $state, Set $set, Get $get, SelectField $component): void {
                        if (! $state) {
                            return;
                        }

                        $invoice = SalesInvoice::query()->with('customer')->find($state);

                        if (! $invoice) {
                            return;
                        }

                        $remainder = InstallmentContractService::invoiceRemainder($invoice);
                        $set('customer_id', $invoice->customer_id);
                        $set('contract_total', $remainder);

                        $installmentCount = (int) $get('installment_count');

                        if ($remainder > 0 && $installmentCount > 0) {
                            $set('installment_amount', round($remainder / $installmentCount, 3));
                        }

                        $previous = InstallmentContract::query()
                            ->where('customer_id', $invoice->customer_id)
                            ->orderBy('contract_start')
                            ->first()
                            ?? InstallmentContractArchive::query()
                                ->where('customer_id', $invoice->customer_id)
                                ->orderBy('contract_start')
                                ->first();

                        if ($previous) {
                            $set('installment_bank_id', $previous->installment_bank_id);
                            $set('bank_account_number', $previous->bank_account_number);
                            $set('payroll_bank_id', $previous->payroll_bank_id);
                        }

                        static::focusNext($component, 'installment_bank_id');
                    }),
                Hidden::make('customer_id')
                    ->visible(fn (string $operation): bool => $operation === 'create'),
                Select::make('customer_id')
                    ->label('الزبون')
                    ->visible(fn (string $operation): bool => $operation !== 'create')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->id('customer_id')
                    ->afterStateUpdated(function (?int $state, Set $set, SelectField $component): void {
                        if (! $state) {
                            return;
                        }

                        $previous = InstallmentContract::query()
                            ->where('customer_id', $state)
                            ->orderBy('contract_start')
                            ->first()
                            ?? InstallmentContractArchive::query()
                                ->where('customer_id', $state)
                                ->orderBy('contract_start')
                                ->first();

                        if (! $previous) {
                            return;
                        }

                        $set('installment_bank_id', $previous->installment_bank_id);
                        $set('bank_account_number', $previous->bank_account_number);
                        $set('payroll_bank_id', $previous->payroll_bank_id);

                        static::focusNext($component, 'installment_bank_id');
                    })
                    ->createOptionForm([
                        Section::make('ادخال زبون جديد')->schema([
                            TextInput::make('name')
                                ->required()
                                ->unique(Customer::class)
                                ->label('الاسم'),
                            TextInput::make('address')->label('العنوان'),
                            TextInput::make('phone')->label('الهاتف'),
                        ]),
                    ]),
                Select::make('installment_bank_id')
                    ->label('المصرف')
                    ->relationship('installmentBank', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->id('installment_bank_id')
                    ->afterStateUpdated(function (?int $state, Set $set, SelectField $component): void {
                        if (! $state) {
                            return;
                        }

                        $payrollBankId = \App\Models\InstallmentBank::query()
                            ->whereKey($state)
                            ->value('payroll_bank_id');

                        $set('payroll_bank_id', $payrollBankId);
                        static::focusNext($component, 'bank_account_number');
                    }),
                TextInput::make('bank_account_number')
                    ->label('رقم الحساب')
                    ->required()
                    ->id('bank_account_number')
                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('workplace_id')),
                Select::make('workplace_id')
                    ->label('مكان العمل')
                    ->relationship('workplace', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->id('workplace_id')
                    ->afterStateUpdated(function (?int $state, SelectField $component): void {
                        if (! $state) {
                            return;
                        }

                        static::focusNext($component, 'contract_start');
                    })
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('مكان العمل')
                            ->required(),
                    ]),
                DatePicker::make('contract_start')
                    ->label('تاريخ العقد')
                    ->required()
                    ->maxDate(now())
                    ->default(now())
                    ->id('contract_start')
                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('installment_count')),
                TextInput::make('contract_total')
                    ->label('قيمة العقد')
                    ->numeric()
                    ->disabled(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated()
                    ->required()
                    ->id('contract_total'),
                TextInput::make('installment_count')
                    ->label('عدد الأقساط')
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                        RecalculatesInstallmentAmount::syncInstallmentAmount($get, $set, $state);
                    })
                    ->extraInputAttributes(InstallmentContractFieldAttributes::installmentCountEnterKey())
                    ->id('installment_count'),
                TextInput::make('installment_amount')
                    ->label('القسط')
                    ->numeric()
                    ->required()
                    ->id('installment_amount')
                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('cheques_in')),
                TextInput::make('cheques_in')
                    ->label('عدد الصكوك المستلمة')
                    ->numeric()
                    ->default(0)
                    ->required()
                    ->id('cheques_in')
                    ->extraInputAttributes(InstallmentContractFieldAttributes::enterFocusField('notes')),
                TextInput::make('cheques_out')
                    ->label('عدد الصكوك المسلمة')
                    ->numeric()
                    ->default(0)
                    ->readOnly(),
                Hidden::make('payroll_bank_id'),
                Textarea::make('notes')
                    ->label('ملاحظات')
                    ->id('notes')
                    ->columnSpanFull(),
            ]);
    }

    private static function focusNext(SelectField $component, string $field): void
    {
        $livewire = $component->getLivewire();

        if (method_exists($livewire, 'focusField')) {
            $livewire->focusField($field);
        }
    }
}
