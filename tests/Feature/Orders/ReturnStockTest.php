<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Actions\ChangeReturnStatus;
use App\Domain\Orders\Enums\ReturnReason;
use App\Domain\Orders\Enums\ReturnStatus;
use App\Domain\Orders\Enums\ReturnType;
use App\Domain\Orders\Models\ReturnRequest;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

/** A return of 2 units of a variant with 5 in stock, moved to Approved so the next step is "received". */
function approvedReturn(ReturnReason $reason, ReturnType $type = ReturnType::Return): array
{
    $customer = Customer::factory()->create();
    $variant = cartProduct(2500, stock: 5)->variants->first();
    $order = deliveredOrder($customer);
    $item = $order->items->first();
    $item->forceFill(['product_variant_id' => $variant->id, 'product_id' => $variant->product_id])->save();

    $request = ReturnRequest::query()->create([
        'number' => 'DEV-TEST-'.fake()->unique()->numerify('#####'),
        'order_id' => $order->id, 'customer_id' => $customer->id, 'type' => $type, 'status' => ReturnStatus::Approved,
        'reason' => $reason, 'refund_cents' => 5000, 'locale' => 'es', 'requested_at' => now(),
    ]);
    $request->items()->create(['order_item_id' => $item->id, 'product_name' => 'Joc de paelles', 'quantity' => 2, 'unit_price_cents' => 2500]);

    return [$request->fresh(), $variant];
}

it('puts returned units back in stock when the product is received', function () {
    [$request, $variant] = approvedReturn(ReturnReason::ChangedMind);

    app(ChangeReturnStatus::class)->handle($request, ReturnStatus::Received);

    expect($variant->fresh()->stock)->toBe(7);
});

it('does not restock defective products', function () {
    [$request, $variant] = approvedReturn(ReturnReason::Defective);

    app(ChangeReturnStatus::class)->handle($request, ReturnStatus::Received);

    expect($variant->fresh()->stock)->toBe(5);
});

it('takes the replacement out of stock when an exchange is done', function () {
    [$request, $variant] = approvedReturn(ReturnReason::SizeFit, ReturnType::Exchange);

    $change = app(ChangeReturnStatus::class);
    $change->handle($request, ReturnStatus::Received);
    expect($variant->fresh()->stock)->toBe(7);

    $change->handle($request->fresh(), ReturnStatus::Exchanged);
    expect($variant->fresh()->stock)->toBe(5); // back on the shelf, replacement handed over
});

it('leaves stock alone for a refund and for untracked variants', function () {
    [$request, $variant] = approvedReturn(ReturnReason::ChangedMind);
    $variant->forceFill(['track_stock' => false])->save();

    app(ChangeReturnStatus::class)->handle($request, ReturnStatus::Received);
    app(ChangeReturnStatus::class)->handle($request->fresh(), ReturnStatus::Refunded);

    expect($variant->fresh()->stock)->toBe(5);
});
