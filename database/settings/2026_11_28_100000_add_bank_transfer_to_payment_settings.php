<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // PAY-04: bank transfer. Off until the IBAN is filled in ("Pedidos → Pagos online").
        $this->migrator->add('payments.bank_transfer_enabled', false);
        $this->migrator->add('payments.bank_iban', null);
        $this->migrator->add('payments.bank_account_holder', null);
        $this->migrator->add('payments.bank_name', null);
        // Days the customer has to send the money before the order is cancelled and the stock goes back on sale.
        $this->migrator->add('payments.bank_transfer_days', 5);
    }
};
