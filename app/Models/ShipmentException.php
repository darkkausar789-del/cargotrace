<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class ShipmentException extends Model
{
    public const TYPES = ['CUSTOMS_HOLD', 'WEATHER_DELAY', 'PORT_CONGESTION', 'DAMAGED', 'MISROUTED', 'DOCUMENTATION_ISSUE'];
    public const SEVERITIES = ['LOW', 'MEDIUM', 'HIGH'];
    public const STATUSES = ['OPEN', 'INVESTIGATING', 'RESOLVED'];

    protected $fillable = ['type', 'severity', 'description'];
    protected function casts(): array { return ['detected_at' => 'datetime', 'resolved_at' => 'datetime']; }
    public function shipment() { return $this->belongsTo(Shipment::class); }
}
