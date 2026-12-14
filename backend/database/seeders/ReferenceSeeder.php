<?php

namespace Database\Seeders;

use App\Models\EventCategory;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Référentiels : catégories d'événements et lieux. Exécutable en production (idempotent).
 */
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Concert', 'Conférence', 'Sport', 'Théâtre', 'Festival', 'Humour'] as $name) {
            EventCategory::query()->updateOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
        }

        $venues = [
            ['name' => 'Stade des Martyrs', 'address' => 'Avenue de la Libération, Lingwala', 'city' => 'Kinshasa', 'capacity' => 80000],
            ['name' => 'Palais du Peuple', 'address' => 'Boulevard Triomphal, Lingwala', 'city' => 'Kinshasa', 'capacity' => 3000],
            ['name' => 'Salle de conférences de Gombe', 'address' => 'Boulevard du 30 Juin, Gombe', 'city' => 'Kinshasa', 'capacity' => 600],
            ['name' => 'Stade TP Mazembe', 'address' => 'Avenue Kilela Balanda, Kamalondo', 'city' => 'Lubumbashi', 'capacity' => 18500],
            ['name' => 'Centre culturel de Goma', 'address' => 'Avenue du Lac, Himbi', 'city' => 'Goma', 'capacity' => 800],
        ];

        foreach ($venues as $venue) {
            Venue::query()->updateOrCreate(['name' => $venue['name'], 'city' => $venue['city']], $venue);
        }
    }
}
