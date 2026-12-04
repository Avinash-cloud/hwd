<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStatusUpdatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $resolvedStatus;

    public function __construct(
        public Order $order,
        public ?string $previousStatus = null,
        ?string $newStatus = null
    ) {
        $this->resolvedStatus = $newStatus ?: (string) $order->order_status;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->statusMeta()['subject'],
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $meta = $this->statusMeta();

        return new Content(
            view: 'emails.orders.status-updated',
            with: [
                'order' => $this->order,
                'previousStatus' => $this->previousStatus,
                'previousStatusLabel' => $this->previousStatus ? self::formatStatusLabel($this->previousStatus) : null,
                'newStatus' => $this->resolvedStatus,
                'newStatusLabel' => $meta['label'],
                'headline' => $meta['headline'],
                'statusMessage' => $meta['message'],
                'accentColor' => $meta['accentColor'],
                'badgeBg' => $meta['badgeBg'],
                'badgeText' => $meta['badgeText'],
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    /**
     * Format a machine order status string into a readable label.
     */
    public static function formatStatusLabel(string $status): string
    {
        return match ($status) {
            'new' => 'New Order',
            'placed' => 'Placed',
            'confirmed' => 'Confirmed',
            'batched' => 'Batched at Har Ki Pauri',
            'dispatched' => 'Dispatched',
            'in_transit' => 'In Transit',
            'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            default => ucwords(str_replace('_', ' ', $status)),
        };
    }

    /**
     * Resolve status-specific subject, headline, message, and visual palette.
     *
     * @return array{label: string, subject: string, headline: string, message: string, accentColor: string, badgeBg: string, badgeText: string}
     */
    protected function statusMeta(): array
    {
        $orderNumber = $this->order->order_number;
        $label = self::formatStatusLabel($this->resolvedStatus);

        return match ($this->resolvedStatus) {
            'new' => [
                'label' => $label,
                'subject' => "Order Status: New Review #{$orderNumber} - Haridwar Bliss",
                'headline' => 'Order Received & Under Review',
                'message' => 'Your sacred order is registered and queued for verification by our Haridwar fulfillment sevaks.',
                'accentColor' => '#D97706',
                'badgeBg' => '#FEF3C7',
                'badgeText' => '#92400E',
            ],
            'placed' => [
                'label' => $label,
                'subject' => "Order Placed #{$orderNumber} - Haridwar Bliss",
                'headline' => 'Sacred Order Placed Successfully',
                'message' => 'We have received your order details and will confirm consecration and dispatch preparation shortly.',
                'accentColor' => '#D97706',
                'badgeBg' => '#FEF3C7',
                'badgeText' => '#92400E',
            ],
            'confirmed' => [
                'label' => $label,
                'subject' => "Order Confirmed & Verified #{$orderNumber} - Haridwar Bliss",
                'headline' => 'Your Sacred Order Is Confirmed',
                'message' => 'Our Haridwar fulfillment team has verified your order and begun preparing your consecrated offerings.',
                'accentColor' => '#2563EB',
                'badgeBg' => '#EFF6FF',
                'badgeText' => '#1D4ED8',
            ],
            'batched' => [
                'label' => $label,
                'subject' => "Order Consecrated & Batched #{$orderNumber} - Haridwar Bliss",
                'headline' => 'Assigned to Consecrated Haridwar Batch',
                'message' => 'Your order has been linked to a lab-tested Har Ki Pauri batch and is undergoing sacred tamper-evident packaging for dispatch.',
                'accentColor' => '#4F46E5',
                'badgeBg' => '#EEF2FF',
                'badgeText' => '#4338CA',
            ],
            'in_transit' => [
                'label' => $label,
                'subject' => "Sacred Shipment In Transit #{$orderNumber} - Haridwar Bliss",
                'headline' => 'Your Sacred Parcel Is In Transit',
                'message' => 'Your consecrated parcel is moving smoothly through our courier network on its journey to your home.',
                'accentColor' => '#0284C7',
                'badgeBg' => '#F0F9FF',
                'badgeText' => '#0369A1',
            ],
            default => [
                'label' => $label,
                'subject' => "Order Status Update: {$label} #{$orderNumber} - Haridwar Bliss",
                'headline' => "Order Status Updated to {$label}",
                'message' => "The status of your sacred order #{$orderNumber} has been updated to {$label}.",
                'accentColor' => '#D97706',
                'badgeBg' => '#FEF3C7',
                'badgeText' => '#92400E',
            ],
        };
    }
}
