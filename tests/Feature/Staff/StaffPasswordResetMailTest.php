<?php

use App\Domain\Staff\Models\Staff;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;

it('sends staff a password-reset link to the admin panel, not the shop', function () {
    $staff = Staff::factory()->create();
    Filament::setCurrentPanel('admin');

    $mail = (new ResetPassword('tok123'))->toMail($staff);
    $url = $mail->actionUrl;

    expect($url)->toContain('/admin/')->toContain('tok123')
        ->and($url)->not->toContain('/cuenta/restablecer')
        ->and($mail->subject)->toContain('panel');
});
