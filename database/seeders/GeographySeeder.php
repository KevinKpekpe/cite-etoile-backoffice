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

        $this->street($bloc1, 'AV-SOL', 'Avenue Soleil', 'Rue verticale ouest du Grand Bloc 1');
        $this->plots($bloc1, 'AV-ETO', 'Avenue Étoile', 1, 24);
        $this->plots($bloc1, 'AV-LUN', 'Avenue Lune', 25, 48);
        $this->plots($bloc1, 'AV-MAR', 'Avenue Mars', 49, 72);
        $this->plots($bloc1, 'AV-JUP', 'Avenue Jupiter', 73, 96);
        $this->plots($bloc1, 'AV-MER', 'Avenue Mercure', 97, 120);
        $this->plots($bloc1, 'AV-NEP', 'Avenue Neptune', 121, 132);
        $this->street($bloc1, 'AV-LUM', 'Avenue Lumière', 'Rue verticale entre les deux grands blocs');

        $this->plots($bloc2, 'AV-ETO', 'Avenue Étoile', 133, 156);
        $this->plots($bloc2, 'AV-LUN', 'Avenue Lune', 157, 180);
        $this->plots($bloc2, 'AV-MAR', 'Avenue Mars', 181, 204);
        $this->plots($bloc2, 'AV-JUP', 'Avenue Jupiter', 205, 228);
        $this->plots($bloc2, 'AV-MER', 'Avenue Mercure', 229, 252);
        $this->plots($bloc2, 'AV-NEP', 'Avenue Neptune', 253, 264);
        $this->street($bloc2, 'AV-URA', 'Avenue Uranus', 'Rue verticale est du Grand Bloc 2');
    }

    private function neighborhood(string $code, string $name, string $description): Neighborhood
    {
        return Neighborhood::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $name, 'description' => $description, 'status' => 'active'],
        );
    }

    private function street(Neighborhood $neighborhood, string $code, string $name, string $description): Avenue
    {
        return Avenue::query()->firstOrCreate(
            ['neighborhood_id' => $neighborhood->id, 'code' => $code],
            ['name' => $name, 'description' => $description, 'status' => 'active'],
        );
    }

    private function plots(Neighborhood $neighborhood, string $code, string $name, int $from, int $to): void
    {
        $avenue = $this->street($neighborhood, $code, $name, 'Rue du plan de morcellement');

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
