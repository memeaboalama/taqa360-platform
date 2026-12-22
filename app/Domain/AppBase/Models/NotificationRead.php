<?php

namespace App\Domain\AppBase\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationRead extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'notifiable_type',
        'notifiable_id',
        'source',
        'notification_id',
        'read_at',
    ];

    protected $casts = ['read_at' => 'datetime'];
}
