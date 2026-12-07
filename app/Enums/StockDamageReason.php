<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StockDamageReason: string implements HasLabel
{
    case Damaged = 'damaged';
    case Expired = 'expired';
    case Broken = 'broken';

    public function getLabel(): string
    {
        return match ($this) {
            self::Damaged => 'تالف',
            self::Expired => 'منتهي الصلاحية',
            self::Broken => 'كسر',
        };
    }
}
