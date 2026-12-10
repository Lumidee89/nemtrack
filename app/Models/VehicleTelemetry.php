<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VehicleTelemetry extends Model { protected $table='vehicle_telemetry'; protected $guarded=[]; protected $hidden=['io']; protected function casts(): array { return ['recorded_at'=>'datetime','latitude'=>'float','longitude'=>'float','speed'=>'float','heading'=>'float','battery_level'=>'float','external_voltage'=>'float','backup_battery_voltage'=>'float','movement'=>'boolean','io'=>'array']; } }
