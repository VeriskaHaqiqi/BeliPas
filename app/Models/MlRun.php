<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MlRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['historical_replay' => 'boolean', 'completed_at' => 'datetime'];
    }
}
