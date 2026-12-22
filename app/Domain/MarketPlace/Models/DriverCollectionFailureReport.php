<?php

namespace App\Domain\MarketPlace\Models;

use Illuminate\Database\Eloquent\Model;

class DriverCollectionFailureReport extends Model
{
    public const OPEN_STATUSES = ['open', 'retry_requested', 'return_requested', 'driver_returned'];
    public const RETURN_BLOCKING_STATUSES = ['return_requested', 'driver_returned'];
    public const RETRY_ALLOWING_STATUSES = ['open', 'retry_requested'];

    protected $fillable = [
        'order_id',
        'driver_id',
        'failure_type',
        'reason',
        'driver_note',
        'status',
        'admin_instructions',
        'decided_by',
        'decided_at',
        'resolved_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function order(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MerchantOrder::class, 'order_id');
    }

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\Domain\Driver\Models\Driver::class, 'driver_id');
    }

    public function histories(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DriverCollectionFailureReportHistory::class, 'report_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function decider(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\Domain\Admin\Models\Admin::class, 'decided_by');
    }

    public function getReasonLabelAttribute(): string
    {
        $key = 'admin::home.collection_failure_reason_' . $this->reason;

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : (string) $this->reason;
    }
}
