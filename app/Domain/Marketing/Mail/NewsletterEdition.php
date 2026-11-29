<?php

namespace App\Domain\Marketing\Mail;

use App\Domain\Marketing\Models\Newsletter;
use App\Domain\Store\Settings\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/** One edition of the newsletter (Stitch «Newsletter Edició Actual»), with a one-click unsubscribe link. */
class NewsletterEdition extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Newsletter $newsletter, public string $unsubscribeUrl, public bool $test = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->test ? '[PRUEBA] ' : '').$this->newsletter->subject);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.newsletter.edition', with: [
            'newsletter' => $this->newsletter,
            'products' => $this->newsletter->products(),
            'store' => app(StoreSettings::class),
            'unsubscribeUrl' => $this->unsubscribeUrl,
            'test' => $this->test,
        ]);
    }
}
