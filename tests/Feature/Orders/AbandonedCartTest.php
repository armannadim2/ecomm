<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Actions\SendAbandonedCartReminders;
use App\Domain\Orders\Mail\AbandonedCartReminder;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => Mail::fake());

/** A customer who agreed to marketing and left a cart `$hoursAgo` hours ago. */
function customerWithCart(int $hoursAgo = 30, array $overrides = []): Customer
{
    $variant = cartProduct(2000, stock: 5)->variants->first();

    return Customer::factory()->create($overrides + [
        'marketing_consent_at' => now()->subMonth(),
        'email_verified_at' => now()->subMonth(),
        'saved_cart' => [$variant->ulid => 2],
        'saved_cart_at' => now()->subHours($hoursAgo),
        'saved_cart_locale' => 'ca',
    ]);
}

it('saves when and in which language a logged-in customer last changed the cart', function () {
    $customer = Customer::factory()->create();
    actingAs($customer, 'web');

    post('/cesta', ['variant' => cartProduct()->variants->first()->ulid]);
    $customer->refresh();

    expect($customer->saved_cart_at)->not->toBeNull()->and($customer->saved_cart_locale)->toBe('es');

    post('/cesta', ['variant' => cartProduct()->variants->first()->ulid]);
    $this->delete('/cesta');
    expect($customer->fresh()->saved_cart_at)->toBeNull();
});

it('reminds a customer who agreed to marketing once the cart has been left for a day', function () {
    $customer = customerWithCart();

    expect(app(SendAbandonedCartReminders::class)->handle())->toBe(1);

    Mail::assertQueued(AbandonedCartReminder::class, function (AbandonedCartReminder $mail) use ($customer) {
        return $mail->hasTo($customer->email) && $mail->locale === 'ca'
            && str_contains($mail->render(), route('cart.show'))
            && str_contains($mail->render(), '/baja-comunicaciones/'.$customer->ulid);
    });
    expect($customer->fresh()->cart_reminder_sent_at)->not->toBeNull();

    // Only once for the same cart.
    expect(app(SendAbandonedCartReminders::class)->handle())->toBe(0);
});

it('never e-mails customers without marketing consent or a verified address', function () {
    customerWithCart(30, ['marketing_consent_at' => null]);
    customerWithCart(30, ['email_verified_at' => null]);

    expect(app(SendAbandonedCartReminders::class)->handle())->toBe(0);
    Mail::assertNothingQueued();
});

it('waits a day, gives up after a week and skips carts that were bought or emptied', function () {
    customerWithCart(5);   // too recent
    customerWithCart(24 * 8); // too old
    $bought = customerWithCart(30);
    Order::query()->create([
        'number' => 'TM-X-1', 'customer_id' => $bought->id, 'status' => 'confirmed', 'fulfillment' => 'pickup',
        'payment_method' => 'pay_in_store', 'payment_status' => 'pending', 'first_name' => 'A', 'last_name' => 'B',
        'email' => $bought->email, 'phone' => '600000000', 'subtotal_cents' => 100, 'total_cents' => 100, 'tax_cents' => 17,
        'locale' => 'es', 'placed_at' => now()->subHours(2),
    ]);
    $gone = customerWithCart(30);
    $gone->forceFill(['saved_cart' => [(string) fake()->uuid() => 1]])->save(); // product no longer exists

    expect(app(SendAbandonedCartReminders::class)->handle())->toBe(0);
});

it('sends a new reminder when the cart changes and is left again', function () {
    $customer = customerWithCart(30);
    app(SendAbandonedCartReminders::class)->handle();
    expect(app(SendAbandonedCartReminders::class)->handle())->toBe(0);

    // The reminder went out two days ago; since then the customer changed the cart again and left it 26 hours ago.
    $customer->forceFill(['cart_reminder_sent_at' => now()->subDays(2), 'saved_cart_at' => now()->subHours(26)])->save();

    expect(app(SendAbandonedCartReminders::class)->handle())->toBe(1);
});

it('unsubscribes with one click from the signed link and rejects a tampered one', function () {
    $customer = customerWithCart();
    $url = URL::signedRoute('marketing.unsubscribe', ['customer' => $customer->ulid]);

    get($url)->assertOk()->assertSee('Te has dado de baja');
    expect($customer->fresh()->marketing_consent_at)->toBeNull();

    $other = customerWithCart();
    get('/baja-comunicaciones/'.$other->ulid)->assertForbidden();
    expect($other->fresh()->marketing_consent_at)->not->toBeNull();

    expect(app(SendAbandonedCartReminders::class)->handle())->toBe(1); // only the other one
});

it('runs from the scheduler command', function () {
    customerWithCart();

    artisan('carts:remind-abandoned')->expectsOutput('Reminders queued: 1')->assertSuccessful();
});
