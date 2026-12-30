<?php

namespace App\Filament\Market\Resources\CustomerReceipts\Tables;

use App\Enums\ReceiptTransactionKind;
use App\Models\CustomerReceipt;
use App\Services\Payments\CustomerReceiptService;
use App\Services\Pdf\PaymentReceiptVoucherPdfService;
use App\Support\PdfDownload;
use App\Support\ErpNumber;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CustomerReceiptsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('الرقم')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('receipt_date')
                    ->label('التاريخ')
                    ->date()
                    ->sortable(),
                TextColumn::make('customer.name')
                    ->label('الزبون')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('paymentMethod.name')
                    ->label('طريقة الدفع')
                    ->description(fn (CustomerReceipt $record): ?string => $record->bankAccount?->name ?? $record->cashBox?->name),
                TextColumn::make('transaction_kind')
                    ->label('البيان')
                    ->badge(),
                TextColumn::make('warehouse.name')
                    ->label('المخزن')
                    ->toggleable(),
                TextColumn::make('salesInvoice.invoice_number')
                    ->label('رقم الفاتورة')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('amount')
                    ->label('المبلغ')
                    ->formatStateUsing(fn ($state): string => ErpNumber::money($state))
                    ->sortable(),
                TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('customer_id')
                    ->label('زبون معين')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('warehouse_id')
                    ->label('مخزن معين')
                    ->relationship('warehouse', 'name'),
                Filter::make('invoice_receipts')
                    ->label('إيصالات فاتورة')
                    ->query(fn (Builder $query): Builder => $query->whereIn('transaction_kind', [
                        ReceiptTransactionKind::InvoiceCollection->value,
                        ReceiptTransactionKind::InvoicePayment->value,
                    ])),
                Filter::make('collections')
                    ->label('إيصالات قبض')
                    ->query(fn (Builder $query): Builder => $query->where('transaction_kind', ReceiptTransactionKind::Collection->value)),
                Filter::make('payments')
                    ->label('إيصالات دفع')
                    ->query(fn (Builder $query): Builder => $query->where('transaction_kind', ReceiptTransactionKind::Payment->value)),
                Filter::make('receipt_date')
                    ->label('التاريخ')
                    ->schema([
                        DatePicker::make('date_from')
                            ->label('من تاريخ'),
                        DatePicker::make('date_to')
                            ->label('إلى تاريخ'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['date_from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('receipt_date', '>=', $date),
                            )
                            ->when(
                                $data['date_to'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('receipt_date', '<=', $date),
                            );
                    }),
            ])
            ->recordActions([
                Action::make('printVoucher')
                    ->label('طباعة')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->iconButton()
                    ->color('info')
                    ->action(fn (CustomerReceipt $record) => PdfDownload::streamed(
                        app(PaymentReceiptVoucherPdfService::class)->customerReceipt($record),
                    )),
                EditAction::make()
                    ->visible(fn (): bool => \App\Support\Authz::can('تعديل ايصالات زبائن', 'تعديل ايصالات قبض')),
                DeleteAction::make()
                    ->visible(fn (): bool => \App\Support\Authz::can('الغاء ايصالات زبائن', 'االغاء ايصالات زبائن', 'الغاء ايصالات قبض'))
                    ->after(function (CustomerReceipt $record): void {
                        app(CustomerReceiptService::class)->afterDeleted($record);
                    }),
            ]);
    }
}
