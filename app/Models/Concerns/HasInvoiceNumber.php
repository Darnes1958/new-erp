<?php

namespace App\Models\Concerns;

use App\Services\Inventory\InvoiceNumberService;
use Illuminate\Database\Eloquent\Model;

trait HasInvoiceNumber
{
    protected static function bootHasInvoiceNumber(): void
    {
        static::saving(function (Model $invoice): void {
            if ($invoice->exists && ! $invoice->isDirty('invoice_number')) {
                return;
            }

            if (! $invoice->exists && $invoice->getAttribute('invoice_number') === null) {
                // Invoices created internally (transfers, stock counts, FIFO layers).
                $invoice->setAttribute(
                    'invoice_number',
                    InvoiceNumberService::suggest($invoice::class, $invoice->getConnectionName()),
                );
            }

            $number = $invoice->getAttribute('invoice_number');
            if ($number === null) {
                return;
            }

            InvoiceNumberService::assertAvailable(
                $invoice::class,
                (int) $number,
                $invoice->getConnectionName(),
                $invoice->exists ? (int) $invoice->getKey() : null,
            );
        });
    }
}
