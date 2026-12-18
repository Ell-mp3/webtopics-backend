<?php

namespace Database\Seeders;

use App\Models\Place;
use Illuminate\Database\Seeder;

class PlaceSeeder extends Seeder
{
    public function run(): void
    {
        $places = [
            ['name' => 'Gent', 'lat' => 51.054342, 'lng' => 3.717424, 'wikidata_id' => 'Q1296'],
            ['name' => 'Odisee Campus Gent', 'lat' => 51.060900, 'lng' => 3.708400, 'wikidata_id' => 'Q15943365'],
            ['name' => 'Lochristi', 'lat' => 51.09644, 'lng' => 3.83194, 'wikidata_id' => 'Q735827'],
            ['name' => 'Kerstmarkt', 'lat' => 51.054217, 'lng' => 3.721992, 'wikidata_id' => 'Q1829869'],
            ['name' => 'Park van Beervelde', 'lat' => 51.050362, 'lng' => 3.523775, 'wikidata_id' => 'Q3364119'],
            ['name' => 'Eindhoven', 'lat' => 51.368985, 'lng' => 5.475412, 'wikidata_id' => 'Q9832'],
            ['name' => 'Laarne', 'lat' => 51.029166, 'lng' => 3.851985, 'wikidata_id' => 'Q730696'],
            ['name' => 'Honda Moto Gent', 'lat' => 51.013004, 'lng' => 3.751654, 'wikidata_id' => 'Q187755'],
            ['name' => 'Oosterzele', 'lat' => 50.95261, 'lng' => 3.79826, 'wikidata_id' => 'Q842477'],
            ['name' => 'Wachtebeke', 'lat' => 51.17, 'lng' => 3.8594, 'wikidata_id' => 'Q696349'],
            ['name' => 'Five Gloves', 'lat' => 43.949317, 'lng' => 4.805528, 'wikidata_id' => 'Q6397'],
            ['name' => 'Spain', 'lat' => 40.00, 'lng' => -4.00, 'wikidata_id' => 'Q29'],
            ['name' => 'Dampoort', 'lat' => 51.05561, 'lng' => 3.74075, 'wikidata_id' => 'Q3096519'],
            ['name' => 'Wintercircus', 'lat' => 51.04837, 'lng' => 3.72785, 'wikidata_id' => 'Q2044286'],
        ];

        foreach ($places as $place) {
            Place::updateOrCreate(['name' => $place['name']], $place);
        }

        // Remove places that are no longer in this list, but never one that
        // a post still points to (that would break the post or the deploy).
        $removed = Place::whereNotIn('name', array_column($places, 'name'))
            ->whereDoesntHave('posts')
            ->delete();

        if ($removed > 0) {
            $this->command?->info("Removed {$removed} place(s) that are no longer in the seeder.");
        }
    }
}
