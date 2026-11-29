{{-- Bank details for a transfer order that is not paid yet (PAY-04). Variables: $order. --}}
@php
    use App\Support\Money;
    $bank = app(\App\Domain\Payments\Settings\PaymentSettings::class);
    $until = $order->payment_expires_at?->timezone('Europe/Madrid')->locale(app()->getLocale())->isoFormat('LL');
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;background:#fff7e6;border:1px solid #f3d9a4;border-radius:12px;">
    <tr>
        <td class="tm-pad" style="padding:20px 24px;">
            <div style="font-size:16px;line-height:22px;font-weight:700;color:#1d3557;">&#127974; {{ __('Datos para hacer la transferencia') }}</div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;font-size:14px;line-height:22px;color:#1d3557;">
                <tr><td style="color:#4a5b76;width:38%;">{{ __('Titular') }}</td><td><strong>{{ $bank->bank_account_holder }}</strong></td></tr>
                <tr><td style="color:#4a5b76;">IBAN</td><td><strong style="letter-spacing:.04em;">{{ $bank->bank_iban }}</strong></td></tr>
                @if (filled($bank->bank_name))
                    <tr><td style="color:#4a5b76;">{{ __('Banco') }}</td><td>{{ $bank->bank_name }}</td></tr>
                @endif
                <tr><td style="color:#4a5b76;">{{ __('Importe') }}</td><td><strong>{{ Money::format($order->total_cents) }}</strong></td></tr>
                <tr><td style="color:#4a5b76;">{{ __('Concepto') }}</td><td><strong>{{ $order->number }}</strong></td></tr>
            </table>
            <p style="margin:12px 0 0;font-size:12px;line-height:18px;color:#4a5b76;">
                {{ __('Escribe el número de pedido en el concepto. Prepararemos tu pedido en cuanto veamos el ingreso.') }}
                @if ($until) {{ __('Guardamos tus productos hasta el :date; después el pedido se cancela.', ['date' => $until]) }} @endif
            </p>
        </td>
    </tr>
</table>
