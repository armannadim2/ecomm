<?php

namespace App\Domain\Marketing\Mail;

use App\Domain\Marketing\Models\NewsletterSubscriber;
use App\Domain\Store\Settings\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** Double opt-in: "confirm your subscription". Valid for 7 days. */
class NewsletterConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public NewsletterSubscriber $subscriber) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Confirma tu suscripción a :store', ['store' => app(StoreSettings::class)->store_name]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.newsletter.confirm', with: [
            'store' => app(StoreSettings::class),
            'confirmUrl' => URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $this->subscriber->ulid]),
        ]);
    }
}
