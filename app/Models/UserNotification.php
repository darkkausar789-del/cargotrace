<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class UserNotification extends Model
{
    protected $table = 'notifications';
    protected $fillable = ['user_id', 'shipment_id', 'message', 'read_at'];
    protected function casts(): array { return ['read_at' => 'datetime']; }
}
