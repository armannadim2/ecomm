<?php

namespace App\Domain\Marketing\Enums;

use Filament\Support\Contracts\HasLabel;

enum DiscountType: string implements HasLabel
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case FreeShipping = 'free_shipping';

    public function getLabel(): string
    {
        return match ($this) {
            self::Percent => 'Porcentaje (%)',
            self::Fixed => 'Importe fijo (€)',
            self::FreeShipping => 'Envío gratis',
        };
    }
}
