<?php

namespace App\Services\Inventory;

use App\Exceptions\DuplicateInvoiceNumberException;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class InvoiceNumberService
{
    public const MAX = 999999999999999;

    /**
     * @param  class-string<Model>  $model
     */
    public static function suggest(string $model, ?string $connection = null): int
    {
        $max = (int) self::query($model, $connection)->max('invoice_number');

        return $max + 1;
    }

    public static function normalize(mixed $value): ?int
    {
        $value = trim((string) $value);
        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        if (! preg_match('/^\d{1,15}$/', $value) || (int) $value < 1) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function assertAvailable(string $model, int $number, ?string $connection = null, ?int $ignoreId = null): void
    {
        if ($number < 1 || $number > self::MAX) {
            throw new RuntimeException('رقم الفاتورة غير صالح.');
        }

        $taken = self::query($model, $connection)
            ->where('invoice_number', $number)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($taken) {
            throw new DuplicateInvoiceNumberException($number, $model);
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function isDuplicate(Throwable $exception, string $model): bool
    {
        if ($exception instanceof DuplicateInvoiceNumberException) {
            return $exception->model === $model;
        }

        return $exception instanceof UniqueConstraintViolationException
            && str_contains($exception->getMessage(), (new $model)->getTable().'_invoice_number_unique');
    }

    public static function applyChange(Model $invoice, mixed $value): void
    {
        $number = self::normalize($value);

        if ($number !== null && $number !== (int) $invoice->getAttribute('invoice_number')) {
            $invoice->update(['invoice_number' => $number]);
        }
    }

    public static function changeDetails(int $old, int $new): ?string
    {
        return $old === $new ? null : 'رقم الفاتورة القديم: '.$old.' — رقم الفاتورة الجديد: '.$new;
    }

    public static function sales(int|string|null $id, ?string $connection = null): int|string|null
    {
        return self::resolve(SalesInvoice::class, $id, $connection);
    }

    public static function purchase(int|string|null $id, ?string $connection = null): int|string|null
    {
        return self::resolve(PurchaseInvoice::class, $id, $connection);
    }

    /**
     * @param  class-string<Model>  $model
     */
    protected static function resolve(string $model, int|string|null $id, ?string $connection): int|string|null
    {
        if ($id === null || $id === '') {
            return $id;
        }

        $number = self::query($model, $connection)->where('id', $id)->value('invoice_number');

        return $number !== null ? (int) $number : $id;
    }

    /**
     * @param  class-string<Model>  $model
     */
    protected static function query(string $model, ?string $connection): Builder
    {
        $instance = new $model;

        return DB::connection($connection ?? $instance->getConnectionName())->table($instance->getTable());
    }
}
