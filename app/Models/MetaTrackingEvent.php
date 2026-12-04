<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class MetaTrackingEvent extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'event_id',
        'event_name',
        'action_source',
        'event_time',
        'event_source_url',
        'user_data_keys',
        'custom_data',
        'trackable_type',
        'trackable_id',
        'status',
        'attempts',
        'http_status',
        'events_received',
        'fbtrace_id',
        'error_message',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'event_time' => 'integer',
            'user_data_keys' => 'array',
            'custom_data' => 'array',
            'attempts' => 'integer',
            'http_status' => 'integer',
            'events_received' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public static function hasTable(): bool
    {
        try {
            return Schema::hasTable('meta_tracking_events');
        } catch (\Throwable) {
            return false;
        }
    }

    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
