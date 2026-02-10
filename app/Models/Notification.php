<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;

    public const TYPE_PAYMENT_RECEIVED = 'payment_received';

    public const TYPE_APPOINTMENT_CONFIRMED = 'appointment_confirmed';

    public const TYPE_APPOINTMENT_REMINDER = 'appointment_reminder';

    public const TYPE_APPOINTMENT_STARTED = 'appointment_started';

    protected $fillable = [
        'type',
        'title',
        'message',
        'notifiable_type',
        'notifiable_id',
        'data',
        'is_read',
    ];

    protected $casts = [
        'data' => 'array',
        'is_read' => 'boolean',
    ];

    public function notifiable()
    {
        return $this->morphTo();
    }
}
