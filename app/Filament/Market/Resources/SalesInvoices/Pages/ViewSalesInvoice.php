<?php

namespace App\Filament\Market\Resources\SalesInvoices\Pages;

use App\Filament\Market\Resources\SalesInvoices\SalesInvoiceResource;
use App\Filament\Market\Support\SalesInvoiceDispatchPrintAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewSalesInvoice extends ViewRecord
{
    protected static string $resource = SalesInvoiceResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing([
            'customer',
            'paymentMethod',
            'warehouse',
            'lines.item',
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('edit_sell')
                ->label('تعديل')
                ->icon('heroicon-m-pencil')
                ->url(fn (): string => EditSell::getUrl(['record' => $this->getRecord()])),
            Action::make('print')
                ->label('طباعة')
                ->icon('heroicon-o-printer')
                ->url(fn (): string => route('pdf.sales-invoice', ['salesInvoice' => $this->getRecord()]))
                ->openUrlInNewTab(),
            SalesInvoiceDispatchPrintAction::make(iconButton: false)
                ->url(fn (): string => route('pdf.sales-dispatch-note', ['salesInvoice' => $this->getRecord()])),
        ];
    }
}
