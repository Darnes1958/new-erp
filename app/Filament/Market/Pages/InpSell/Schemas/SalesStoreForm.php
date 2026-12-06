<?php

namespace App\Filament\Market\Pages\InpSell\Schemas;

use App\Models\BankAccount;
use App\Models\CashBox;
use App\Models\SalesInvoiceLineWork;
use App\Support\CompanyPreferences;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class SalesStoreForm
{
    public static function configure(Schema $schema, object $page): Schema
    {
        return $schema
            ->statePath('storeData')
            ->columns(1)
            ->components([
                Select::make('bank_account_id')
                    ->id('bank_account_id')
                    ->options(fn () => BankAccount::query()->where('is_active', true)->pluck('name', 'id'))
                    ->label('المصرف')
                    ->columnSpanFull()
                    ->searchable()
                    ->visible(fn () => $page->work->amount_paid > 0 && $page->work->payment_method_id == 2),
                Select::make('cash_box_id')
                    ->id('cash_box_id')
                    ->options(fn () => CashBox::query()->where('is_active', true)->pluck('name', 'id'))
                    ->label('الخزينة')
                    ->columnSpanFull()
                    ->searchable()
                    ->visible(fn () => $page->work->amount_paid > 0 && $page->work->payment_method_id == 1),
                Group::make([
                    Checkbox::make('print_after_store')
                        ->id('print_after_store')
                        ->label('طباعة بعد التخزين')
                        ->default(fn (): bool => CompanyPreferences::printAfterStoreSales())
                        ->inline()
                        ->visible(fn (): bool => ! $page->isEditMode()
                            && SalesInvoiceLineWork::query()
                                ->where('sales_invoice_work_id', Auth::id())
                                ->exists()),
                    Actions::make([
                        Action::make('store')
                            ->extraAttributes(['id' => 'store_invoice'])
                            ->label(fn () => $page->isEditMode() ? 'حفظ التعديلات' : 'تخزين')
                            ->icon(fn () => $page->isEditMode() ? 'heroicon-m-check' : 'heroicon-m-plus')
                            ->button()
                            ->visible(fn (): bool => SalesInvoiceLineWork::query()
                                ->where('sales_invoice_work_id', Auth::id())
                                ->exists())
                            ->color('success')
                            ->requiresConfirmation()
                            ->action(fn () => $page->storeInvoice()),
                        Action::make('printDraft')
                            ->label('طباعة')
                            ->icon('heroicon-o-printer')
                            ->button()
                            ->color('info')
                            ->visible(fn (): bool => ! $page->isEditMode()
                                && SalesInvoiceLineWork::query()
                                    ->where('sales_invoice_work_id', Auth::id())
                                    ->exists())
                            ->url(fn (): string => route('pdf.sales-work-print-set'))
                            ->openUrlInNewTab(),
                        Action::make('clear')
                            ->label(fn () => $page->isEditMode() ? 'إلغاء' : 'مسح')
                            ->icon(fn () => $page->isEditMode() ? 'heroicon-m-x-mark' : 'heroicon-m-trash')
                            ->button()
                            ->color('danger')
                            ->requiresConfirmation(fn () => ! $page->isEditMode())
                            ->action(fn () => $page->clearDraft()),
                    ]),
                ])
                    ->columns(2)
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'items-center']),
            ]);
    }
}
