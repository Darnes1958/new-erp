<?php

namespace App\Models;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Item extends CompanyModel
{
    protected $fillable = [
        'name',
        'barcode',
        'item_type_id',
        'brand_id',
        'primary_unit_id',
        'secondary_unit_id',
        'has_dual_unit',
        'conversion_factor',
        'default_buy_price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'has_dual_unit' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function primaryUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'primary_unit_id');
    }

    public function secondaryUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'secondary_unit_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ItemPrice::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ItemBarcode::class);
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function delete(): ?bool
    {
        try {
            return DB::connection($this->getConnectionName())->transaction(function (): ?bool {
                if ($this->warehouseStocks()->where(function (Builder $query): void {
                    $query->where('quantity_primary', '>', 0)
                        ->orWhere('quantity_primary', '<', 0)
                        ->orWhere('quantity_secondary', '>', 0)
                        ->orWhere('quantity_secondary', '<', 0);
                })->exists()) {
                    throw new RuntimeException('لا يمكن حذف الصنف لأن له رصيداً');
                }

                $this->barcodes()->delete();
                $this->prices()->delete();
                $this->warehouseStocks()->delete();

                try {
                    return parent::delete();
                } catch (QueryException $exception) {
                    if ($this->isReferenceConflict($exception)) {
                        throw new RuntimeException('لا يمكن حذف الصنف لأنه مستخدم في فواتير أو حركات');
                    }

                    throw $exception;
                }
            });
        } catch (RuntimeException $exception) {
            if (! in_array($exception->getMessage(), [
                'لا يمكن حذف الصنف لأن له رصيداً',
                'لا يمكن حذف الصنف لأنه مستخدم في فواتير أو حركات',
            ], true)) {
                throw $exception;
            }

            Notification::make()
                ->title($exception->getMessage())
                ->warning()
                ->send();

            return false;
        }
    }

    protected function isReferenceConflict(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23000'
            || str_contains($exception->getMessage(), 'REFERENCE constraint');
    }

    public static function resolveBuyPrice(int $itemId, int $paymentMethodId): float
    {
        $price = ItemPrice::query()
            ->where('item_id', $itemId)
            ->where('payment_method_id', $paymentMethodId)
            ->where('price_kind', 'buy')
            ->value('price_primary');

        if ($price !== null && (float) $price > 0) {
            return (float) $price;
        }

        $default = (float) static::query()->whereKey($itemId)->value('default_buy_price');

        return $default > 0 ? $default : 0.0;
    }

    public function buyPriceFor(int $paymentMethodId): float
    {
        return static::resolveBuyPrice($this->id, $paymentMethodId);
    }

    public function sellPriceFor(int $paymentMethodId): float
    {
        if ($this->relationLoaded('prices')) {
            $price = $this->prices->first(
                fn (ItemPrice $price): bool => (int) $price->payment_method_id === $paymentMethodId
                    && $price->price_kind === 'sell',
            );

            return (float) ($price?->price_primary ?? 0);
        }

        return (float) ($this->prices()
            ->where('payment_method_id', $paymentMethodId)
            ->where('price_kind', 'sell')
            ->value('price_primary') ?? 0);
    }
}
