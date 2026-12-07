<?php

namespace App\Models;

use Database\Factories\MeasurementConditionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'label', 'sort_order', 'is_active'])]
class MeasurementCondition extends Model
{
    /** @use HasFactory<MeasurementConditionFactory> */
    use HasFactory;

    public function displayOrder(): int
    {
        return match ($this->code) {
            'sebelum_cuci' => 1,
            'sesudah_cuci' => 2,
            'setelah_bakar' => 3,
            default => 4,
        };
    }

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
