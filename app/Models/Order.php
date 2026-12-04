<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'order_number',
        'user_id',
        'guest_email',
        'batch_id',
        'membership_subscription_id',
        'billing_period',
        'subtotal',
        'total_taxable_amount',
        'total_gst_amount',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'discount_amount',
        'coupon_code',
        'coupon_discount',
        'shipping_amount',
        'total_amount',
        'payment_method',
        'payment_status',
        'payment_id',
        'order_status',
        'inventory_deducted',
        'tracking_number',
        'courier_name',
        'nimbuspost_order_id',
        'nimbuspost_shipment_id',
        'awb_number',
        'courier_id',
        'label_url',
        'manifest_url',
        'nimbuspost_status',
        'tracking_history',
        'qr_token',
        'shipping_address',
        'billing_address',
        'customer_notes',
        'admin_notes',
        'dispatched_at',
        'delivered_at',
        'cancelled_at',
        'cancellation_reason',
        'meta_fbp',
        'meta_fbc',
        'meta_client_ip',
        'meta_user_agent',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'landing_page',
        'meta_purchase_event_id',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total_taxable_amount' => 'decimal:2',
            'total_gst_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'coupon_discount' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'inventory_deducted' => 'boolean',
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'tracking_history' => 'array',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function membershipSubscription(): BelongsTo
    {
        return $this->belongsTo(MembershipSubscription::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Determine if order contains a free monthly member product.
     */
    public function hasFreeMonthlyItem(): bool
    {
        if ($this->relationLoaded('items')) {
            return $this->items->contains('is_free_monthly_bottle', true);
        }

        return $this->items()->where('is_free_monthly_bottle', true)->exists();
    }

    /**
     * Determine if this order was placed as a guest.
     */
    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Get resolved customer name.
     */
    public function getCustomerNameAttribute(): string
    {
        return $this->shipping_address['recipient_name'] ?? $this->user?->name ?? 'Devotee';
    }

    /**
     * Get resolved customer email.
     */
    public function getCustomerEmailAttribute(): ?string
    {
        $candidates = [
            $this->shipping_address['email'] ?? null,
            $this->guest_email,
            $this->user?->email,
        ];

        foreach ($candidates as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $email = trim($candidate);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }

    /**
     * Get resolved customer phone.
     */
    public function getCustomerPhoneAttribute(): ?string
    {
        return $this->shipping_address['phone'] ?? $this->user?->phone;
    }

    /**
     * Get the verification URL for the order's QR code.
     */
    public function getVerificationUrlAttribute(): string
    {
        return url('/verify/'.$this->qr_token);
    }

    /**
     * Determine if order has an associated NimbusPost shipment booked.
     */
    public function hasNimbusPostShipment(): bool
    {
        return ! empty($this->nimbuspost_shipment_id) || ! empty($this->awb_number);
    }

    /**
     * Determine if order can be cancelled.
     */
    public function canCancel(): bool
    {
        return ! in_array($this->order_status, ['cancelled', 'delivered']);
    }

    /**
     * Determine if order is cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->order_status === 'cancelled';
    }

    /**
     * Get public tracking URL for devotee.
     */
    public function getTrackingUrlAttribute(): ?string
    {
        $awb = $this->awb_number ?: $this->tracking_number;

        if (! $awb) {
            return null;
        }

        return 'https://ship.nimbuspost.com/shipping/tracking/'.$awb;
    }
}
