<?php

namespace App\Filament\Market\Support;

use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Services\Inventory\SalesInvoiceFieldUpdateService;
use App\Support\Authz;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use RuntimeException;
use Throwable;

final class SalesInvoiceFieldEditActions
{
    public static function customer(): Action
    {
        return self::base('edit_customer', 'تعديل الزبون')
            ->fillForm(fn (SalesInvoice $record): array => [
                'customer_id' => $record->customer_id,
            ])
            ->schema([
                Select::make('customer_id')
                    ->label('الزبون')
                    ->searchable()
                    ->required()
                    ->getSearchResultsUsing(fn (string $search): array => Customer::query()
                        ->where('name', 'like', '%'.$search.'%')
                        ->orderBy('name')
                        ->limit(50)
                        ->pluck('name', 'id')
                        ->all())
                    ->getOptionLabelUsing(fn ($value): ?string => Customer::query()->whereKey($value)->value('name')),
            ])
            ->action(function (SalesInvoice $record, array $data): void {
                self::run(fn (): ?string => app(SalesInvoiceFieldUpdateService::class)
                    ->updateCustomer($record, (int) $data['customer_id']));
            });
    }

    public static function invoiceDate(): Action
    {
        return self::base('edit_invoice_date', 'تعديل التاريخ')
            ->fillForm(fn (SalesInvoice $record): array => [
                'invoice_date' => $record->invoice_date?->toDateString(),
            ])
            ->schema([
                DatePicker::make('invoice_date')
                    ->label('التاريخ')
                    ->required(),
            ])
            ->action(function (SalesInvoice $record, array $data): void {
                self::run(fn (): ?string => app(SalesInvoiceFieldUpdateService::class)
                    ->updateInvoiceDate($record, (string) $data['invoice_date']));
            });
    }

    public static function extraCost(): Action
    {
        return self::base('edit_extra_cost', 'تعديل التكاليف الإضافية')
            ->fillForm(fn (SalesInvoice $record): array => [
                'extra_cost' => $record->extra_cost,
            ])
            ->schema([
                TextInput::make('extra_cost')
                    ->label('تكاليف إضافية')
                    ->numeric()
                    ->minValue(0)
                    ->required(),
            ])
            ->action(function (SalesInvoice $record, array $data): void {
                self::run(fn (): ?string => app(SalesInvoiceFieldUpdateService::class)
                    ->updateExtraCost($record, (float) $data['extra_cost']));
            });
    }

    public static function discount(): Action
    {
        return self::base('edit_discount', 'تعديل الخصم')
            ->fillForm(fn (SalesInvoice $record): array => [
                'discount' => $record->discount,
            ])
            ->schema([
                TextInput::make('discount')
                    ->label('خصم')
                    ->numeric()
                    ->minValue(0)
                    ->required(),
            ])
            ->action(function (SalesInvoice $record, array $data): void {
                self::run(fn (): ?string => app(SalesInvoiceFieldUpdateService::class)
                    ->updateDiscount($record, (float) $data['discount']));
            });
    }

    protected static function base(string $name, string $heading): Action
    {
        return Action::make($name)
            ->label($heading)
            ->modalHeading($heading)
            ->modalSubmitActionLabel('حفظ')
            ->modalCancelActionLabel('إلغاء')
            ->visible(fn (): bool => Authz::can('تعديل مبيعات'));
    }

    /**
     * @param  callable(): ?string  $callback
     */
    protected static function run(callable $callback): void
    {
        try {
            $error = $callback();
        } catch (RuntimeException $exception) {
            Notification::make()->title($exception->getMessage())->warning()->send();

            throw $exception;
        } catch (Throwable $exception) {
            Notification::make()->title('تعذر حفظ التعديل')->danger()->send();

            throw $exception;
        }

        if ($error !== null) {
            Notification::make()->title($error)->warning()->send();

            throw new RuntimeException($error);
        }

        Notification::make()->title('تم حفظ التعديل')->success()->send();
    }
}
