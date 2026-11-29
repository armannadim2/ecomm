<?php

namespace App\Http\Controllers\Store;

use App\Domain\Marketing\Actions\SubscribeToNewsletter;
use App\Domain\Marketing\Models\NewsletterSubscriber;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** MKT-04: newsletter sign-up (double opt-in), confirmation and one-click unsubscribe. */
class NewsletterController extends Controller
{
    public function subscribe(Request $request, SubscribeToNewsletter $subscribe): RedirectResponse
    {
        $data = $request->validate([
            'newsletter_email' => ['required', 'email:rfc', 'max:190'],
            'newsletter_consent' => ['accepted'],
        ], [], ['newsletter_email' => __('correo electrónico')]);

        // Honeypot: a real visitor never fills this hidden field.
        if ($request->filled('website')) {
            return back();
        }

        $subscribe->handle($data['newsletter_email'], app()->getLocale(), $request->ip());

        return back()->with('newsletter_status', __('Casi está: te hemos enviado un correo para confirmar tu suscripción.'));
    }

    public function confirm(NewsletterSubscriber $subscriber): View
    {
        if ($subscriber->confirmed_at === null || $subscriber->unsubscribed_at !== null) {
            $subscriber->forceFill(['confirmed_at' => now(), 'unsubscribed_at' => null])->save();
        }

        return view('store.newsletter-status', [
            'title' => __('Suscripción confirmada'),
            'message' => __('¡Gracias! Desde ahora recibirás nuestro boletín. Puedes darte de baja cuando quieras desde cualquier correo.'),
        ]);
    }

    public function unsubscribe(NewsletterSubscriber $subscriber): View
    {
        if ($subscriber->unsubscribed_at === null) {
            $subscriber->forceFill(['unsubscribed_at' => now()])->save();
        }

        return view('store.newsletter-status', [
            'title' => __('Te has dado de baja'),
            'message' => __('No volveremos a enviarte el boletín.'),
        ]);
    }
}
