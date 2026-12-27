<?php

namespace App\Support;

use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;

class SalesPaymentFilter
{
    public const OPTIONS = [
        'all' => 'الكل',
        'cash' => 'نقداً',
        'credit' => 'آجلة',
        'installment' => 'تقسيط',
    ];

    public static function apply(Builder $query, string $filter): Builder
    {
        if ($filter === 'all' || ! array_key_exists($filter, self::OPTIONS)) {
            return $query;
        }

        $groups = [
            'cash' => [],
            'credit' => [],
            'installment' => [],
        ];

        foreach (PaymentMethod::query()->get(['id', 'name', 'code']) as $method) {
            $category = self::category((string) $method->name, (string) $method->code);

            if ($category !== null) {
                $groups[$category][] = (int) $method->id;
            }
        }

        // Companies without a dedicated credit method use the existing
        // definition of credit sales: non-installment invoices with a balance.
        if ($filter === 'credit' && $groups['credit'] === []) {
            $query->where('sales_invoices.balance', '!=', 0);

            if ($groups['installment'] !== []) {
                $query->where(function (Builder $query) use ($groups): void {
                    $query->whereNull('sales_invoices.payment_method_id')
                        ->orWhereNotIn('sales_invoices.payment_method_id', $groups['installment']);
                });
            }

            return $query;
        }

        return $query->whereIn('sales_invoices.payment_method_id', $groups[$filter]);
    }

    private static function category(string $name, string $code): ?string
    {
        $name = self::normalize($name);
        $code = self::normalize($code);

        $creditNames = [
            'اجل', 'اجله', 'اجلي', 'الاجل', 'الاجله', 'بالاجل', 'بالاجله',
            'لاجل', 'مؤجل', 'مؤجله', 'موجل', 'موجله', 'credit', 'deferred',
        ];

        // Some companies rename the bank method to credit while retaining its old code.
        foreach (explode(' ', $name) as $word) {
            if (in_array($word, $creditNames, true)) {
                return 'credit';
            }
        }

        if (in_array($code, $creditNames, true)) {
            return 'credit';
        }

        if ($code === 'cash') {
            return 'cash';
        }

        if (in_array($code, ['installment', 'installments'], true)) {
            return 'installment';
        }

        if (in_array($name, ['نقدا', 'نقدي', 'نقد', 'نقديه', 'cash'], true)) {
            return 'cash';
        }

        if (in_array($name, ['تقسيط', 'بالتقسيط', 'اقساط', 'بالاقساط', 'installment', 'installments'], true)) {
            return 'installment';
        }

        return null;
    }

    private static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value) ?? $value;
        $value = str_replace(['أ', 'إ', 'آ', 'ٱ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ا', 'ه', 'ي'], $value);

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
}
