<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * The first default texts mentioned a shop in Gràcia, which is not the shop's address.
 * Texts already saved (staging, production) are corrected; anything staff changed by hand is left alone.
 */
return new class extends SettingsMigration
{
    private const REPLACEMENTS = [
        'Visita nuestra tienda física en Gràcia (Barcelona) o compra online' => 'Visita nuestra tienda física en Barcelona o compra online',
        'Visita la nostra botiga física a Gràcia (Barcelona) o compra en línia' => 'Visita la nostra botiga física a Barcelona o compra en línia',
        'Visit our shop in Gràcia (Barcelona) or shop online' => 'Visit our shop in Barcelona or shop online',
        'Cómo llegar a Gràcia' => 'Cómo llegar a la tienda',
        'Com arribar a Gràcia' => 'Com arribar a la botiga',
        'How to get to Gràcia' => 'How to get to the shop',
    ];

    public function up(): void
    {
        foreach (['announcement', 'footer'] as $key) {
            $this->migrator->update('storefront.'.$key, function ($value) {
                $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $json = str_replace(array_keys(self::REPLACEMENTS), array_values(self::REPLACEMENTS), $json);

                return json_decode($json, true);
            });
        }
    }
};
