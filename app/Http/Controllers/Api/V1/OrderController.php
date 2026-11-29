<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\CreateOrderFromApi;
use App\Domain\Orders\Enums\Fulfillment;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Http\Resources\Api\V1\OrderResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * /api/v1/orders — online orders for the POS / back office.
 * Status changes follow the same rules as the admin (stock goes back when cancelled,
 * the customer gets the "ready to collect" e-mail…).
 */
class OrderController extends ApiController
{
    private const RELATIONS = ['items.product', 'items.variant', 'customer'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'payment_status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'fulfillment' => ['nullable', Rule::enum(Fulfillment::class)],
            'number' => ['nullable', 'string', 'max:32'],
            'pickup_code' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'string', 'max:190'],
        ]);

        $query = Order::query()->with(self::RELATIONS)->latest('id');
        foreach (['status', 'payment_status', 'fulfillment', 'number', 'pickup_code', 'email'] as $field) {
            $query->when($request->query($field), fn ($q, $value) => $q->where($field, $value));
        }
        $this->filterUpdatedSince($query, $request);

        return OrderResource::collection($query->paginate($this->perPage($request))->withQueryString());
    }

    /**
     * API-07: create an order from another channel (marketplace, phone, POS). See docs/API.md «Create an order».
     * 201 with the order; 200 with the same order when `external_ref` was already used by this client.
     */
    public function store(Request $request, CreateOrderFromApi $create): JsonResponse
    {
        $data = $request->validate([
            'external_ref' => ['nullable', 'string', 'max:100'],
            'channel' => ['nullable', 'string', 'max:60'],
            'fulfillment' => ['required', Rule::enum(Fulfillment::class)],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'paid' => ['nullable', 'boolean'],
            'notify_customer' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'shipping_cents' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'customer' => ['required', 'array'],
            'customer.first_name' => ['required', 'string', 'max:80'],
            'customer.last_name' => ['required', 'string', 'max:120'],
            'customer.email' => ['required', 'email:rfc', 'max:190'],
            'customer.phone' => ['required', 'string', 'max:30'],
            'customer.tax_id' => ['nullable', 'string', 'max:20'],
            'shipping_address' => ['nullable', 'array'],
            'shipping_address.line1' => ['nullable', 'string', 'max:190'],
            'shipping_address.line2' => ['nullable', 'string', 'max:190'],
            'shipping_address.postal_code' => ['nullable', 'string', 'max:10'],
            'shipping_address.city' => ['nullable', 'string', 'max:120'],
            'shipping_address.province' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['required_without:items.*.variant_id', 'nullable', 'string', 'max:64'],
            'items.*.variant_id' => ['required_without:items.*.sku', 'nullable', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ]);

        [$order, $created] = $create->handle($data, $request->user()->getKey());

        return (new OrderResource($order->load(self::RELATIONS)))->response()->setStatusCode($created ? 201 : 200);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load(self::RELATIONS));
    }

    /** {"status":"ready_for_pickup"} — only the next steps allowed for the order are accepted. */
    public function changeStatus(Request $request, Order $order, ChangeOrderStatus $change): OrderResource
    {
        $data = $request->validate(['status' => ['required', Rule::enum(OrderStatus::class)]]);

        $change->handle($order, OrderStatus::from($data['status']));

        return new OrderResource($order->fresh(self::RELATIONS));
    }

    /** {"staff_note":"…"} — internal note, never shown to the customer. */
    public function update(Request $request, Order $order): OrderResource
    {
        $order->update($request->validate(['staff_note' => ['nullable', 'string', 'max:2000']]));

        return new OrderResource($order->fresh(self::RELATIONS));
    }
}
