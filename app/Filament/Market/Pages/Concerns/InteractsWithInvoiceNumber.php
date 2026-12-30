<?php

namespace App\Filament\Market\Pages\Concerns;

use App\Filament\Market\Support\InvoiceNumberField;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceWork;
use App\Models\SalesInvoice;
use App\Services\Inventory\InvoiceNumberService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Throwable;

trait InteractsWithInvoiceNumber
{
    protected function invoiceNumberModel(): string
    {
        return $this->work instanceof PurchaseInvoiceWork ? PurchaseInvoice::class : SalesInvoice::class;
    }

    protected function nextInvoiceNumber(): int
    {
        return InvoiceNumberService::suggest($this->invoiceNumberModel(), $this->work->getConnectionName());
    }

    protected function prepareDraftInvoiceNumber(): void
    {
        $this->work->invoice_number = $this->nextInvoiceNumber();
        $this->work->save();
    }

    public function syncDraftInvoiceNumber(): void
    {
        if (array_key_exists('invoice_number', $this->headerData)) {
            $this->work->invoice_number = InvoiceNumberService::normalize($this->headerData['invoice_number']);
        }
    }

    protected function refillHeaderKeepingInvoiceNumber(): void
    {
        $data = $this->work->toArray();

        if (array_key_exists('invoice_number', $this->headerData) && $this->work->invoice_number === null) {
            $data['invoice_number'] = $this->headerData['invoice_number'];
        }

        $this->headerForm->fill($data);
    }

    protected function assertDraftInvoiceNumber(): bool
    {
        $raw = $this->headerData['invoice_number'] ?? null;
        $number = InvoiceNumberService::normalize($raw);

        if ($number === null
            && property_exists($this, 'invoice')
            && $this->invoice !== null
            && trim((string) $raw) === (string) $this->invoice->invoice_number) {
            $this->work->invoice_number = $this->invoice->invoice_number;
            $this->work->save();

            return true;
        }

        if ($number === null) {
            Notification::make()
                ->title('يجب إدخال رقم فاتورة صحيح أكبر من صفر')
                ->warning()
                ->send();

            return false;
        }

        $this->work->invoice_number = $number;
        $this->work->save();

        return true;
    }

    protected function handleDuplicateInvoiceNumber(Throwable $exception): bool
    {
        if (! InvoiceNumberService::isDuplicate($exception, $this->invoiceNumberModel())) {
            return false;
        }

        $this->work->refresh();

        $arguments = [
            'number' => (int) $this->work->invoice_number,
            'suggested' => $this->nextInvoiceNumber(),
        ];

        $mounted = $this->getMountedAction();

        if ($mounted?->getName() === 'duplicateInvoiceNumber') {
            $this->mergeMountedActionArguments($arguments);
            $this->getMountedActionSchema()?->fill(['invoice_number' => $arguments['suggested']]);
            $mounted->halt();
        }

        $this->replaceMountedAction('duplicateInvoiceNumber', $arguments);

        return true;
    }

    public function duplicateInvoiceNumberAction(): Action
    {
        return Action::make('duplicateInvoiceNumber')
            ->modalHeading('رقم الفاتورة مستخدم مسبقاً')
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->modalIconColor('warning')
            ->color('warning')
            ->modalWidth(Width::Medium)
            ->modalDescription(fn (array $arguments): string => 'لم يتم حفظ الفاتورة لأن الرقم '
                .($arguments['number'] ?? '').' مستخدم في فاتورة أخرى. '
                .'الرقم المقترح الجديد هو '.($arguments['suggested'] ?? '').'. يمكنك استخدامه أو تعديله ثم إعادة المحاولة.')
            ->fillForm(fn (array $arguments): array => [
                'invoice_number' => $arguments['suggested'] ?? $this->nextInvoiceNumber(),
            ])
            ->schema([
                InvoiceNumberField::required()->autofocus(),
            ])
            ->modalSubmitActionLabel('إعادة محاولة الحفظ')
            ->modalCancelActionLabel('إلغاء')
            ->action(function (array $data): void {
                $number = (int) $data['invoice_number'];
                $this->headerData['invoice_number'] = $number;
                $this->work->invoice_number = $number;
                $this->work->save();

                $this->storeInvoice();
            });
    }
}
