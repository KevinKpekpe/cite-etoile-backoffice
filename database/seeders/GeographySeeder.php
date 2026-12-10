<?php

namespace Database\Seeders;

use App\Models\Avenue;
use App\Models\Neighborhood;
use Illuminate\Database\Seeder;

class GeographySeeder extends Seeder
{
    public function run(): void
    {
        $qAstres = Neighborhood::query()->firstOrCreate(
            ['code' => 'Q-ASTRES'],
            ['name' => 'Quartier Les Astres', 'description' => 'Quartier résidentiel principal de la Cité Étoile du Monde', 'status' => 'active']
        );

        $qGalaxies = Neighborhood::query()->firstOrCreate(
            ['code' => 'Q-GALAXIES'],
            ['name' => 'Quartier Les Galaxies', 'description' => 'Zone résidentielle haute standing', 'status' => 'commercializable']
        );

        $qOrion = Neighborhood::query()->firstOrCreate(
            ['code' => 'Q-ORION'],
            ['name' => 'Quartier Orion', 'description' => 'Extension Est du projet immobilier', 'status' => 'active']
        );

        $avSoleil = Avenue::query()->firstOrCreate(
            ['neighborhood_id' => $qAstres->id, 'code' => 'AV-SOL'],
            ['name' => 'Avenue Soleil', 'description' => 'Avenue principale bordée d\'arbres', 'status' => 'active']
        );

        $avLune = Avenue::query()->firstOrCreate(
            ['neighborhood_id' => $qAstres->id, 'code' => 'AV-LUN'],
            ['name' => 'Avenue Lune', 'description' => 'Avenue parallèle de desserte', 'status' => 'active']
        );

        $avEtoile = Avenue::query()->firstOrCreate(
            ['neighborhood_id' => $qGalaxies->id, 'code' => 'AV-ETO'],
            ['name' => 'Avenue Étoile', 'description' => 'Avenue centrale du quartier Les Galaxies', 'status' => 'active']
        );

        $avTerre = Avenue::query()->firstOrCreate(
            ['neighborhood_id' => $qGalaxies->id, 'code' => 'AV-TER'],
            ['name' => 'Avenue Terre', 'description' => 'Avenue calme à usage résidentiel exclusif', 'status' => 'active']
        );

        $avJupiter = Avenue::query()->firstOrCreate(
            ['neighborhood_id' => $qOrion->id, 'code' => 'AV-JUP'],
            ['name' => 'Avenue Jupiter', 'description' => 'Avenue pavée du quartier Orion', 'status' => 'active']
        );

    }
}
