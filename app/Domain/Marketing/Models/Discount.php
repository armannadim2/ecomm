<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Marketing\Policies\DiscountPolicy;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * MKT-02 coupons (with a code, typed in the cart) and MKT-03 automatic discounts (no code).
 * Percent and fixed discounts come off the products; free shipping makes home delivery free.
 * Only one discount applies to an order (see Cart::appliedDiscount).
 */
#[Fillable([
    'name', 'code', 'type', 'percent', 'amount_cents', 'min_subtotal_cents', 'usage_limit', 'per_customer_limit',
    'starts_at', 'ends_at', 'is_active', 'category_ids', 'abandoned_cart_offer',
])]
#[UsePolicy(DiscountPolicy::class)]
class Discount extends Model
{
    use HasUlids, LogsActivity, SoftDeletes;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'percent' => 'integer',
            'amount_cents' => 'integer',
            'min_subtotal_cents' => 'integer',
            'usage_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'times_used' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'category_ids' => 'array',
            'abandoned_cart_offer' => 'boolean',
        ];
    }

    /** Codes are stored in capitals without spaces, so "totspring " and "TOTSPRING" are the same. */
    protected function setCodeAttribute(?string $value): void
    {
        $this->attributes['code'] = filled($value) ? mb_strtoupper(preg_replace('/\s+/', '', $value)) : null;
    }

    public function isAutomatic(): bool
    {
        return $this->code === null;
    }

    /** Limited to some categories (category sales)? */
    public function isScoped(): bool
    {
        return ! empty($this->category_ids);
    }

    /** @var list<int>|null the chosen categories and their subcategories, worked out once */
    private ?array $scopeIds = null;

    /** Whether the discount covers this product: always, unless it is limited to categories. */
    public function appliesTo(Product $product): bool
    {
        if (! $this->isScoped()) {
            return true;
        }

        $this->scopeIds ??= Category::query()
            ->whereIn('id', $this->category_ids)->orWhereIn('parent_id', $this->category_ids)
            ->pluck('id')->all();

        // The cart loads only the visible categories of a product; a hidden one cannot make it eligible.
        return $product->categories->pluck('id')->intersect($this->scopeIds)->isNotEmpty();
    }

    /** @param Builder<Discount> $query */
    public function scopeLive(Builder $query, ?Carbon $at = null): void
    {
        $at ??= now();

        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $at));
    }

    /** Looks a coupon up by the code a customer typed. */
    public static function findCoupon(string $code): ?self
    {
        $code = mb_strtoupper(preg_replace('/\s+/', '', $code));

        return $code === '' ? null : self::query()->where('code', $code)->first();
    }

    /** Money taken off the products for this subtotal (percent and fixed only; capped at the subtotal). */
    public function amountFor(int $subtotalCents): int
    {
        return match ($this->type) {
            DiscountType::Percent => min($subtotalCents, (int) round($subtotalCents * (int) $this->percent / 100)),
            DiscountType::Fixed => min($subtotalCents, (int) $this->amount_cents),
            DiscountType::FreeShipping => 0,
        };
    }

    /**
     * Why this discount cannot be used now (message for the customer), or null when it can.
     * `$email` enables the per-customer limit (known at checkout, or when the customer is logged in).
     */
    public function problem(int $subtotalCents, ?string $email = null, ?int $eligibleCents = null): ?string
    {
        return match (true) {
            ! $this->is_active || $this->trashed() => __('Este código no está disponible.'),
            $this->starts_at?->isFuture() => __('Este código todavía no está activo.'),
            $this->ends_at?->isPast() => __('Este código ha caducado.'),
            $subtotalCents < $this->min_subtotal_cents => __('Este código necesita una compra mínima de :amount.', ['amount' => Money::format($this->min_subtotal_cents)]),
            $this->isScoped() && $eligibleCents !== null && $eligibleCents <= 0 => __('Este código solo vale para algunas categorías y no hay productos de ellas en tu cesta.'),
            $this->usage_limit !== null && $this->times_used >= $this->usage_limit => __('Este código ya se ha agotado.'),
            $email && $this->per_customer_limit !== null && $this->usedBy($email) >= $this->per_customer_limit => __('Ya has usado este código el máximo de veces.'),
            default => null,
        };
    }

    /** Orders by this e-mail that used the discount and were not cancelled. */
    public function usedBy(string $email): int
    {
        return Order::query()
            ->where('discount_id', $this->id)
            ->where('email', mb_strtolower($email))
            ->where('status', '!=', OrderStatus::Cancelled)
            ->count();
    }

    /** Short text for the cart and the order: "Cupón TOTSPRING" or the name of an automatic discount. */
    public function label(): string
    {
        return $this->code ? __('Cupón :code', ['code' => $this->code]) : $this->name;
    }

    public function stateLabel(): string
    {
        return match (true) {
            ! $this->is_active => 'Desactivado',
            $this->starts_at?->isFuture() => 'Programado',
            $this->ends_at?->isPast() => 'Caducado',
            $this->usage_limit !== null && $this->times_used >= $this->usage_limit => 'Agotado',
            default => 'En curso',
        };
    }

    public function valueLabel(): string
    {
        return match ($this->type) {
            DiscountType::Percent => $this->percent.' %',
            DiscountType::Fixed => Money::format((int) $this->amount_cents),
            DiscountType::FreeShipping => 'Envío gratis',
        };
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('marketing')
            ->logOnly(['name', 'code', 'type', 'percent', 'amount_cents', 'min_subtotal_cents', 'usage_limit', 'starts_at', 'ends_at', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
