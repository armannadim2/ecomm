<?php

namespace App\Http\Controllers\Store;

use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

/** One-click unsubscribe from marketing e-mails (signed link in every marketing message). */
class MarketingUnsubscribeController extends Controller
{
    public function __invoke(Customer $customer): View
    {
        if ($customer->marketing_consent_at !== null) {
            $customer->forceFill(['marketing_consent_at' => null])->save();
        }

        return view('store.unsubscribed');
    }
}
