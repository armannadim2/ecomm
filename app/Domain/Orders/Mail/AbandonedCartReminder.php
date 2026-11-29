<?php

namespace App\Domain\Orders\Mail;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\Discount;
use App\Domain\Store\Settings\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * "You left something in your cart" (MAIL-03; Stitch «Email Recordatori de Cistella & Ofertes»).
 * Marketing e-mail: only for customers who agreed, with a one-click unsubscribe link.
 */
class AbandonedCartReminder extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param  list<array{variant: ProductVariant, quantity: int}>  $lines */
    public function __construct(public Customer $customer, public array $lines) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Tu cesta te está esperando en :store', ['store' => app(StoreSettings::class)->store_name]));
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.cart.abandoned', with: [
            'customer' => $this->customer,
            'lines' => $this->lines,
            'store' => app(StoreSettings::class),
            'cartUrl' => route('cart.show'),
            'unsubscribeUrl' => $this->unsubscribeUrl(),
            // The coupon marked "ofrecerlo en el correo de cesta abandonada" in the admin, if it is usable now.
            'offer' => Discount::query()->live()->whereNotNull('code')->where('abandoned_cart_offer', true)->orderBy('id')->get()
                ->first(fn (Discount $d) => $d->problem(PHP_INT_MAX) === null),
        ]);
    }

    private function unsubscribeUrl(): string
    {
        return URL::signedRoute('marketing.unsubscribe', ['customer' => $this->customer->ulid]);
    }
}
