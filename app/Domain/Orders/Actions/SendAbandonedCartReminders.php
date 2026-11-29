<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Mail\AbandonedCartReminder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * MAIL-03: one reminder e-mail for a cart a customer left behind. Runs every hour (carts:remind-abandoned).
 *
 * Only customers who agreed to marketing e-mails (LSSI art. 21 / GDPR), with a verified address, get it.
 * The cart must have sat untouched for REMIND_AFTER_HOURS (and not longer than MAX_AGE_DAYS), still hold
 * products that can be bought, and the customer must not have ordered since. One reminder per cart state:
 * if the cart changes later and is left again, a new reminder can go out.
 *
 * @return int number of e-mails queued
 */
class SendAbandonedCartReminders
{
    public const REMIND_AFTER_HOURS = 24;

    public const MAX_AGE_DAYS = 7;

    public function handle(): int
    {
        $sent = 0;

        Customer::query()
            ->whereNotNull('saved_cart')
            ->whereNotNull('saved_cart_at')
            ->whereNotNull('marketing_consent_at')
            ->whereNotNull('email_verified_at')
            ->whereNull('anonymized_at')
            ->where('saved_cart_at', '<=', now()->subHours(self::REMIND_AFTER_HOURS))
            ->where('saved_cart_at', '>=', now()->subDays(self::MAX_AGE_DAYS))
            ->where(fn ($q) => $q->whereNull('cart_reminder_sent_at')->orWhereColumn('cart_reminder_sent_at', '<', 'saved_cart_at'))
            ->limit(100)
            ->get()
            ->each(function (Customer $customer) use (&$sent) {
                $customer->forceFill(['cart_reminder_sent_at' => now()])->saveQuietly();

                $orderedSince = $customer->orders()->where('placed_at', '>=', $customer->saved_cart_at)->exists();
                $lines = $this->lines($customer);

                if ($orderedSince || $lines->isEmpty()) {
                    return;
                }

                Mail::to($customer->email)
                    ->locale($customer->saved_cart_locale ?: config('app.locale'))
                    ->queue(new AbandonedCartReminder($customer, $lines->all()));
                $sent++;
            });

        return $sent;
    }

    /**
     * The saved cart as it can be bought today: published products with stock, current prices.
     *
     * @return Collection<int, array{variant: ProductVariant, quantity: int}>
     */
    private function lines(Customer $customer): Collection
    {
        $saved = array_filter((array) $customer->saved_cart, fn ($q, $ulid) => is_string($ulid) && is_int($q) && $q > 0, ARRAY_FILTER_USE_BOTH);

        return ProductVariant::query()
            ->whereIn('ulid', array_keys($saved))
            ->with('product.media')
            ->get()
            ->filter(fn (ProductVariant $v) => $v->product?->status === ProductStatus::Published && (! $v->track_stock || $v->stock > 0))
            ->map(fn (ProductVariant $v) => [
                'variant' => $v,
                'quantity' => $v->track_stock ? min($saved[$v->ulid], $v->stock) : $saved[$v->ulid],
            ])
            ->values();
    }
}
