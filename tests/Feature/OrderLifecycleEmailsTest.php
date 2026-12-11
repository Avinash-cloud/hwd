<?php

namespace Tests\Feature;

use App\Mail\OfflineMembershipWelcomeMail;
use App\Mail\OrderCancelledMail;
use App\Mail\OrderDeliveredMail;
use App\Mail\OrderDispatchedMail;
use App\Mail\OrderOutForDeliveryMail;
use App\Mail\OrderPlacedMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class OrderLifecycleEmailsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private Batch $batch;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.default' => 'array',
            'mail.always_cc' => 'sales@haridwarbliss.com',
            'services.nimbuspost.mock_mode' => true,
            'services.nimbuspost.auto_create_shipment' => true,
            'services.nimbuspost.webhook_secret' => 'test_webhook_secret',
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Store Admin',
            'email' => 'admin@haridwarbliss.test',
            'is_admin' => true,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'name' => 'Devotee Customer',
            'email' => 'devotee@example.com',
            'phone' => '7042482555',
            'is_admin' => false,
            'is_active' => true,
        ]);

        $this->batch = Batch::create([
            'batch_number' => 'HB-MAIL-BATCH-001',
            'sourcing_ghat' => 'Har Ki Pauri, Haridwar',
            'collection_date' => now()->subDays(3),
            'packaging_date' => now()->subDay(),
            'status' => Batch::STATUS_READY,
        ]);

        $category = Category::create([
            'name' => 'Sacred Gangajal',
            'slug' => 'sacred-gangajal-mail-test',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'category_id' => $category->id,
            'batch_id' => $this->batch->id,
            'name' => 'Haridwar Gangajal 500ml',
            'slug' => 'haridwar-gangajal-500ml-mail',
            'price' => 299.00,
            'stock' => 100,
            'is_active' => true,
            'is_gangajal' => true,
        ]);
    }

    private function createOrder(array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'order_number' => 'HB-MAIL-' . uniqid(),
            'user_id' => $this->customer->id,
            'batch_id' => $this->batch->id,
            'subtotal' => 299.00,
            'shipping_amount' => 50.00,
            'total_amount' => 349.00,
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'order_status' => 'new',
            'qr_token' => 'QR-MAIL-' . uniqid(),
            'shipping_address' => [
                'recipient_name' => 'Devotee Customer',
                'phone' => '7042482555',
                'email' => $this->customer->email,
                'address_line1' => '12 Ganga Path',
                'city' => 'Haridwar',
                'state' => 'Uttarakhand',
                'postal_code' => '249401',
                'country' => 'India',
            ],
        ], $overrides));

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_price' => 299.00,
            'quantity' => 1,
            'total_price' => 299.00,
        ]);

        return $order;
    }

    public function test_checkout_order_creation_sends_single_order_placed_email_with_items_and_cc(): void
    {
        SiteSetting::set('guest_checkout_enabled', '1');
        Mail::fake();

        $this->actingAs($this->customer)->post(route('cart.add'), [
            'product_id' => $this->product->id,
            'quantity' => 2,
        ])->assertRedirect();

        $response = $this->actingAs($this->customer)->post(route('checkout.store'), [
            'recipient_name' => 'Devotee Customer',
            'phone' => '7042482555',
            'address_line1' => '22 Brahmakund Lane',
            'city' => 'Haridwar',
            'state' => 'Uttarakhand',
            'postal_code' => '249401',
            'payment_method' => 'mock',
        ]);

        $response->assertRedirect();

        Mail::assertSentCount(1);
        Mail::assertSent(OrderPlacedMail::class, function (OrderPlacedMail $mail): bool {
            return $mail->hasTo($this->customer->email)
                && $mail->hasCc('sales@haridwarbliss.com')
                && $mail->order->items->count() === 1;
        });
    }

    public function test_direct_order_creation_automatically_sends_order_placed_email_with_cc(): void
    {
        Mail::fake();

        $order = $this->createOrder(['order_status' => 'placed']);

        Mail::assertSentCount(1);
        Mail::assertSent(OrderPlacedMail::class, function (OrderPlacedMail $mail) use ($order): bool {
            return $mail->order->id === $order->id
                && $mail->hasTo($this->customer->email)
                && $mail->hasCc('sales@haridwarbliss.com');
        });
    }

    public function test_admin_single_status_transitions_send_email_for_every_state_and_cc_sales(): void
    {
        $order = $this->createOrder(['order_status' => 'new']);

        $transitions = [
            'confirmed' => OrderStatusUpdatedMail::class,
            'batched' => OrderStatusUpdatedMail::class,
            'dispatched' => OrderDispatchedMail::class,
            'in_transit' => OrderStatusUpdatedMail::class,
            'out_for_delivery' => OrderOutForDeliveryMail::class,
            'delivered' => OrderDeliveredMail::class,
            'cancelled' => OrderCancelledMail::class,
            'placed' => OrderStatusUpdatedMail::class,
            'new' => OrderStatusUpdatedMail::class,
        ];

        foreach ($transitions as $targetStatus => $expectedMailable) {
            Mail::fake();

            $response = $this->actingAs($this->admin)->post(route('admin.orders.status', $order->id), [
                'order_status' => $targetStatus,
            ]);

            $response->assertRedirect();
            $response->assertSessionHas('success');
            $this->assertSame($targetStatus, $order->fresh()->order_status);

            Mail::assertSentCount(1);
            Mail::assertSent($expectedMailable, function ($mail) use ($order): bool {
                return $mail->order->id === $order->id
                    && $mail->hasTo($this->customer->email)
                    && $mail->hasCc('sales@haridwarbliss.com');
            });
        }

        // Submitting an unchanged status should not send duplicate mail
        Mail::fake();
        $this->actingAs($this->admin)->post(route('admin.orders.status', $order->id), [
            'order_status' => 'new',
        ])->assertRedirect();
        Mail::assertNothingSent();
    }

    public function test_admin_bulk_status_update_nimbuspost_booking_refresh_and_batch_assignment_send_emails_with_cc(): void
    {
        $orderA = $this->createOrder(['order_status' => 'new']);
        $orderB = $this->createOrder(['order_status' => 'new', 'awb_number' => 'NP44556677']);

        // 1. Admin booking NimbusPost moves orderA from 'new' -> 'confirmed'
        Mail::fake();
        $this->actingAs($this->admin)
            ->post(route('admin.orders.nimbusShip', $orderA->id))
            ->assertRedirect();

        $this->assertSame('confirmed', $orderA->fresh()->order_status);
        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) use ($orderA): bool {
            return $mail->order->id === $orderA->id
                && $mail->resolvedStatus === 'confirmed'
                && $mail->hasTo($this->customer->email)
                && $mail->hasCc('sales@haridwarbliss.com');
        });

        // 2. Admin assigning batch with mark_batched moves orderA from 'confirmed' -> 'batched'
        Mail::fake();
        $this->actingAs($this->admin)
            ->post(route('admin.batches.assignOrders', $this->batch), [
                'order_ids' => [$orderA->id],
                'mark_batched' => '1',
            ])
            ->assertRedirect();

        $this->assertSame('batched', $orderA->fresh()->order_status);
        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) use ($orderA): bool {
            return $mail->order->id === $orderA->id
                && $mail->resolvedStatus === 'batched'
                && $mail->hasCc('sales@haridwarbliss.com');
        });

        // 3. Admin bulk status update notifies every selected order whose status changes
        Mail::fake();
        $this->actingAs($this->admin)
            ->post(route('admin.orders.bulkUpdate'), [
                'order_ids' => [$orderA->id, $orderB->id],
                'bulk_action' => 'update_status',
                'target_status' => 'in_transit',
            ])
            ->assertRedirect();

        $this->assertSame('in_transit', $orderA->fresh()->order_status);
        $this->assertSame('in_transit', $orderB->fresh()->order_status);
        Mail::assertSentCount(2);
        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail): bool {
            return $mail->resolvedStatus === 'in_transit'
                && $mail->hasCc('sales@haridwarbliss.com');
        });

        // 4. Admin refreshing live courier tracking transitions 'confirmed' -> 'dispatched' and sends email
        $orderC = $this->createOrder(['order_status' => 'confirmed', 'awb_number' => 'NP99881122']);
        Mail::fake();
        $this->actingAs($this->admin)
            ->get(route('admin.orders.nimbusTrack', $orderC->id))
            ->assertRedirect();

        $this->assertSame('dispatched', $orderC->fresh()->order_status);
        Mail::assertSent(OrderDispatchedMail::class, function (OrderDispatchedMail $mail) use ($orderC): bool {
            return $mail->order->id === $orderC->id
                && $mail->hasCc('sales@haridwarbliss.com');
        });
    }

    public function test_customer_cancellation_and_courier_webhook_and_model_updates_send_single_email_with_cc(): void
    {
        $cancelOrder = $this->createOrder(['order_status' => 'confirmed']);

        Mail::fake();
        $this->actingAs($this->customer)->post(route('orders.cancel', $cancelOrder->order_number), [
            'reason' => 'Changed delivery plan',
        ])->assertRedirect();

        $this->assertSame('cancelled', $cancelOrder->fresh()->order_status);
        Mail::assertSentCount(1);
        Mail::assertSent(OrderCancelledMail::class, function (OrderCancelledMail $mail) use ($cancelOrder): bool {
            return $mail->order->id === $cancelOrder->id
                && $mail->hasTo($this->customer->email)
                && $mail->hasCc('sales@haridwarbliss.com');
        });

        // Courier webhook progression sends exact single email per state change with CC
        $webhookOrder = $this->createOrder([
            'order_status' => 'confirmed',
            'awb_number' => 'NP-WH-8899',
        ]);

        Mail::fake();
        $this->postJson(route('webhooks.nimbuspost'), [
            'data' => [
                'awb' => 'NP-WH-8899',
                'current_status' => 'In Transit',
                'status_code' => 'IN_TRANSIT',
            ],
        ], ['X-NimbusPost-Signature' => 'test_webhook_secret'])->assertOk();
        Mail::assertSentCount(1);
        Mail::assertSent(OrderDispatchedMail::class, fn(OrderDispatchedMail $mail): bool => $mail->hasCc('sales@haridwarbliss.com'));

        Mail::fake();
        $this->postJson(route('webhooks.nimbuspost'), [
            'data' => [
                'awb' => 'NP-WH-8899',
                'current_status' => 'Out for Delivery',
                'status_code' => 'OFD',
            ],
        ], ['X-NimbusPost-Signature' => 'test_webhook_secret'])->assertOk();
        $this->assertSame('out_for_delivery', $webhookOrder->fresh()->order_status);
        Mail::assertSentCount(1);
        Mail::assertSent(OrderOutForDeliveryMail::class, fn(OrderOutForDeliveryMail $mail): bool => $mail->hasCc('sales@haridwarbliss.com'));

        Mail::fake();
        $this->postJson(route('webhooks.nimbuspost'), [
            'data' => [
                'awb' => 'NP-WH-8899',
                'current_status' => 'Delivered',
                'status_code' => 'DEL',
            ],
        ], ['X-NimbusPost-Signature' => 'test_webhook_secret'])->assertOk();
        $this->assertSame('delivered', $webhookOrder->fresh()->order_status);
        Mail::assertSentCount(1);
        Mail::assertSent(OrderDeliveredMail::class, fn(OrderDeliveredMail $mail): bool => $mail->hasCc('sales@haridwarbliss.com'));

        // Soft-deleting and restoring an order must not send status update notifications
        Mail::fake();
        $this->actingAs($this->admin)->delete(route('admin.orders.destroy', $webhookOrder))->assertRedirect();
        $this->actingAs($this->admin)->post(route('admin.trash.restore', ['type' => 'orders', 'id' => $webhookOrder->id]))->assertRedirect();
        Mail::assertNothingSent();
    }

    public function test_every_outgoing_mail_adds_sales_cc_at_transport_layer(): void
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $transport->flush();

        $order = $this->createOrder(['order_status' => 'new']);

        Mail::raw('General plain notification', function ($message): void {
            $message->to('devotee@example.com')->subject('General Notification');
        });

        $membership = Membership::create([
            'user_id' => $this->customer->id,
            'status' => 'active',
            'fee_paid' => 500,
            'validity_years' => 5,
            'starts_at' => now(),
            'expires_at' => now()->addYears(5),
            'invoice_number' => 'INV-CC-001',
        ]);

        Mail::to($this->customer->email)->send(new OfflineMembershipWelcomeMail($membership));

        $order->update(['order_status' => 'confirmed']);

        $sentMessages = $transport->messages();
        $this->assertGreaterThanOrEqual(4, count($sentMessages));

        foreach ($sentMessages as $sentMessage) {
            $original = $sentMessage->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $original);

            $ccAddresses = array_map(
                static fn($address): string => strtolower($address->getAddress()),
                $original->getCc()
            );

            $this->assertContains('sales@haridwarbliss.com', $ccAddresses);
        }
    }
}
