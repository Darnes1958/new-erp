<?php

namespace App\Filament\Market\Support;

use App\Services\Inventory\InvoiceNumberService;
use Closure;
use Filament\Forms\Components\TextInput;

class InvoiceNumberField
{
    public static function header(object $page): TextInput
    {
        return TextInput::make('invoice_number')
            ->id('invoice_number')
            ->label('رقم الفاتورة')
            ->columnSpan(2)
            ->inlineLabel()
            ->markAsRequired()
            ->extraInputAttributes(['inputmode' => 'numeric', 'dir' => 'ltr'])
            ->live(onBlur: true)
            ->afterStateUpdated(function () use ($page): void {
                $page->syncDraftInvoiceNumber();
                $page->work->save();
            })
            ->dehydrateStateUsing(fn (mixed $state): ?int => InvoiceNumberService::normalize($state));
    }

    public static function required(): TextInput
    {
        return TextInput::make('invoice_number')
            ->label('رقم الفاتورة')
            ->extraInputAttributes(['inputmode' => 'numeric', 'dir' => 'ltr'])
            ->required()
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (InvoiceNumberService::normalize($value) === null) {
                    $fail('أدخل رقم فاتورة صحيحاً أكبر من صفر.');
                }
            })
            ->dehydrateStateUsing(fn (mixed $state): ?int => InvoiceNumberService::normalize($state));
    }
}
