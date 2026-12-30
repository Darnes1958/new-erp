<?php

namespace App\Filament\Market\Support;

use App\Filament\Market\Resources\SalesInvoices\Pages\EditSell;
use App\Filament\Market\Resources\SalesInvoices\Schemas\SalesInvoiceInfolist;
use App\Models\CustomerLedgerEntry;
use App\Models\SalesInvoice;
use App\Support\Authz;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;

final class SalesInvoiceViewModalAction
{
    public static function make(string $name = 'view'): Action
    {
        return Action::make($name)
            ->label('عرض')
            ->icon('heroicon-o-eye')
            ->iconButton()
            ->color('gray')
            ->tooltip('عرض')
            ->modalHeading(fn (Model $record): string => 'فاتورة بيع رقم '.\App\Services\Inventory\InvoiceNumberService::sales(self::invoiceId($record), $record->getConnectionName()))
            ->modalWidth(Width::Screen)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('إغلاق')
            ->disabledSchema()
            ->schema(fn (Schema $schema): Schema => SalesInvoiceInfolist::configure($schema))
            ->mountUsing(function (?Schema $schema, Model $record): void {
                $invoice = static::invoice($record);

                $schema?->record($invoice)->model($invoice)->fill();
            })
            ->extraModalFooterActions(fn (Model $record): array => self::footerActions($record));
    }

    /**
     * @return array<int, Action>
     */
    protected static function footerActions(Model $record): array
    {
        $invoiceId = self::invoiceId($record);

        return [
            Action::make('edit_sell')
                ->label('تعديل')
                ->icon('heroicon-m-pencil')
                ->color('info')
                ->visible(fn (): bool => Authz::can('تعديل مبيعات'))
                ->url(fn (): string => EditSell::getUrl(['record' => $invoiceId])),
            Action::make('print')
                ->label('طباعة')
                ->icon('heroicon-o-printer')
                ->url(fn (): string => route('pdf.sales-invoice', ['salesInvoice' => $invoiceId]))
                ->openUrlInNewTab(),
            Action::make('printDispatch')
                ->label('إذن صرف')
                ->icon('heroicon-o-archive-box')
                ->color('warning')
                ->url(fn (): string => route('pdf.sales-dispatch-note', ['salesInvoice' => $invoiceId]))
                ->openUrlInNewTab(),
        ];
    }

    protected static function invoice(Model $record): ?SalesInvoice
    {
        if ($record instanceof SalesInvoice) {
            return $record->loadMissing(['customer', 'paymentMethod', 'warehouse', 'lines.item']);
        }

        return SalesInvoice::query()
            ->with(['customer', 'paymentMethod', 'warehouse', 'lines.item'])
            ->find(self::invoiceId($record));
    }

    protected static function invoiceId(Model $record): int|string
    {
        if ($record instanceof CustomerLedgerEntry) {
            return $record->id;
        }

        return $record->getKey();
    }
}
