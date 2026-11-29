<?php

use App\Domain\Catalog\Actions\PublishProduct;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Favourites;
use App\Domain\Customers\Models\Customer;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

function favouriteProduct(string $name = 'Sartén'): Product
{
    $product = Product::factory()->sellable(priceCents: 1500, stock: 3)->create(['name' => $name]);
    app(PublishProduct::class)->handle($product);

    return $product->fresh();
}

it('lets a guest toggle favourites, kept in the session', function () {
    $a = favouriteProduct('Sartén');
    $b = favouriteProduct('Olla');

    postJson(route('favourites.toggle', $a->ulid))->assertOk()->assertJson(['favourite' => true, 'count' => 1]);
    postJson(route('favourites.toggle', $b->ulid))->assertOk()->assertJson(['favourite' => true, 'count' => 2]);

    getJson(route('favourites.ids'))->assertOk()->assertExactJson(['ids' => [$b->ulid, $a->ulid], 'count' => 2])
        ->assertHeader('Cache-Control', 'no-store, private');

    postJson(route('favourites.toggle', $a->ulid))->assertJson(['favourite' => false, 'count' => 1]);
    get(route('store.favourites'))->assertOk()->assertSee('Olla')->assertDontSee('Sartén');
});

it('works without JavaScript: the heart form posts and goes back', function () {
    $product = favouriteProduct();

    post(route('favourites.toggle', $product->ulid), [], ['Referer' => route('store.product', $product->slug)])
        ->assertRedirect(route('store.product', $product->slug))
        ->assertSessionHas('status');
    expect(app(Favourites::class)->has($product->ulid))->toBeTrue();
});

it('shows the heart on product cards and the product page, with the list read in the browser', function () {
    $product = favouriteProduct();

    get(route('store.product', $product->slug))->assertOk()->assertSee(route('favourites.toggle', $product->ulid), false);
    get(route('store.home'))->assertOk()->assertSee('$store.fav.ensure', false);
});

it('keeps customer favourites on the account and merges the guest list at login', function () {
    $guestOne = favouriteProduct('Taza');
    $guestTwo = favouriteProduct('Plato');
    $mine = favouriteProduct('Jarra');

    $customer = Customer::factory()->create(['password' => 'secret-pass-123']);
    actingAs($customer, 'web');
    postJson(route('favourites.toggle', $mine->ulid))->assertJson(['favourite' => true]);
    auth('web')->logout();

    // As a guest: two hearts, then log in.
    postJson(route('favourites.toggle', $guestOne->ulid));
    postJson(route('favourites.toggle', $guestTwo->ulid));
    post('/cuenta/acceder', ['email' => $customer->email, 'password' => 'secret-pass-123'])->assertRedirect();

    $ids = app(Favourites::class)->ids();
    expect($ids)->toHaveCount(3)->toContain($mine->ulid, $guestOne->ulid, $guestTwo->ulid)
        ->and($ids[0])->toBe($guestTwo->ulid); // the newest heart stays on top
    expect(session('favourites'))->toBeNull();
});

it('does not accept unpublished products', function () {
    $draft = Product::factory()->create();

    postJson(route('favourites.toggle', $draft->ulid))->assertNotFound();
    postJson(route('favourites.toggle', 'no-existe'))->assertNotFound();
});

it('only lists published products on the favourites page', function () {
    $product = favouriteProduct('Cuchillo');
    postJson(route('favourites.toggle', $product->ulid));
    $product->forceFill(['status' => ProductStatus::Draft])->save();

    get(route('store.favourites'))->assertOk()->assertDontSee('Cuchillo')->assertSee('Todavía no tienes favoritos');
});

it('serves the quick view fragment for published products only (STORE-05)', function () {
    $product = favouriteProduct('Sartén grande');

    get(route('store.product.quick', $product->slug))->assertOk()
        ->assertSee('Sartén grande')->assertSee(route('cart.add'), false)->assertSee(route('store.product', $product->slug), false);

    $draft = Product::factory()->create(['name' => 'Borrador']);
    get(route('store.product.quick', $draft->slug))->assertNotFound();

    get(route('store.home'))->assertOk()->assertSee('store.quick.show', false);
});
