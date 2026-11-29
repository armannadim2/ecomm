<?php

use App\Domain\Catalog\Actions\PublishProduct;
use App\Domain\Catalog\Actions\SyncScheduledSales;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Orders\Cart\Cart;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

function saleVariant(array $sale = []): ProductVariant
{
    $product = Product::factory()->sellable(priceCents: 2000, stock: 5)->create();
    app(PublishProduct::class)->handle($product);
    $variant = $product->variants()->firstOrFail();
    $variant->forceFill($sale)->save();

    return $variant->fresh();
}

it('starts a sale: the sale price becomes the price and the normal price is shown struck through', function () {
    $variant = saleVariant(['sale_price_cents' => 1500, 'sale_starts_at' => now()->subMinute(), 'sale_ends_at' => now()->addDay(), 'compare_at_price_cents' => 2500]);

    expect(app(SyncScheduledSales::class)->handle())->toBe(['started' => 1, 'ended' => 0]);

    $variant->refresh();
    expect($variant->price_cents)->toBe(1500)
        ->and($variant->compare_at_price_cents)->toBe(2000)
        ->and($variant->sale_original_price_cents)->toBe(2000)
        ->and($variant->sale_original_compare_at_cents)->toBe(2500);

    // Running again changes nothing.
    expect(app(SyncScheduledSales::class)->handle())->toBe(['started' => 0, 'ended' => 0]);
    expect($variant->fresh()->price_cents)->toBe(1500);
});

it('puts the normal prices back when the sale ends and clears the sale', function () {
    $variant = saleVariant(['sale_price_cents' => 1500, 'sale_starts_at' => now()->subHour(), 'sale_ends_at' => now()->addHour(), 'compare_at_price_cents' => 2500]);
    app(SyncScheduledSales::class)->handle();

    $this->travel(2)->hours();
    expect(app(SyncScheduledSales::class)->handle())->toBe(['started' => 0, 'ended' => 1]);

    $variant->refresh();
    expect($variant->price_cents)->toBe(2000)
        ->and($variant->compare_at_price_cents)->toBe(2500)
        ->and($variant->sale_price_cents)->toBeNull()
        ->and($variant->sale_ends_at)->toBeNull()
        ->and($variant->sale_original_price_cents)->toBeNull();
});

it('waits for a future start and ignores a sale price that is not lower', function () {
    $later = saleVariant(['sale_price_cents' => 1500, 'sale_starts_at' => now()->addDay()]);
    $notLower = saleVariant(['sale_price_cents' => 2500]);

    expect(app(SyncScheduledSales::class)->handle())->toBe(['started' => 0, 'ended' => 0]);
    expect($later->fresh()->price_cents)->toBe(2000)->and($notLower->fresh()->price_cents)->toBe(2000);

    $this->travel(2)->days();
    expect(app(SyncScheduledSales::class)->handle()['started'])->toBe(1);
    expect($later->fresh()->price_cents)->toBe(1500);
});

it('follows a changed sale price while the sale runs and ends it when staff remove the price', function () {
    $variant = saleVariant(['sale_price_cents' => 1500]);
    app(SyncScheduledSales::class)->handle();

    $variant->refresh()->forceFill(['sale_price_cents' => 1200])->save();
    app(SyncScheduledSales::class)->handle();
    expect($variant->fresh()->price_cents)->toBe(1200)->and($variant->fresh()->sale_original_price_cents)->toBe(2000);

    $variant->refresh()->forceFill(['sale_price_cents' => null])->save();
    expect(app(SyncScheduledSales::class)->handle()['ended'])->toBe(1);
    expect($variant->fresh()->price_cents)->toBe(2000);
});

it('sells at the sale price in the cart and runs from the scheduler command', function () {
    $variant = saleVariant(['sale_price_cents' => 1500]);
    artisan('catalog:sync-sales')->assertSuccessful();

    post('/cesta', ['variant' => $variant->ulid]);
    expect(app(Cart::class)->totals()->subtotal)->toBe(1500)->and(app(Cart::class)->totals()->savings)->toBe(500);
    get('/cesta')->assertOk();
});
