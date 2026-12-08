<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    // 'role' is intentionally NOT fillable (mass-assignment protection).
    protected $fillable = ['name', 'email', 'password'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function shipments() { return $this->hasMany(Shipment::class, 'customer_id'); }
    public function trackingEvents() { return $this->hasMany(TrackingEvent::class, 'created_by'); }
    public function reportedExceptions() { return $this->hasMany(ShipmentException::class, 'reported_by'); }

    public function isAdmin(): bool { return $this->role === 'admin'; }
    public function isStaff(): bool { return in_array($this->role, ['admin', 'operator'], true); }
}
