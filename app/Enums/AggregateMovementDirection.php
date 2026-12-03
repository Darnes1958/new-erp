<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AggregateMovementDirection: int implements HasLabel
{
    case Out = 0;
    case In = 1;

    public function getLabel(): string
    {
        return match ($this) {
            self::In => 'وارد',
            self::Out => 'صادر',
        };
    }
}
