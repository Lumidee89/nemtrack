<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'speed' => 'float'];
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }
}
