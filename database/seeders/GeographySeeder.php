<?php

namespace Database\Seeders;

use App\Models\Avenue;
use App\Models\Neighborhood;
use App\Models\Plot;
use Illuminate\Database\Seeder;

class GeographySeeder extends Seeder
{
    public function run(): void
    {
        $bloc1 = $this->neighborhood('Q-BLOC-1', 'Grand Bloc 1', 'Parcelles 1 à 132 du plan de morcellement');
        $bloc2 = $this->neighborhood('Q-BLOC-2', 'Grand Bloc 2', 'Parcelles 133 à 264 du plan de morcellement');

        $this->avenue($bloc1, 'AV-SOL', 'Avenue Soleil', 'Voie latérale ouest du Grand Bloc 1');
        $etoile1 = $this->avenue($bloc1, 'AV-ETO', 'Avenue Étoile', 'Avenue du plan de morcellement');
        $lune1 = $this->avenue($bloc1, 'AV-LUN', 'Avenue Lune', 'Avenue du plan de morcellement');
        $mars1 = $this->avenue($bloc1, 'AV-MAR', 'Avenue Mars', 'Avenue du plan de morcellement');
        $jupiter1 = $this->avenue($bloc1, 'AV-JUP', 'Avenue Jupiter', 'Avenue du plan de morcellement');
        $mercure1 = $this->avenue($bloc1, 'AV-MER', 'Avenue Mercure', 'Avenue du plan de morcellement');
        $jupiterSud1 = $this->avenue($bloc1, 'AV-JUP-S', 'Avenue Jupiter Sud', 'Seconde avenue Jupiter, en bas du Grand Bloc 1');
        $this->avenue($bloc1, 'AV-LUM', 'Avenue Lumière', 'Voie séparative entre les deux grands blocs');

        $etoile2 = $this->avenue($bloc2, 'AV-ETO', 'Avenue Étoile', 'Avenue du plan de morcellement');
        $lune2 = $this->avenue($bloc2, 'AV-LUN', 'Avenue Lune', 'Avenue du plan de morcellement');
        $mars2 = $this->avenue($bloc2, 'AV-MAR', 'Avenue Mars', 'Avenue du plan de morcellement');
        $jupiter2 = $this->avenue($bloc2, 'AV-JUP', 'Avenue Jupiter', 'Avenue du plan de morcellement');
        $mercure2 = $this->avenue($bloc2, 'AV-MER', 'Avenue Mercure', 'Avenue du plan de morcellement');
        $jupiterSud2 = $this->avenue($bloc2, 'AV-JUP-S', 'Avenue Jupiter Sud', 'Seconde avenue Jupiter, en bas du Grand Bloc 2');
        $this->avenue($bloc2, 'AV-URA', 'Avenue Uranus', 'Voie latérale est du Grand Bloc 2');

        $this->seedPlots($etoile1, 1, 24);
        $this->seedPlots($lune1, 25, 48);
        $this->seedPlots($mars1, 49, 72);
        $this->seedPlots($jupiter1, 73, 96);
        $this->seedPlots($mercure1, 97, 120);
        $this->seedPlots($jupiterSud1, 121, 132);

        $this->seedPlots($etoile2, 133, 156);
        $this->seedPlots($lune2, 157, 180);
        $this->seedPlots($mars2, 181, 204);
        $this->seedPlots($jupiter2, 205, 228);
        $this->seedPlots($mercure2, 229, 252);
        $this->seedPlots($jupiterSud2, 253, 264);
    }

    private function neighborhood(string $code, string $name, string $description): Neighborhood
    {
        return Neighborhood::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $name, 'description' => $description, 'status' => 'active'],
        );
    }

    private function avenue(Neighborhood $neighborhood, string $code, string $name, string $description): Avenue
    {
        return Avenue::query()->firstOrCreate(
            ['neighborhood_id' => $neighborhood->id, 'code' => $code],
            ['name' => $name, 'description' => $description, 'status' => 'active'],
        );
    }

    private function seedPlots(Avenue $avenue, int $from, int $to): void
    {
        for ($number = $from; $number <= $to; $number++) {
            Plot::query()->firstOrCreate(
                ['reference' => sprintf('PLT-%04d', $number)],
                [
                    'plot_number' => (string) $number,
                    'avenue_id' => $avenue->id,
                    'commercial_status' => 'available',
                    'financial_status' => 'unpaid',
                    'administrative_status' => 'not_started',
                ],
            );
        }
    }
}
