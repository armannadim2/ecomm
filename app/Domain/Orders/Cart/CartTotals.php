<?php

namespace App\Domain\Orders\Cart;

use App\Domain\Orders\Enums\ShippingZone;

/** Cart amounts in cents, IVA included. */
final class CartTotals
{
    public function __construct(
        public readonly int $itemCount,
        /** Products, before any coupon or automatic discount. */
        public readonly int $subtotal,
        public readonly int $savings,
        public readonly int $shipping,
        public readonly int $tax,
        /** Amount still needed for free home delivery (0 = already free or not applicable). */
        public readonly int $missingForFreeDelivery,
        /** Home delivery zone the shipping price is for (null = pickup). */
        public readonly ?ShippingZone $zone = null,
        /** Coupon or automatic discount taken off the products. */
        public readonly int $discount = 0,
        /** The discount applied (coupon or automatic), if any. */
        public readonly ?AppliedDiscount $applied = null,
    ) {}

    /** Products after the discount. */
    public function net(): int
    {
        return $this->subtotal - $this->discount;
    }

    public function total(): int
    {
        return $this->net() + $this->shipping;
    }

    public function taxBase(): int
    {
        return $this->total() - $this->tax;
    }
}
