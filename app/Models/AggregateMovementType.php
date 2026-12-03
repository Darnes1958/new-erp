<?php

namespace App\Models;

use App\Enums\AggregateMovementDirection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AggregateMovementType extends CompanyModel
{
    protected $fillable = [
        'code',
        'name',
        'direction',
        'is_system',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'direction' => AggregateMovementDirection::class,
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AggregateMovementType $type): void {
            if (! filled($type->code)) {
                $type->code = 'user-'.Str::lower((string) Str::ulid());
            }
        });
    }

    public function movements(): HasMany
    {
        return $this->hasMany(AggregateBankMovement::class, 'movement_type_id');
    }

    public static function idForCode(string $code): int
    {
        $id = static::query()->where('code', $code)->value('id');

        if (! $id) {
            throw new \RuntimeException("نوع الحركة [{$code}] غير موجود.");
        }

        return (int) $id;
    }
}
