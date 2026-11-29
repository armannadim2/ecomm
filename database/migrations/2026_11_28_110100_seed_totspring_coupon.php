<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The announcement bar already promises the code TOTSPRING, so it has to exist (MKT-02).
     * 10 % off the products; staff can change or pause it in "Cupones y descuentos".
     */
    public function up(): void
    {
        if (DB::table('discounts')->where('code', 'TOTSPRING')->exists()) {
            return;
        }

        DB::table('discounts')->insert([
            'ulid' => (string) Str::ulid(),
            'name' => 'Primavera (código de la barra de anuncios)',
            'code' => 'TOTSPRING',
            'type' => 'percent',
            'percent' => 10,
            'min_subtotal_cents' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('discounts')->where('code', 'TOTSPRING')->delete();
    }
};
