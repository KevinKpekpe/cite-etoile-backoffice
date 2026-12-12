<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReferenceGenerator
{
    public function __construct(private SettingService $settings) {}

    /** @param class-string<Model> $model */
    public function generate(string $model, string $column, string $group, string $defaultPrefix): string
    {
        $prefix = $this->settings->value($group, 'prefix', $defaultPrefix);

        if ($group === 'customer') {
            return DB::transaction(function () use ($prefix, $model, $column): string {
                $year = now()->year;
                $sequences = DB::table('customer_number_sequences');
                $sequences->insertOrIgnore(['year' => $year, 'last_number' => 0]);
                $number = (int) $sequences->where('year', $year)->lockForUpdate()->value('last_number');

                do {
                    $reference = sprintf('%s%03d%02d', $prefix, ++$number, $year % 100);
                } while (DB::table((new $model)->getTable())->where($column, $reference)->exists());

                $sequences->where('year', $year)->update(['last_number' => $number]);

                return $reference;
            });
        }

        do {
            $reference = $prefix.'-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
        } while ($model::query()->where($column, $reference)->exists());

        return $reference;
    }
}
