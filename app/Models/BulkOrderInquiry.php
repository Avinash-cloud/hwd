<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class BulkOrderInquiry extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'product_name',
        'name',
        'email',
        'phone',
        'quantity',
        'address',
        'city',
        'state',
        'pincode',
        'message',
        'status',
        'admin_notes',
        'ip_address',
        'user_agent',
        'meta_fbp',
        'meta_fbc',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'landing_page',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public static function hasTable(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $has = Schema::hasTable('bulk_order_inquiries');
            } catch (\Throwable) {
                $has = false;
            }
        }

        return $has;
    }

    /**
     * Get the associated product if it exists.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
