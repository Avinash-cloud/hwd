<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContactInquiry extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'subject',
        'amount',
        'payment_method',
        'payment_status',
        'razorpay_payment_id',
        'razorpay_order_id',
        'razorpay_signature',
        'message',
        'status',
        'admin_notes',
        'replied_at',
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
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'replied_at' => 'datetime',
        ];
    }
}
