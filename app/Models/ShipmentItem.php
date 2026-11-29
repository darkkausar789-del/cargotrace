<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class ShipmentItem extends Model
{
    protected $fillable = ['description', 'quantity', 'weight_kg'];
    public function shipment() { return $this->belongsTo(Shipment::class); }
}
