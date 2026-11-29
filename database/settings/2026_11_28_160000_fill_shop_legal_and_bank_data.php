<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Real company and bank data given by the owner (2026-11-28). Only empty fields are filled,
 * so anything staff already typed in the admin is kept.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->update('store.legal_name', fn ($value) => filled($value) ? $value : 'Punt360 S.L.');
        $this->migrator->update('store.nif', fn ($value) => filled($value) ? $value : 'B05642988');

        $this->migrator->update('payments.bank_account_holder', fn ($value) => filled($value) ? $value : 'Punt360 S.L.');
        $hadIban = false;
        $this->migrator->update('payments.bank_iban', function ($value) use (&$hadIban) {
            $hadIban = filled($value);

            return $hadIban ? $value : 'ES83 0182 0721 3302 0192 9863';
        });

        // Bank transfer goes live with the IBAN (staff can switch it off in "Pagos online").
        if (! $hadIban) {
            $this->migrator->update('payments.bank_transfer_enabled', fn () => true);
        }
    }
};
