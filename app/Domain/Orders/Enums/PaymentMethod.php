<?php

namespace App\Domain\Orders\Enums;

use App\Domain\Payments\Enums\Gateway;
use App\Domain\Payments\Settings\PaymentSettings;
use Filament\Support\Contracts\HasLabel;

/**
 * Payment methods. Card and Bizum go through Redsys, PayPal through PayPal. An online method is offered
 * only when it is switched on and its credentials are filled in ("Pedidos → Pagos online").
 *
 * Bank transfer (PAY-04) has no gateway: the order waits in "pending payment" with its stock reserved for
 * a few days, and staff mark it as paid when the money arrives. Pay in store is paid at the counter.
 */
enum PaymentMethod: string implements HasLabel
{
    case Bizum = 'bizum';
    case Card = 'card';
    case PayPal = 'paypal';
    case BankTransfer = 'bank_transfer';
    case PayInStore = 'pay_in_store';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bizum => 'Bizum',
            self::Card => 'Tarjeta',
            self::PayPal => 'PayPal',
            self::BankTransfer => 'Transferencia bancaria',
            self::PayInStore => 'Pago en tienda',
        };
    }

    /** Paid through a gateway (card, Bizum, PayPal): the customer is sent to the bank. */
    public function isOnline(): bool
    {
        return $this->gateway() !== null;
    }

    /** The order is placed unpaid and stock stays reserved until the money arrives (gateway or transfer). */
    public function isPrepaid(): bool
    {
        return $this->isOnline() || $this === self::BankTransfer;
    }

    public function gateway(): ?Gateway
    {
        return match ($this) {
            self::Card, self::Bizum => Gateway::Redsys,
            self::PayPal => Gateway::PayPal,
            self::BankTransfer, self::PayInStore => null,
        };
    }

    /** Whether customers can choose it right now (pay in store also depends on the checkout settings). */
    public function isAvailable(): bool
    {
        $settings = app(PaymentSettings::class);

        return match ($this) {
            self::Card => $settings->cardReady(),
            self::Bizum => $settings->bizumReady(),
            self::PayPal => $settings->paypalReady(),
            self::BankTransfer => $settings->bankTransferReady(),
            self::PayInStore => true,
        };
    }
}
