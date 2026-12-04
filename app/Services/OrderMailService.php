<?php

namespace App\Services;

use App\Mail\OrderCancelledMail;
use App\Mail\OrderDeliveredMail;
use App\Mail\OrderDispatchedMail;
use App\Mail\OrderOutForDeliveryMail;
use App\Mail\OrderPlacedMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OrderMailService
{
    /**
     * Nesting depth guard for multi-step order creation flows that attach items
     * and logistics before calling sendOrderPlaced() explicitly.
     */
    protected static int $suppressAutoCreatedDepth = 0;

    /**
     * Execute a callback while deferring automatic created-order emails so callers
     * creating OrderItems and booking NimbusPost can dispatch OrderPlacedMail afterward.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutCreatedNotification(callable $callback): mixed
    {
        self::$suppressAutoCreatedDepth++;

        try {
            return $callback();
        } finally {
            self::$suppressAutoCreatedDepth = max(0, self::$suppressAutoCreatedDepth - 1);
        }
    }

    /**
     * Determine whether automatic order-created notifications are currently deferred.
     */
    public static function isAutoCreatedNotificationSuppressed(): bool
    {
        return self::$suppressAutoCreatedDepth > 0;
    }

    /**
     * Resolve the configured global CC email address when valid.
     */
    public static function alwaysCcEmail(): ?string
    {
        $cc = trim((string) config('mail.always_cc', ''));

        if ($cc === '' || ! filter_var($cc, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $cc;
    }

    /**
     * Route any order status transition to the appropriate notification email.
     */
    public function handleStatusTransition(Order $order, ?string $previousStatus, string $newStatus): bool
    {
        return match ($newStatus) {
            'dispatched' => $this->sendOrderDispatched($order),
            'out_for_delivery' => $this->sendOrderOutForDelivery($order),
            'delivered' => $this->sendOrderDelivered($order),
            'cancelled' => $this->sendOrderCancelled($order, $order->cancellation_reason),
            default => $this->sendOrderStatusUpdated($order, $previousStatus, $newStatus),
        };
    }

    /**
     * Send order confirmation/placed email to customer.
     */
    public function sendOrderPlaced(Order $order): bool
    {
        $order->loadMissing(['items.product', 'batch', 'user']);

        return $this->sendToDevotee($order, new OrderPlacedMail($order), 'order_placed');
    }

    /**
     * Send general status update email for transitions such as confirmed, batched, or in_transit.
     */
    public function sendOrderStatusUpdated(Order $order, ?string $previousStatus = null, ?string $newStatus = null): bool
    {
        $order->loadMissing(['items.product', 'batch', 'user']);
        $resolvedStatus = $newStatus ?: (string) $order->order_status;

        return $this->sendToDevotee(
            $order,
            new OrderStatusUpdatedMail($order, $previousStatus, $resolvedStatus),
            "order_status_{$resolvedStatus}"
        );
    }

    /**
     * Send shipment dispatched email with AWB tracking details.
     */
    public function sendOrderDispatched(Order $order): bool
    {
        $order->loadMissing(['items.product', 'batch', 'user']);

        return $this->sendToDevotee($order, new OrderDispatchedMail($order), 'order_dispatched');
    }

    /**
     * Send notification when parcel is out for delivery today.
     */
    public function sendOrderOutForDelivery(Order $order): bool
    {
        $order->loadMissing(['items.product', 'batch', 'user']);

        return $this->sendToDevotee($order, new OrderOutForDeliveryMail($order), 'order_out_for_delivery');
    }

    /**
     * Send order delivered email with authenticity verification and puja instructions.
     */
    public function sendOrderDelivered(Order $order): bool
    {
        $order->loadMissing(['items.product', 'batch', 'user']);

        return $this->sendToDevotee($order, new OrderDeliveredMail($order), 'order_delivered');
    }

    /**
     * Send order cancellation notice.
     */
    public function sendOrderCancelled(Order $order, ?string $reason = null): bool
    {
        if ($reason) {
            $order->cancellation_reason = $reason;
        }

        $order->loadMissing(['items.product', 'batch', 'user']);

        return $this->sendToDevotee($order, new OrderCancelledMail($order), 'order_cancelled');
    }

    /**
     * Safely send mailable to resolved customer email with global CC and error handling.
     */
    protected function sendToDevotee(Order $order, Mailable $mailable, string $eventType): bool
    {
        $recipientEmail = $order->customer_email;

        if (! $recipientEmail || ! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            Log::info("Order {$order->order_number}: No valid recipient email found for {$eventType} notification.");

            return false;
        }

        try {
            $pendingMail = Mail::to($recipientEmail);

            if ($cc = self::alwaysCcEmail()) {
                $pendingMail->cc($cc);
            }

            $pendingMail->send($mailable);
            Log::info("Order {$order->order_number}: Sent {$eventType} email to {$recipientEmail}");

            return true;
        } catch (\Throwable $e) {
            Log::error("Order {$order->order_number}: Failed to send {$eventType} email to {$recipientEmail}: ".$e->getMessage());

            return false;
        }
    }
}
