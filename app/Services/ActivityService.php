<?php
namespace App\Services;

use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\UserNotification;

class ActivityService
{
    public function log(string $action, string $entityType, int $entityId, ?string $details = null): void
    {
        AuditLog::create(['user_id' => auth()->id(), 'action' => $action, 'entity_type' => $entityType,
            'entity_id' => $entityId, 'details' => $details]);
    }

    public function notifyCustomer(Shipment $s, string $message): void
    {
        UserNotification::create(['user_id' => $s->customer_id, 'shipment_id' => $s->id, 'message' => "{$s->shipment_number}: {$message}"]);
    }
}
