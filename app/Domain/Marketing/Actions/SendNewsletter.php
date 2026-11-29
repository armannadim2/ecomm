<?php

namespace App\Domain\Marketing\Actions;

use App\Domain\Marketing\Mail\NewsletterEdition;
use App\Domain\Marketing\Models\Newsletter;
use App\Domain\Marketing\Models\NewsletterSubscriber;
use App\Domain\Shared\Exceptions\DomainRuleException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/** MKT-04: sends an edition to every confirmed subscriber (queued, in their language), once. */
class SendNewsletter
{
    public function handle(Newsletter $newsletter): int
    {
        $count = DB::transaction(function () use ($newsletter): int {
            $locked = Newsletter::query()->lockForUpdate()->findOrFail($newsletter->id);

            if ($locked->isSent()) {
                throw new DomainRuleException('Este boletín ya se envió.');
            }

            $sent = 0;
            NewsletterSubscriber::query()->active()->orderBy('id')->each(function (NewsletterSubscriber $subscriber) use ($locked, &$sent) {
                Mail::to($subscriber->email)->locale($subscriber->locale)
                    ->queue(new NewsletterEdition($locked, URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $subscriber->ulid])));
                $sent++;
            });

            $locked->forceFill(['status' => 'sent', 'sent_at' => now(), 'recipients_count' => $sent])->save();

            return $sent;
        });

        return $count;
    }

    /** A copy to one address (the staff member), marked as a test. The unsubscribe link in it does nothing. */
    public function sendTest(Newsletter $newsletter, string $email): void
    {
        Mail::to($email)->queue(new NewsletterEdition($newsletter, url('/'), test: true));
    }
}
