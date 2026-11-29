<?php
namespace App\Models;

use App\Services\EtaService;
use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    public const FLOW = ['CREATED', 'BOOKED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED'];

    // 'status' and 'shipment_number' are not fillable: only services may set them.
    protected $fillable = [
        'customer_id',
        'carrier_id',
        'origin_id',
        'destination_id',
        'cargo_type',
        'weight_kg',
        'volume_m3',
        'expected_departure',
        'expected_arrival',
        'estimated_arrival'
    ];
    protected $appends = ['delay'];

    protected function casts(): array
    {
        return [
            'expected_departure' => 'datetime',
            'expected_arrival' => 'datetime',
            'estimated_arrival' => 'datetime',
            'weight_kg' => 'float',
            'volume_m3' => 'float'
        ];
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
    public function carrier()
    {
        return $this->belongsTo(Carrier::class);
    }
    public function origin()
    {
        return $this->belongsTo(Location::class, 'origin_id');
    }
    public function destination()
    {
        return $this->belongsTo(Location::class, 'destination_id');
    }
    public function items()
    {
        return $this->hasMany(ShipmentItem::class);
    }
    public function events()
    {
        return $this->hasMany(TrackingEvent::class)->orderBy('occurred_at')->orderBy('id');
    }
    public function latestEvent()
    {
        return $this->hasOne(TrackingEvent::class)->latestOfMany('occurred_at');
    }
    public function exceptions()
    {
        return $this->hasMany(ShipmentException::class);
    }

    public function getDelayAttribute(): ?array
    {
        // Partial models (loaded with selected columns only) have no dates, so skip the calculation.
        if (!array_key_exists('estimated_arrival', $this->attributes) || !array_key_exists('expected_arrival', $this->attributes)) {
            return null;
        }
        return app(EtaService::class)->evaluate($this);
    }
    public function scopeVisibleTo($q, User $u)
    {
        return $u->isStaff() ? $q : $q->where('customer_id', $u->id);
    }
}
