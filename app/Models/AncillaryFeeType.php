<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string|null $default_amount
 */
#[Fillable(['code', 'name', 'default_amount', 'pricing_options', 'is_system'])]
class AncillaryFeeType extends Model
{
    public const array CADASTRAL_CODES = ['cadastral_number', 'occupancy_certificate', 'registration_certificate'];

    public const array CONTRACT_CODES = [...self::CADASTRAL_CODES, 'development'];

    public const array DEVELOPMENT_OPTIONS = [
        0 => 'cash', 12 => 'one_year', 36 => 'three_years', 60 => 'five_years',
        120 => 'ten_years', 180 => 'fifteen_years', 240 => 'twenty_years',
    ];

    /** @return HasMany<AncillaryFee, $this> */
    public function fees(): HasMany
    {
        return $this->hasMany(AncillaryFee::class, 'fee_type', 'code');
    }

    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:2',
            'is_system' => 'boolean',
            'pricing_options' => 'array',
        ];
    }
}
