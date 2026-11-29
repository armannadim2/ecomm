<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Catalog\Actions\AdjustStock;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Orders\Cart\Cart;
use App\Domain\Orders\Enums\Fulfillment;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Enums\ShippingZone;
use App\Domain\Orders\Events\OrderPaid;
use App\Domain\Orders\Mail\OrderPlaced;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Settings\CheckoutSettings;
use App\Domain\Orders\StaffNotifier;
use App\Domain\Payments\Settings\PaymentSettings;
use App\Domain\Shared\Exceptions\DomainRuleException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * API-07: an order created by an outside system (marketplace, phone sales, another channel).
 *
 * No cart and no online payment: the system says how the order was paid. Prices are the shop's current
 * prices unless the caller sends its own (a marketplace price). Stock is checked and taken under row locks,
 * exactly as for web orders. The same `external_ref` of the same API client always gives back the same order.
 */
class CreateOrderFromApi
{
    /** Shipping is taxed at the general rate (same as the cart). */
    private const SHIPPING_TAX_RATE = 21;

    public function __construct(
        private readonly AdjustStock $adjustStock,
        private readonly CheckoutSettings $settings,
        private readonly PaymentSettings $payments,
        private readonly StaffNotifier $notifier,
    ) {}

    /**
     * @param  array{
     *     external_ref?: ?string, fulfillment: string, payment_method: string, paid?: bool, notify_customer?: bool,
     *     customer: array{first_name: string, last_name: string, email: string, phone: string, tax_id?: ?string},
     *     shipping_address?: ?array{line1?: ?string, line2?: ?string, postal_code?: ?string, city?: ?string, province?: ?string},
     *     shipping_cents?: ?int, note?: ?string, channel?: ?string,
     *     items: list<array{variant_id?: ?string, sku?: ?string, quantity: int, unit_price_cents?: ?int}>
     * }  $data
     * @return array{0: Order, 1: bool} the order and whether it was just created (false = the same external_ref came again)
     */
    public function handle(array $data, int|string $clientId): array
    {
        $key = filled($data['external_ref'] ?? null) ? 'api:'.$clientId.':'.$data['external_ref'] : null;

        if ($key && ($existing = Order::query()->where('idempotency_key', $key)->first())) {
            return [$existing, false];
        }

        $fulfillment = Fulfillment::from($data['fulfillment']);
        $method = PaymentMethod::from($data['payment_method']);
        $paid = (bool) ($data['paid'] ?? false);
        $this->guard($fulfillment, $method, $data);

        try {
            $order = DB::transaction(fn (): Order => $this->create($data, $fulfillment, $method, $paid, $key));
        } catch (UniqueConstraintViolationException $e) {
            if ($key && ($existing = Order::query()->where('idempotency_key', $key)->first())) {
                return [$existing, false];
            }

            throw $e;
        }

        if ($paid) {
            OrderPaid::dispatch($order);
        }

        if (($data['notify_customer'] ?? false) && $order->email) {
            Mail::to($order->email)->locale($order->locale)->queue(new OrderPlaced($order));
        }
        $this->notifier->newOrder($order);

        return [$order, true];
    }

    private function guard(Fulfillment $fulfillment, PaymentMethod $method, array $data): void
    {
        // Online methods need the customer at the bank: the other system takes the money itself and says "paid".
        if ($method->isOnline()) {
            throw new DomainRuleException('Esta API no cobra con tarjeta, Bizum ni PayPal: cobra en tu sistema y envía payment_method «bank_transfer» o «pay_in_store» con "paid": true.');
        }

        if ($fulfillment === Fulfillment::Delivery) {
            $address = (array) ($data['shipping_address'] ?? []);

            if (blank($address['line1'] ?? null) || blank($address['postal_code'] ?? null) || blank($address['city'] ?? null)) {
                throw new DomainRuleException('Un pedido con envío necesita shipping_address con line1, postal_code y city.');
            }
        }
    }

    private function create(array $data, Fulfillment $fulfillment, PaymentMethod $method, bool $paid, ?string $key): Order
    {
        $variants = $this->lockVariants($data['items']);
        $lines = [];
        $subtotal = 0;
        $tax = 0;

        foreach ($data['items'] as $i => $item) {
            $variant = $variants[$i];
            $quantity = (int) $item['quantity'];

            if ($variant->track_stock && $variant->stock < $quantity) {
                throw new DomainRuleException('Línea '.($i + 1).": solo quedan {$variant->stock} unidades de {$variant->sku}.");
            }

            $unit = isset($item['unit_price_cents']) ? (int) $item['unit_price_cents'] : $variant->price_cents;
            $rate = $variant->product->tax_class->rate();
            $total = $unit * $quantity;
            $subtotal += $total;
            $tax += Cart::taxIncluded($total, $rate);
            $lines[] = compact('variant', 'quantity', 'unit', 'rate', 'total');
        }

        $shipping = $fulfillment === Fulfillment::Delivery ? max(0, (int) ($data['shipping_cents'] ?? 0)) : 0;
        $tax += Cart::taxIncluded($shipping, self::SHIPPING_TAX_RATE);
        $address = $fulfillment === Fulfillment::Delivery ? (array) $data['shipping_address'] : [];
        $customer = $data['customer'];
        $awaitingTransfer = $method === PaymentMethod::BankTransfer && ! $paid;
        $note = trim(implode(' · ', array_filter([
            filled($data['channel'] ?? null) ? 'Canal: '.$data['channel'] : null,
            $data['note'] ?? null,
        ])));

        $order = Order::query()->create([
            'number' => 'tmp-'.Str::ulid(),
            'idempotency_key' => $key,
            'status' => $awaitingTransfer ? OrderStatus::PendingPayment : OrderStatus::Confirmed,
            'fulfillment' => $fulfillment,
            'payment_method' => $method,
            'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Pending,
            'pickup_code' => $fulfillment === Fulfillment::Pickup ? $this->pickupCode() : null,
            'first_name' => $customer['first_name'],
            'last_name' => $customer['last_name'],
            'email' => mb_strtolower($customer['email']),
            'phone' => $customer['phone'],
            'tax_id' => filled($customer['tax_id'] ?? null) ? mb_strtoupper(str_replace(['-', ' '], '', $customer['tax_id'])) : null,
            'ship_line1' => $address['line1'] ?? null,
            'ship_line2' => $address['line2'] ?? null,
            'ship_postal_code' => $address['postal_code'] ?? null,
            'ship_city' => $address['city'] ?? null,
            'ship_province' => $address['province'] ?? null,
            'shipping_zone' => $fulfillment === Fulfillment::Delivery ? ShippingZone::fromPostalCode($address['postal_code'] ?? null, $this->settings)?->value : null,
            'subtotal_cents' => $subtotal,
            'shipping_cents' => $shipping,
            'total_cents' => $subtotal + $shipping,
            'tax_cents' => $tax,
            'savings_cents' => 0,
            'locale' => config('app.locale'),
            'marketing_opt_in' => false,
            'staff_note' => $note !== '' ? $note : null,
            'placed_at' => now(),
            'paid_at' => $paid ? now() : null,
            'payment_expires_at' => $awaitingTransfer ? now()->addDays(max(1, $this->payments->bank_transfer_days)) : null,
        ]);

        $order->update(['number' => sprintf('%s-%s-%05d', PlaceOrder::NUMBER_PREFIX, now()->year, $order->id)]);

        foreach ($lines as $line) {
            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            $order->items()->create([
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->id,
                'product_name' => $variant->product->name,
                'variant_name' => $variant->name,
                'sku' => $variant->sku,
                'unit_price_cents' => $line['unit'],
                'compare_at_price_cents' => null,
                'quantity' => $line['quantity'],
                'tax_rate' => $line['rate'],
                'line_total_cents' => $line['total'],
                'discount_cents' => 0,
            ]);

            if ($variant->track_stock) {
                $this->adjustStock->handle($variant, -$line['quantity'], 'Pedido API '.$order->number);
            }
        }

        return $order;
    }

    /**
     * Finds and locks the variant of every line, in line order. @param  list<array<string, mixed>>  $items
     *
     * @return list<ProductVariant>
     */
    private function lockVariants(array $items): array
    {
        $found = [];

        foreach ($items as $i => $item) {
            $variant = ProductVariant::query()
                ->when($item['variant_id'] ?? null, fn ($q, $ulid) => $q->where('ulid', $ulid), fn ($q) => $q->where('sku', $item['sku'] ?? ''))
                ->with('product')
                ->lockForUpdate()
                ->first();

            if ($variant === null) {
                throw new DomainRuleException('Línea '.($i + 1).': no existe ninguna variante con '.(isset($item['variant_id']) ? 'id '.$item['variant_id'] : 'SKU '.($item['sku'] ?? '')).'.');
            }

            $found[$i] = $variant;
        }

        // The same variant on two lines must fit in the stock together.
        foreach (collect($items)->groupBy(fn ($item, $i) => $found[$i]->id) as $id => $group) {
            $variant = $found[$group->keys()->first()];
            if ($variant->track_stock && $group->sum('quantity') > $variant->stock) {
                throw new DomainRuleException("Solo quedan {$variant->stock} unidades de {$variant->sku}.");
            }
        }

        return $found;
    }

    /** Short code for the counter, without easily confused characters (0/O, 1/I). */
    private function pickupCode(): string
    {
        do {
            $code = PlaceOrder::NUMBER_PREFIX.'-'.collect(range(1, 6))->map(fn () => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0, 31)])->implode('');
        } while (Order::query()->where('pickup_code', $code)->exists());

        return $code;
    }
}
