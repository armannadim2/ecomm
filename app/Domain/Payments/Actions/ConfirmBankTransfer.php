<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Events\OrderPaid;
use App\Domain\Orders\Mail\OrderPlaced;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Exceptions\DomainRuleException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * PAY-04: staff saw the transfer in the bank account and mark the order as paid.
 * The order moves from "pending payment" to "confirmed", the invoice is issued (OrderPaid) and the customer
 * gets the receipt e-mail. A transfer that arrives after the order was cancelled is handled by hand (refund).
 */
class ConfirmBankTransfer
{
    public function handle(Order $order): Order
    {
        $order = DB::transaction(function () use ($order): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            if ($locked->payment_method !== PaymentMethod::BankTransfer) {
                throw new DomainRuleException(__('Este pedido no es por transferencia bancaria.'));
            }

            if ($locked->payment_status->isPaid()) {
                throw new DomainRuleException(__('Este pedido ya está pagado.'));
            }

            if ($locked->status !== OrderStatus::PendingPayment) {
                throw new DomainRuleException(__('Solo se puede marcar como pagado un pedido pendiente de pago.'));
            }

            $locked->update([
                'payment_status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'payment_expires_at' => null,
                'status' => OrderStatus::Confirmed,
            ]);

            return $locked;
        });

        OrderPaid::dispatch($order);
        Mail::to($order->email)->locale($order->locale)->queue(new OrderPlaced($order));

        return $order;
    }
}
