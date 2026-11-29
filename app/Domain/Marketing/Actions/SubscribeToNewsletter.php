<?php

namespace App\Domain\Marketing\Actions;

use App\Domain\Marketing\Mail\NewsletterConfirmation;
use App\Domain\Marketing\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Mail;

/**
 * MKT-04, step 1 of the double opt-in: the visitor types an e-mail, we send a confirmation link.
 * Nothing is sent to the address until the link is opened. The answer is the same for every address
 * (new, pending or already subscribed), so the form cannot be used to find out who is subscribed.
 */
class SubscribeToNewsletter
{
    /** Do not send the confirmation again within this many minutes. */
    private const RESEND_AFTER_MINUTES = 10;

    public function handle(string $email, string $locale, ?string $ip = null): void
    {
        $subscriber = NewsletterSubscriber::query()->firstOrNew(['email' => mb_strtolower(trim($email))]);

        if ($subscriber->exists && $subscriber->isActive()) {
            return;
        }

        if ($subscriber->exists && $subscriber->confirmation_sent_at?->gt(now()->subMinutes(self::RESEND_AFTER_MINUTES))) {
            return;
        }

        // Someone who unsubscribed and signs up again has to confirm again.
        $subscriber->forceFill([
            'locale' => $locale,
            'confirmed_at' => null,
            'unsubscribed_at' => null,
            'confirmation_sent_at' => now(),
            'ip_hash' => $ip ? hash('sha256', $ip.config('app.key')) : null,
        ])->save();

        Mail::to($subscriber->email)->locale($locale)->queue(new NewsletterConfirmation($subscriber));
    }
}
