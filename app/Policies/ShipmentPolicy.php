<?php
namespace App\Policies;

use App\Models\Shipment;
use App\Models\User;

// Auto-discovered by Laravel (Shipment => ShipmentPolicy).
class ShipmentPolicy
{
    public function viewAny(User $u): bool { return true; }
    public function view(User $u, Shipment $s): bool { return $u->isStaff() || $s->customer_id === $u->id; }
    public function create(User $u): bool { return $u->isStaff(); }
    public function update(User $u, Shipment $s): bool { return $u->isStaff(); }
    public function delete(User $u, Shipment $s): bool { return $u->isAdmin(); }
}
