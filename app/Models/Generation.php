<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'pixelforge_id', 'prompt', 'submission_id', 'size', 'quality', 'reference_images',
    'estimate_minimum_microdollars', 'estimate_maximum_microdollars', 'retry_at',
    'submission_status',
    'credit_reservation_quarter_nanodollars',
])]
class Generation extends Model
{
    /**
     * @return array{
     *     reference_images: 'array',
     *     estimate_minimum_microdollars: 'integer',
     *     estimate_maximum_microdollars: 'integer',
     *     retry_at: 'datetime',
     * }
     */
    protected function casts(): array
    {
        return [
            'reference_images' => 'array',
            'estimate_minimum_microdollars' => 'integer',
            'estimate_maximum_microdollars' => 'integer',
            'retry_at' => 'datetime',
        ];
    }
}
