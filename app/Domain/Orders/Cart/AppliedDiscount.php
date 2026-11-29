<?php

namespace App\Domain\Orders\Cart;

use App\Domain\Marketing\Models\Discount;

/** The one discount that applies to the cart right now. */
final class AppliedDiscount
{
    public function __construct(
        public readonly Discount $discount,
        /** Money off the products, IVA included (0 for free shipping). */
        public readonly int $amount,
        /** Home delivery costs nothing. */
        public readonly bool $freeShipping,
    ) {}

    public function label(): string
    {
        return $this->discount->label();
    }
}
