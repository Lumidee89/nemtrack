<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleTelemetry;
use App\Services\AuditService;
use Illuminate\Http\Request;

class MobilityController extends Controller {
 public function index(Request $r){ $vehicles=Vehicle::with('latestTelemetry')->when($r->user()->role!=='super_admin',fn($q)=>$q->where('organization_id',$r->user()->organization_id))->orderBy('name')->get(); return response()->json(['success'=>true,'message'=>'Fleet retrieved.','data'=>$vehicles]); }
 public function store(Request $r){ $r->merge(['device_uid'=>preg_replace('/\s+/','',(string)$r->input('device_uid'))]); $d=$r->validate(['name'=>'required|string|max:100','registration_number'=>'required|string|max:30','device_uid'=>'required|string|max:100|unique:vehicles','device_model'=>'nullable|string|max:40','type'=>'nullable|string','driver_name'=>'nullable|string']); $v=Vehicle::create($d+['organization_id'=>$r->user()->organization_id]); AuditService::record($r,'vehicle.created',$v,$v->toArray()); return response()->json(['success'=>true,'message'=>'Vehicle added.','data'=>['vehicle'=>$v]],201); }
 public function telemetry(Request $r, Vehicle $vehicle){ abort_unless($vehicle->organization_id===$r->user()->organization_id,403); $d=$r->validate(['latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180','speed'=>'nullable|numeric|min:0','heading'=>'nullable|numeric|between:0,360','battery_level'=>'nullable|numeric|between:0,100','ignition'=>'nullable|in:on,off','recorded_at'=>'nullable|date']); $point=VehicleTelemetry::create($d+['organization_id'=>$vehicle->organization_id,'vehicle_id'=>$vehicle->id,'recorded_at'=>$d['recorded_at']??now()]); $vehicle->update(['status'=>'online','last_seen_at'=>now()]); return response()->json(['success'=>true,'message'=>'Telemetry recorded.','data'=>['telemetry'=>$point]],201); }

 /** Route history for the map: positions from the last N hours, oldest first. */
 public function trail(Request $r, Vehicle $vehicle){
  $this->authorizeVehicle($r,$vehicle);
  $hours=$r->validate(['hours'=>'nullable|integer|between:1,168'])['hours']??12;
  $points=VehicleTelemetry::where('vehicle_id',$vehicle->id)->where('recorded_at','>=',now()->subHours($hours))
   ->orderByDesc('recorded_at')->limit(2000)->get(['latitude','longitude','speed','heading','ignition','recorded_at'])->reverse()->values();
  return response()->json(['success'=>true,'message'=>'Vehicle trail retrieved.','data'=>['vehicle'=>$vehicle->load('latestTelemetry'),'hours'=>(int)$hours,'points'=>$points]]);
 }

 /** Recent tracker alerts (crash, towing, power cut, jamming, speeding). */
 public function events(Request $r, Vehicle $vehicle){
  $this->authorizeVehicle($r,$vehicle);
  return response()->json(['success'=>true,'message'=>'Vehicle alerts retrieved.','data'=>$vehicle->events()->latest('occurred_at')->limit(30)->get()]);
 }

 private function authorizeVehicle(Request $r, Vehicle $vehicle): void { abort_unless($r->user()->role==='super_admin'||$vehicle->organization_id===$r->user()->organization_id,403); }
}
