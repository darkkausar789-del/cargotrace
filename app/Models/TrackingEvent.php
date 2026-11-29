<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class TrackingEvent extends Model
{
    protected $fillable = ['event_type', 'occurred_at', 'location_id', 'latitude', 'longitude', 'description', 'created_by'];
    protected $appends = ['is_exception'];

    protected function casts(): array { return ['occurred_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float']; }

    public function shipment() { return $this->belongsTo(Shipment::class); }
    public function location() { return $this->belongsTo(Location::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function getIsExceptionAttribute(): bool { return $this->event_type === 'EXCEPTION'; }
}
