<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\OrderMailService;

class OrderObserver
{
    public function __construct(
        protected OrderMailService $orderMailService
    ) {}

    /**
     * Send confirmation email whenever a new order is created directly.
     */
    public function created(Order $order): void
    {
        if (OrderMailService::isAutoCreatedNotificationSuppressed()) {
            return;
        }

        $this->orderMailService->sendOrderPlaced($order);
    }

    /**
     * Send status notification whenever order_status transitions from any side.
     */
    public function updated(Order $order): void
    {
        if (! $order->wasChanged('order_status')) {
            return;
        }

        $previousStatus = (string) ($order->getPrevious()['order_status'] ?? $order->getOriginal('order_status', ''));
        $newStatus = (string) $order->order_status;

        if ($newStatus === '' || $previousStatus === $newStatus) {
            return;
        }

        $this->orderMailService->handleStatusTransition($order, $previousStatus, $newStatus);
    }
}
