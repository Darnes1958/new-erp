<?php

namespace App\Filament\Market\Resources\SalesInvoices\Tables;

use App\Filament\Market\Resources\SalesInvoices\Pages\EditSell;
use App\Filament\Market\Resources\SalesInvoices\Pages\SalesReturnEntry;
use App\Filament\Market\Support\SalesInvoiceDispatchPrintAction;
use App\Filament\Market\Support\SalesInvoicePurchaseDetailsAction;
use App\Filament\Market\Support\SalesInvoiceViewModalAction;
use App\Models\SalesInvoice;
use App\Services\Inventory\SalesInvoiceCancelService;
use App\Support\Authz;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesInvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('الرقم')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('customer.name')
                    ->label('الزبون')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('invoice_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('extra_cost')
                    ->label('التكاليف الإضافية')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('discount')
                    ->label('الخصم')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('grand_total')
                    ->label('الإجمالي')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('amount_paid')
                    ->label('المدفوع')
                    ->numeric(3),
                TextColumn::make('balance')
                    ->label('الباقي')
                    ->numeric(3),
                TextColumn::make('warehouse.name')
                    ->label('المخزن')
                    ->toggleable(),
                TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->limit(40)
                    ->wrap()
                    ->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->striped()
            ->filters([
                SelectFilter::make('customer_id')
                    ->label('الزبون')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('warehouse_id')
                    ->label('المخزن')
                    ->relationship('warehouse', 'name'),
                TernaryFilter::make('is_retail')
                    ->label('بيع قطاعي')
                    ->placeholder('الكل')
                    ->trueLabel('قطاعي')
                    ->falseLabel('جملة'),
                Filter::make('invoice_date')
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
                                fn (Builder $query, $date): Builder => $query->whereDate('invoice_date', '>=', $date),
                            )
                            ->when(
                                $data['date_to'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('invoice_date', '<=', $date),
                            );
                    }),
            ])
            ->recordActions([
                SalesInvoiceViewModalAction::make(),
                SalesInvoicePurchaseDetailsAction::make(),
                Action::make('print')
                    ->label('طباعة')
                    ->icon('heroicon-o-printer')
                    ->iconButton()
                    ->url(fn ($record): string => route('pdf.sales-invoice', ['salesInvoice' => $record]))
                    ->openUrlInNewTab(),
                SalesInvoiceDispatchPrintAction::make(),
                Action::make('edit_sell')
                    ->label('تعديل')
                    ->icon('heroicon-m-pencil')
                    ->iconButton()
                    ->color('info')
                    ->visible(fn (): bool => Authz::can('تعديل مبيعات'))
                    ->url(fn ($record): string => EditSell::getUrl(['record' => $record])),
                Action::make('sales_return')
                    ->label('ترجيع')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->iconButton()
                    ->color('primary')
                    ->tooltip('ترجيع')
                    ->visible(fn (): bool => Authz::can('ادخال ترجيع مبيعات', 'الغاء ترجيع مبيعات'))
                    ->url(fn ($record): string => SalesReturnEntry::getUrl(['record' => $record])),
                DeleteAction::make()
                    ->iconButton()
                    ->visible(fn (SalesInvoice $record): bool => Authz::can('الغاء مبيعات') && $record->canBeDeleted())
                    ->modalHeading('إلغاء فاتورة المبيعات')
                    ->modalDescription(fn (SalesInvoice $record): string => $record->canCancelLinkedReceiptsWithInvoice() && $record->hasLinkedReceipts()
                        ? 'هذه فاتورة مبيعات عامة مسددة. سيتم إلغاء إيصال القبض المرتبط بها مع الفاتورة في نفس العملية.'
                        : 'هل أنت متأكد من إلغاء هذه الفاتورة؟')
                    ->modalSubmitActionLabel('تأكيد الإلغاء')
                    ->before(function (SalesInvoice $record): void {
                        try {
                            $record->assertCanBeDeleted();
                        } catch (\RuntimeException $exception) {
                            Notification::make()
                                ->title($exception->getMessage())
                                ->warning()
                                ->send();

                            throw $exception;
                        }
                    })
                    ->using(fn (SalesInvoice $record) => app(SalesInvoiceCancelService::class)->cancel($record)),
            ]);
    }
}
