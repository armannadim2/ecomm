<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\ProductVariant;

/**
 * MKT-03: scheduled sale prices. Runs every minute (catalog:sync-sales).
 *
 * When a sale starts, the variant's price becomes the sale price and the normal price moves to "precio anterior"
 * (so the storefront shows it struck through); the originals are remembered. When it ends (or staff remove the
 * sale price) they are put back. Because the price really changes, carts, orders, invoices, the API and the
 * exports all keep working without knowing about sales.
 *
 * While a sale runs, the sale price field is the one to edit: the price follows it.
 *
 * @return array{started: int, ended: int}
 */
class SyncScheduledSales
{
    public function handle(): array
    {
        $started = 0;
        $ended = 0;

        // 1. Sales that are over, or whose sale price staff removed: put the normal prices back.
        ProductVariant::query()->with('product')
            ->whereNotNull('sale_original_price_cents')
            ->where(fn ($q) => $q->whereNull('sale_price_cents')->orWhere('sale_ends_at', '<=', now()))
            ->each(function (ProductVariant $variant) use (&$ended) {
                $variant->forceFill([
                    'price_cents' => $variant->sale_original_price_cents,
                    'compare_at_price_cents' => $variant->sale_original_compare_at_cents,
                    'sale_original_price_cents' => null,
                    'sale_original_compare_at_cents' => null,
                ]);

                // A finished sale is cleared; with no sale price there is nothing to keep either.
                if ($variant->sale_price_cents === null || $variant->sale_ends_at?->isPast()) {
                    $variant->forceFill(['sale_price_cents' => null, 'sale_starts_at' => null, 'sale_ends_at' => null]);
                }

                $variant->save();
                $ended++;
            });

        // 2. Sales running now whose price edit has not been applied yet (staff changed the sale price).
        ProductVariant::query()->with('product')
            ->whereNotNull('sale_original_price_cents')
            ->whereNotNull('sale_price_cents')
            ->whereColumn('price_cents', '!=', 'sale_price_cents')
            ->each(fn (ProductVariant $variant) => $variant->forceFill(['price_cents' => $variant->sale_price_cents])->save());

        // 3. Sales that should be running and are not: start them.
        ProductVariant::query()->with('product')
            ->whereNotNull('sale_price_cents')
            ->whereNull('sale_original_price_cents')
            ->where(fn ($q) => $q->whereNull('sale_starts_at')->orWhere('sale_starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('sale_ends_at')->orWhere('sale_ends_at', '>', now()))
            ->each(function (ProductVariant $variant) use (&$started) {
                // A sale price that is not lower than the price would not be a sale.
                if ($variant->sale_price_cents >= $variant->price_cents) {
                    return;
                }

                $variant->forceFill([
                    'sale_original_price_cents' => $variant->price_cents,
                    'sale_original_compare_at_cents' => $variant->compare_at_price_cents,
                    'compare_at_price_cents' => $variant->price_cents,
                    'price_cents' => $variant->sale_price_cents,
                ])->save();
                $started++;
            });

        return ['started' => $started, 'ended' => $ended];
    }
}
