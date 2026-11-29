<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Invoices\Models\Invoice;
use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Marketing\Models\Discount;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Mail\AbandonedCartReminder;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Settings\CheckoutSettings;
use App\Domain\Payments\Settings\PaymentSettings;
use App\Domain\Staff\Models\Staff;
use App\Filament\Resources\Discounts\Pages\CreateDiscount;
use App\Filament\Resources\Discounts\Pages\ListDiscounts;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    Mail::fake();
    Discount::query()->forceDelete(); // drops the TOTSPRING coupon created by the migration
});

function coupon(array $overrides = []): Discount
{
    $used = $overrides['times_used'] ?? 0;
    unset($overrides['times_used']); // not mass-assignable on purpose

    return tap(Discount::query()->create($overrides + [
        'name' => 'Primavera', 'code' => 'TOTSPRING', 'type' => DiscountType::Percent, 'percent' => 10,
    ]), fn (Discount $d) => $used ? $d->forceFill(['times_used' => $used])->save() : null);
}

function addToCart(int $price = 2000, int $stock = 10): void
{
    post('/cesta', ['variant' => cartProduct($price, stock: $stock)->variants->first()->ulid]);
}

it('applies a percent coupon in the cart and stores it on the order', function () {
    $discount = coupon();
    addToCart(2000);

    post('/cesta/cupon', ['code' => ' totspring '])->assertRedirect(route('cart.show'));
    get('/cesta')->assertOk()->assertSee('Cupón TOTSPRING');

    post('/cesta/confirmar', pickupCheckout())->assertRedirect();
    $order = Order::query()->sole();

    expect($order->subtotal_cents)->toBe(2000)
        ->and($order->discount_cents)->toBe(200)
        ->and($order->total_cents)->toBe(1800)
        ->and($order->coupon_code)->toBe('TOTSPRING')
        ->and($order->discount_id)->toBe($discount->id)
        ->and($order->items->sole()->line_total_cents)->toBe(1800)
        ->and($order->items->sole()->discount_cents)->toBe(200)
        // IVA is taken from what was really paid (21 % included in 18,00 €).
        ->and($order->tax_cents)->toBe(312)
        ->and($discount->fresh()->times_used)->toBe(1);
    get(route('cart.show'))->assertDontSee('Cupón TOTSPRING'); // the cart (and its coupon) was emptied
});

it('rejects unknown, expired, exhausted and too-small coupons with a clear message', function () {
    addToCart(2000);

    post('/cesta/cupon', ['code' => 'NOEXISTE'])->assertSessionHasErrors(['coupon' => 'Ese código no existe. Revísalo e inténtalo de nuevo.']);

    coupon(['code' => 'VIEJO', 'ends_at' => now()->subDay()]);
    post('/cesta/cupon', ['code' => 'VIEJO'])->assertSessionHasErrors(['coupon' => 'Este código ha caducado.']);

    coupon(['code' => 'MIN50', 'min_subtotal_cents' => 5000]);
    post('/cesta/cupon', ['code' => 'MIN50'])->assertSessionHasErrors('coupon');

    coupon(['code' => 'AGOTADO', 'usage_limit' => 1, 'times_used' => 1]);
    post('/cesta/cupon', ['code' => 'AGOTADO'])->assertSessionHasErrors(['coupon' => 'Este código ya se ha agotado.']);

    coupon(['code' => 'PAUSADO', 'is_active' => false]);
    post('/cesta/cupon', ['code' => 'PAUSADO'])->assertSessionHasErrors('coupon');
});

it('never discounts more than the products cost', function () {
    coupon(['code' => 'GRANDE', 'type' => DiscountType::Fixed, 'percent' => null, 'amount_cents' => 5000]);
    addToCart(2000);
    post('/cesta/cupon', ['code' => 'GRANDE']);
    post('/cesta/confirmar', pickupCheckout());

    $order = Order::query()->sole();
    expect($order->discount_cents)->toBe(2000)->and($order->total_cents)->toBe(0);
});

it('shares the discount across several lines and keeps the totals exact', function () {
    coupon(['code' => 'TREINTA', 'type' => DiscountType::Fixed, 'percent' => null, 'amount_cents' => 1000]);
    addToCart(1000);
    addToCart(3333);
    addToCart(2001);
    post('/cesta/cupon', ['code' => 'TREINTA']);
    post('/cesta/confirmar', pickupCheckout());

    $order = Order::query()->with('items')->sole();
    expect($order->items->sum('discount_cents'))->toBe(1000)
        ->and($order->items->sum('line_total_cents'))->toBe(1000 + 3333 + 2001 - 1000)
        ->and($order->total_cents)->toBe(5334);
});

it('makes home delivery free with a free-shipping coupon', function () {
    $payments = app(PaymentSettings::class);
    $payments->bank_transfer_enabled = true;
    $payments->bank_iban = 'ES9121000418450200051332';
    $payments->bank_account_holder = 'Tot i Més SL';
    $payments->save();
    $checkout = app(CheckoutSettings::class);
    $checkout->delivery_enabled = true;
    $checkout->delivery_cost_cents = 495;
    $checkout->free_delivery_threshold_cents = 0;
    $checkout->save();

    coupon(['code' => 'ENVIOGRATIS', 'type' => DiscountType::FreeShipping, 'percent' => null]);
    addToCart(1500);
    post('/cesta/cupon', ['code' => 'ENVIOGRATIS']);
    post('/cesta/confirmar', [
        'fulfillment' => 'delivery', 'payment_method' => 'bank_transfer',
        'first_name' => 'Marta', 'last_name' => 'Puig', 'email' => 'marta@example.test', 'phone' => '612345678',
        'ship_line1' => 'Carrer Gran 1', 'ship_postal_code' => '08901', 'ship_city' => "L'Hospitalet", 'accept_terms' => '1',
    ])->assertRedirect();

    $order = Order::query()->sole();
    expect($order->shipping_cents)->toBe(0)->and($order->discount_cents)->toBe(0)->and($order->total_cents)->toBe(1500)
        ->and($order->coupon_code)->toBe('ENVIOGRATIS');
});

it('applies automatic discounts without a code and never adds a coupon on top', function () {
    coupon(['name' => '10 % desde 15 €', 'code' => null, 'min_subtotal_cents' => 1500]);
    addToCart(2000);

    // The automatic 10 % shows up on its own.
    get('/cesta')->assertSee('10 % desde 15 €');

    // A smaller coupon does not replace the better automatic discount.
    coupon(['code' => 'POCO', 'percent' => 5]);
    post('/cesta/cupon', ['code' => 'POCO']);
    post('/cesta/confirmar', pickupCheckout());

    $order = Order::query()->sole();
    expect($order->discount_cents)->toBe(200)->and($order->coupon_code)->toBeNull()->and($order->discount_name)->toBe('10 % desde 15 €');
});

it('lets a bigger coupon win over the automatic discount', function () {
    coupon(['name' => 'Automático 5 %', 'code' => null, 'percent' => 5]);
    coupon(['code' => 'GRANDE', 'percent' => 20]);
    addToCart(2000);
    post('/cesta/cupon', ['code' => 'GRANDE']);
    post('/cesta/confirmar', pickupCheckout());

    expect(Order::query()->sole())->discount_cents->toBe(400)->coupon_code->toBe('GRANDE');
});

it('enforces the per-customer limit by e-mail and the total limit under lock', function () {
    $discount = coupon(['per_customer_limit' => 1, 'usage_limit' => 5]);

    addToCart(2000);
    post('/cesta/cupon', ['code' => 'TOTSPRING']);
    post('/cesta/confirmar', pickupCheckout(['email' => 'Marta@Example.test']))->assertRedirect();
    expect($discount->fresh()->times_used)->toBe(1);

    addToCart(2000);
    post('/cesta/cupon', ['code' => 'TOTSPRING']); // e-mail still unknown here
    post('/cesta/confirmar', pickupCheckout(['email' => 'marta@example.test']))
        ->assertSessionHasErrors(['checkout' => 'Ya has usado este código el máximo de veces.']);

    expect(Order::query()->count())->toBe(1)->and($discount->fresh()->times_used)->toBe(1);
});

it('gives the coupon use back when the order is cancelled', function () {
    $discount = coupon(['usage_limit' => 1]);
    addToCart(2000);
    post('/cesta/cupon', ['code' => 'TOTSPRING']);
    post('/cesta/confirmar', pickupCheckout());
    expect($discount->fresh()->times_used)->toBe(1);

    app(ChangeOrderStatus::class)->handle(Order::query()->sole(), OrderStatus::Cancelled);

    expect($discount->fresh()->times_used)->toBe(0);
});

it('issues an invoice whose total is what the customer paid', function () {
    coupon();
    addToCart(2000);
    post('/cesta/cupon', ['code' => 'TOTSPRING']);
    post('/cesta/confirmar', pickupCheckout());
    $order = Order::query()->sole();
    foreach ([OrderStatus::Preparing, OrderStatus::ReadyForPickup, OrderStatus::Completed] as $to) {
        app(ChangeOrderStatus::class)->handle($order->fresh(), $to);
    }

    $invoice = Invoice::query()->where('order_id', $order->id)->sole();
    expect($invoice->total_cents)->toBe(1800)->and($invoice->tax_cents)->toBe(312);
});

it('manages coupons from the admin: managers can, customer service cannot', function () {
    Filament::setCurrentPanel('admin');

    actingAs(staffWithRole('Atención al cliente'), Staff::GUARD);
    Livewire::test(ListDiscounts::class)->assertForbidden();

    actingAs(staffWithRole('Gerente'), Staff::GUARD);
    Livewire::test(CreateDiscount::class)
        ->fillForm(['name' => 'Verano', 'code' => 'verano', 'type' => 'percent', 'percent' => 15, 'min_subtotal_cents' => '10', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = Discount::query()->where('code', 'VERANO')->sole();
    expect($created->percent)->toBe(15)->and($created->min_subtotal_cents)->toBe(1000)->and($created->amount_cents)->toBeNull();

    // Codes are unique.
    Livewire::test(CreateDiscount::class)
        ->fillForm(['name' => 'Otro', 'code' => 'Verano', 'type' => 'percent', 'percent' => 5])
        ->call('create')
        ->assertHasFormErrors(['code']);
});

function productInCategory(Category $category, int $price): Product
{
    $product = cartProduct($price, stock: 10);
    $product->categories()->sync([$category->id]);

    return $product->fresh('variants');
}

it('limits a discount to some categories (and their subcategories)', function () {
    $kitchen = Category::factory()->create(['name' => 'Cocina']);
    $pans = Category::factory()->create(['name' => 'Sartenes', 'parent_id' => $kitchen->id]);
    $garden = Category::factory()->create(['name' => 'Jardín']);
    coupon(['code' => 'COCINA10', 'category_ids' => [$kitchen->id]]);

    post('/cesta', ['variant' => productInCategory($pans, 2000)->variants->first()->ulid]);
    post('/cesta', ['variant' => productInCategory($garden, 3000)->variants->first()->ulid]);
    post('/cesta/cupon', ['code' => 'COCINA10'])->assertSessionHasNoErrors();
    post('/cesta/confirmar', pickupCheckout());

    $order = Order::query()->with('items')->sole();
    expect($order->discount_cents)->toBe(200) // 10 % of the 20 € of the kitchen product only
        ->and($order->total_cents)->toBe(4800)
        ->and($order->items->firstWhere('unit_price_cents', 2000)->discount_cents)->toBe(200)
        ->and($order->items->firstWhere('unit_price_cents', 3000)->discount_cents)->toBe(0);
});

it('refuses a category coupon when nothing in the cart belongs to those categories', function () {
    $kitchen = Category::factory()->create(['name' => 'Cocina']);
    $garden = Category::factory()->create(['name' => 'Jardín']);
    coupon(['code' => 'COCINA10', 'category_ids' => [$kitchen->id]]);

    post('/cesta', ['variant' => productInCategory($garden, 3000)->variants->first()->ulid]);

    post('/cesta/cupon', ['code' => 'COCINA10'])->assertSessionHasErrors('coupon');
});

it('offers the flagged coupon in the abandoned-cart e-mail', function () {
    coupon(['code' => 'VUELVE5', 'percent' => 5, 'abandoned_cart_offer' => true]);
    $customer = Customer::factory()->create(['email_verified_at' => now()]);
    $variant = cartProduct()->variants->first();

    $html = (new AbandonedCartReminder($customer, [['variant' => $variant, 'quantity' => 1]]))->render();

    expect($html)->toContain('VUELVE5')->toContain('5 %');

    Discount::query()->where('code', 'VUELVE5')->update(['is_active' => false]);
    expect((new AbandonedCartReminder($customer, [['variant' => $variant, 'quantity' => 1]]))->render())->not->toContain('VUELVE5');
});
