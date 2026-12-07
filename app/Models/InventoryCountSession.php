<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class InventoryCountSession extends CompanyModel
{
    protected $fillable = [
        'title',
        'notes',
        'year',
        'is_active',
        'ended_at',
        'posted_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'ended_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (InventoryCountSession $session): void {
            if (static::openSessionId() !== null) {
                throw new RuntimeException('توجد جلسة جرد لم تُرحَّل بعد');
            }
        });

        static::saving(function (InventoryCountSession $session): void {
            if ($session->posted_at !== null) {
                $session->is_active = false;
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryCountLine::class);
    }

    public static function activeSessionId(): ?int
    {
        return static::query()
            ->where('is_active', true)
            ->whereNull('posted_at')
            ->orderByDesc('id')
            ->value('id');
    }

    public static function openSessionId(): ?int
    {
        return static::query()
            ->whereNull('posted_at')
            ->orderByDesc('id')
            ->value('id');
    }
}
