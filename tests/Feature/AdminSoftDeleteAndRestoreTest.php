<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Blog;
use App\Models\BulkOrderInquiry;
use App\Models\Category;
use App\Models\ContactInquiry;
use App\Models\Coupon;
use App\Models\GalleryItem;
use App\Models\Membership;
use App\Models\MetaTrackingEvent;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Role;
use App\Models\Slider;
use App\Models\User;
use App\Models\WaterCollectionLead;
use App\Models\WaterCollectionPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSoftDeleteAndRestoreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'admin@haridwarbliss.test',
            'is_admin' => true,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'name' => 'Devotee User',
            'email' => 'devotee@haridwarbliss.test',
            'is_admin' => false,
            'is_active' => true,
        ]);
    }

    public function test_customer_cannot_access_admin_trash_or_restore_routes(): void
    {
        $this->actingAs($this->customer)
            ->get(route('admin.trash.index'))
            ->assertStatus(403);

        $this->actingAs($this->customer)
            ->post(route('admin.trash.restore', ['type' => 'orders', 'id' => 1]))
            ->assertStatus(403);

        $this->actingAs($this->customer)
            ->post(route('admin.trash.restoreAll'))
            ->assertStatus(403);

        $this->actingAs($this->customer)
            ->delete(route('admin.trash.forceDelete', ['type' => 'orders', 'id' => 1]))
            ->assertStatus(403);

        $this->actingAs($this->customer)
            ->delete(route('admin.trash.empty'))
            ->assertStatus(403);
    }

    public function test_admin_can_soft_delete_and_restore_every_admin_resource(): void
    {
        Storage::fake('public');

        $productImage = UploadedFile::fake()->image('product.jpg')->store('products', 'public');
        $categoryImage = UploadedFile::fake()->image('category.jpg')->store('categories', 'public');
        $sliderImage = UploadedFile::fake()->image('slider.jpg')->store('sliders', 'public');
        $blogImage = UploadedFile::fake()->image('blog.jpg')->store('blogs', 'public');
        $galleryImage = UploadedFile::fake()->image('gallery.jpg')->store('gallery', 'public');
        $batchImage = UploadedFile::fake()->image('batch.jpg')->store('batches/images', 'public');

        $category = Category::create([
            'name' => 'Trash Test Category',
            'slug' => 'trash-test-category',
            'image' => $categoryImage,
            'is_active' => true,
        ]);

        $batch = Batch::create([
            'batch_number' => 'HB-TRASH-001',
            'sourcing_ghat' => 'Har Ki Pauri',
            'collection_date' => now()->subDay(),
            'packaging_date' => now(),
            'image' => $batchImage,
            'status' => Batch::STATUS_READY,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'batch_id' => $batch->id,
            'name' => 'Trash Test Bottle',
            'slug' => 'trash-test-bottle',
            'price' => 249,
            'stock' => 20,
            'image' => $productImage,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '500 ml Copper Sealed',
            'sku' => 'HB-VAR-500',
            'price' => 249,
            'stock' => 10,
            'is_active' => true,
        ]);

        $slider = Slider::create([
            'title' => 'Trash Test Slider',
            'image' => $sliderImage,
            'is_active' => true,
        ]);

        $blog = Blog::create([
            'title' => 'Trash Test Blog',
            'slug' => 'trash-test-blog',
            'content' => 'Sacred reflection from Haridwar.',
            'image' => $blogImage,
            'is_published' => true,
        ]);

        $galleryItem = GalleryItem::create([
            'title' => 'Trash Test Gallery',
            'media_type' => 'image',
            'image' => $galleryImage,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'HB-ORD-TRASH-1',
            'user_id' => $this->customer->id,
            'batch_id' => $batch->id,
            'subtotal' => 249,
            'total_amount' => 249,
            'order_status' => 'placed',
            'qr_token' => 'QR-TRASH-1',
            'shipping_address' => [
                'recipient_name' => 'Devotee User',
                'address_line1' => 'Har Ki Pauri Road',
                'city' => 'Haridwar',
                'state' => 'Uttarakhand',
                'postal_code' => '249401',
            ],
        ]);

        $membership = Membership::create([
            'user_id' => $this->customer->id,
            'status' => 'active',
            'fee_paid' => 500,
            'validity_years' => 5,
            'starts_at' => now(),
            'expires_at' => now()->addYears(5),
            'invoice_number' => 'INV-TRASH-001',
        ]);

        $coupon = Coupon::create([
            'code' => 'TRASH10',
            'name' => 'Trash Test Coupon',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        $contactInquiry = ContactInquiry::create([
            'name' => 'Contact Devotee',
            'email' => 'contact-trash@haridwarbliss.test',
            'subject' => 'Pooja Query',
            'message' => 'Need clarity on Gangajal batch date.',
        ]);

        $bulkInquiry = BulkOrderInquiry::create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'name' => 'Temple Trust',
            'phone' => '9876543210',
            'quantity' => 100,
        ]);

        $waterPackage = WaterCollectionPackage::create([
            'name' => '2 Litre Sacred Copper Vessel',
            'quantity_litres' => 2,
            'unit' => 'Litre',
            'container_type' => 'Copper Sealed',
            'price' => 499,
            'is_active' => true,
        ]);

        $waterLead = WaterCollectionLead::create([
            'lead_number' => 'HB-LEAD-TRASH-1',
            'name' => 'Pilgrim Lead',
            'mobile' => '9876501234',
            'delivery_address' => 'Civil Lines',
            'hotel_or_dharamshala' => 'Ganga Bhawan Dharamshala',
            'package_id' => $waterPackage->id,
            'package_name' => $waterPackage->name,
            'water_quantity' => '2 Litre',
            'quantity_count' => 1,
            'unit_price' => 499,
            'total_price' => 499,
        ]);

        $review = Review::create([
            'product_id' => $product->id,
            'user_id' => $this->customer->id,
            'order_id' => $order->id,
            'rating' => 5,
            'title' => 'Pure & Divine',
            'comment' => 'Sealed cleanly at the ghat.',
            'status' => 'approved',
        ]);

        $metaEvent = MetaTrackingEvent::create([
            'event_id' => 'evt_trash_test_001',
            'event_name' => 'Purchase',
            'event_time' => time(),
            'status' => 'sent',
        ]);

        $otherAdmin = User::factory()->create([
            'name' => 'Sub Admin',
            'email' => 'subadmin@haridwarbliss.test',
            'is_admin' => true,
            'is_active' => true,
        ]);

        // Soft-delete every resource via its admin destroy endpoint (and variant via Eloquent)
        $this->actingAs($this->admin)->delete(route('admin.reviews.destroy', $review))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.orders.destroy', $order))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.memberships.destroy', $membership))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.meta-tracking.destroy', $metaEvent))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.coupons.destroy', $coupon))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.contact-inquiries.destroy', $contactInquiry))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.bulk-inquiries.destroy', $bulkInquiry))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.water-collection-leads.destroy', $waterLead))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.water-collection-packages.destroy', $waterPackage))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.sliders.destroy', $slider))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.blogs.destroy', $blog))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.gallery.destroy', $galleryItem))->assertSessionHas('success');
        $variant->delete();
        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $product))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.categories.destroy', $category))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.batches.destroy', $batch))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('admin.admins.destroy', $otherAdmin))->assertSessionHas('success');

        $expectedTrashed = [
            'reviews' => $review->id,
            'orders' => $order->id,
            'memberships' => $membership->id,
            'meta_tracking_events' => $metaEvent->id,
            'coupons' => $coupon->id,
            'contact_inquiries' => $contactInquiry->id,
            'bulk_order_inquiries' => $bulkInquiry->id,
            'water_collection_leads' => $waterLead->id,
            'water_collection_packages' => $waterPackage->id,
            'sliders' => $slider->id,
            'blogs' => $blog->id,
            'gallery_items' => $galleryItem->id,
            'product_variants' => $variant->id,
            'products' => $product->id,
            'categories' => $category->id,
            'batches' => $batch->id,
            'users' => $otherAdmin->id,
        ];

        foreach ($expectedTrashed as $table => $id) {
            $this->assertSoftDeleted($table, ['id' => $id]);
        }

        // Media files must stay intact on soft-delete so restore recovers everything cleanly
        Storage::disk('public')->assertExists($productImage);
        Storage::disk('public')->assertExists($categoryImage);
        Storage::disk('public')->assertExists($sliderImage);
        Storage::disk('public')->assertExists($blogImage);
        Storage::disk('public')->assertExists($galleryImage);
        Storage::disk('public')->assertExists($batchImage);

        // Trash UI loads with filter & search
        $this->actingAs($this->admin)
            ->get(route('admin.trash.index'))
            ->assertStatus(200)
            ->assertSee('Trash & Restore');

        $this->actingAs($this->admin)
            ->get(route('admin.trash.index', ['type' => 'orders', 'search' => 'HB-ORD-TRASH-1']))
            ->assertStatus(200)
            ->assertSee('HB-ORD-TRASH-1');

        // Restore every single resource through TrashController
        $restoreTypes = [
            'batches' => ['table' => 'batches', 'id' => $batch->id],
            'categories' => ['table' => 'categories', 'id' => $category->id],
            'products' => ['table' => 'products', 'id' => $product->id],
            'product_variants' => ['table' => 'product_variants', 'id' => $variant->id],
            'orders' => ['table' => 'orders', 'id' => $order->id],
            'reviews' => ['table' => 'reviews', 'id' => $review->id],
            'memberships' => ['table' => 'memberships', 'id' => $membership->id],
            'meta_events' => ['table' => 'meta_tracking_events', 'id' => $metaEvent->id],
            'coupons' => ['table' => 'coupons', 'id' => $coupon->id],
            'contact_inquiries' => ['table' => 'contact_inquiries', 'id' => $contactInquiry->id],
            'bulk_inquiries' => ['table' => 'bulk_order_inquiries', 'id' => $bulkInquiry->id],
            'water_leads' => ['table' => 'water_collection_leads', 'id' => $waterLead->id],
            'water_packages' => ['table' => 'water_collection_packages', 'id' => $waterPackage->id],
            'sliders' => ['table' => 'sliders', 'id' => $slider->id],
            'blogs' => ['table' => 'blogs', 'id' => $blog->id],
            'gallery' => ['table' => 'gallery_items', 'id' => $galleryItem->id],
            'users' => ['table' => 'users', 'id' => $otherAdmin->id],
        ];

        foreach ($restoreTypes as $type => $info) {
            $this->actingAs($this->admin)
                ->post(route('admin.trash.restore', ['type' => $type, 'id' => $info['id']]))
                ->assertSessionHas('success');

            $this->assertNotSoftDeleted($info['table'], ['id' => $info['id']]);
        }
    }

    public function test_admin_can_bulk_soft_delete_orders_and_restore_all_from_trash(): void
    {
        $orderA = Order::create([
            'order_number' => 'HB-BULK-DEL-A',
            'user_id' => $this->customer->id,
            'subtotal' => 149,
            'total_amount' => 149,
            'order_status' => 'placed',
            'qr_token' => 'QR-BULK-A',
            'shipping_address' => ['recipient_name' => 'A', 'address_line1' => 'Ghat', 'city' => 'Haridwar', 'state' => 'UK', 'postal_code' => '249401'],
        ]);

        $orderB = Order::create([
            'order_number' => 'HB-BULK-DEL-B',
            'user_id' => $this->customer->id,
            'subtotal' => 299,
            'total_amount' => 299,
            'order_status' => 'placed',
            'qr_token' => 'QR-BULK-B',
            'shipping_address' => ['recipient_name' => 'B', 'address_line1' => 'Ghat', 'city' => 'Haridwar', 'state' => 'UK', 'postal_code' => '249401'],
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.orders.bulkUpdate'), [
                'order_ids' => [$orderA->id, $orderB->id],
                'bulk_action' => 'delete',
            ])
            ->assertSessionHas('success');

        $this->assertSoftDeleted('orders', ['id' => $orderA->id]);
        $this->assertSoftDeleted('orders', ['id' => $orderB->id]);

        $this->actingAs($this->admin)
            ->post(route('admin.trash.restoreAll'), ['type' => 'orders'])
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted('orders', ['id' => $orderA->id]);
        $this->assertNotSoftDeleted('orders', ['id' => $orderB->id]);
    }

    public function test_soft_deleting_review_updates_product_rating_and_restoring_recalculates_it(): void
    {
        $category = Category::create(['name' => 'Gangajal', 'slug' => 'gangajal-rating', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Rated Bottle',
            'slug' => 'rated-bottle',
            'price' => 199,
            'stock' => 15,
            'rating' => 5.00,
            'reviews_count' => 1,
            'is_active' => true,
        ]);

        Review::create([
            'product_id' => $product->id,
            'user_id' => $this->customer->id,
            'rating' => 5,
            'comment' => 'Blessed Gangajal.',
            'status' => 'approved',
        ]);

        $secondUser = User::factory()->create();
        $secondReview = Review::create([
            'product_id' => $product->id,
            'user_id' => $secondUser->id,
            'rating' => 3,
            'comment' => 'Good sacred packaging.',
            'status' => 'approved',
        ]);

        $product->recalculateRating();
        $this->assertEquals(2, (int) $product->fresh()->reviews_count);
        $this->assertEquals(4.0, (float) $product->fresh()->rating);

        $this->actingAs($this->admin)->delete(route('admin.reviews.destroy', $secondReview));

        $this->assertSoftDeleted('reviews', ['id' => $secondReview->id]);
        $this->assertEquals(1, (int) $product->fresh()->reviews_count);
        $this->assertEquals(5.0, (float) $product->fresh()->rating);

        $this->actingAs($this->admin)
            ->post(route('admin.trash.restore', ['type' => 'reviews', 'id' => $secondReview->id]))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted('reviews', ['id' => $secondReview->id]);
        $this->assertEquals(2, (int) $product->fresh()->reviews_count);
        $this->assertEquals(4.0, (float) $product->fresh()->rating);
    }

    public function test_admin_cannot_delete_self_but_can_soft_delete_and_restore_other_admin_with_roles(): void
    {
        $role = Role::create([
            'name' => 'Operations Manager',
            'slug' => 'operations-manager',
        ]);

        $otherAdmin = User::factory()->create([
            'name' => 'Operations Admin',
            'email' => 'ops@haridwarbliss.test',
            'is_admin' => true,
            'is_active' => true,
        ]);
        $otherAdmin->roles()->attach($role->id);

        // Self-delete stays forbidden
        $this->actingAs($this->admin)
            ->delete(route('admin.admins.destroy', $this->admin->id))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted('users', ['id' => $this->admin->id]);

        // Soft-delete other admin keeps role_user pivot intact
        $this->actingAs($this->admin)
            ->delete(route('admin.admins.destroy', $otherAdmin->id))
            ->assertSessionHas('success');
        $this->assertSoftDeleted('users', ['id' => $otherAdmin->id]);
        $this->assertDatabaseHas('role_user', ['user_id' => $otherAdmin->id, 'role_id' => $role->id]);

        // Restore preserves roles
        $this->actingAs($this->admin)
            ->post(route('admin.trash.restore', ['type' => 'users', 'id' => $otherAdmin->id]))
            ->assertSessionHas('success');
        $this->assertNotSoftDeleted('users', ['id' => $otherAdmin->id]);
        $this->assertTrue($otherAdmin->fresh()->roles->contains('id', $role->id));

        // Force delete removes user and detaches roles
        $this->actingAs($this->admin)->delete(route('admin.admins.destroy', $otherAdmin->id));
        $this->actingAs($this->admin)
            ->delete(route('admin.trash.forceDelete', ['type' => 'users', 'id' => $otherAdmin->id]))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $otherAdmin->id]);
        $this->assertDatabaseMissing('role_user', ['user_id' => $otherAdmin->id]);
    }

    public function test_force_delete_and_empty_trash_permanently_remove_records_and_media(): void
    {
        Storage::fake('public');

        $productImage = UploadedFile::fake()->image('prod-force.jpg')->store('products', 'public');
        $galleryImage = UploadedFile::fake()->image('prod-gallery.jpg')->store('products/gallery', 'public');
        $sliderImage = UploadedFile::fake()->image('slide-force.jpg')->store('sliders', 'public');
        $blogImage = UploadedFile::fake()->image('blog-force.jpg')->store('blogs', 'public');

        $category = Category::create(['name' => 'Force Cat', 'slug' => 'force-cat', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Force Product',
            'slug' => 'force-product',
            'price' => 399,
            'stock' => 5,
            'image' => $productImage,
            'gallery' => [$galleryImage],
            'is_active' => true,
        ]);

        $slider = Slider::create(['title' => 'Force Slider', 'image' => $sliderImage, 'is_active' => true]);
        $blog = Blog::create(['title' => 'Force Blog', 'slug' => 'force-blog', 'content' => 'Test', 'image' => $blogImage, 'is_published' => true]);

        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $product));
        $this->actingAs($this->admin)->delete(route('admin.sliders.destroy', $slider));
        $this->actingAs($this->admin)->delete(route('admin.blogs.destroy', $blog));

        // Media preserved while in trash
        Storage::disk('public')->assertExists($productImage);
        Storage::disk('public')->assertExists($galleryImage);
        Storage::disk('public')->assertExists($sliderImage);
        Storage::disk('public')->assertExists($blogImage);

        // Single permanent force delete
        $this->actingAs($this->admin)
            ->delete(route('admin.trash.forceDelete', ['type' => 'products', 'id' => $product->id]))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        Storage::disk('public')->assertMissing($productImage);
        Storage::disk('public')->assertMissing($galleryImage);

        // Empty remaining trash
        $this->actingAs($this->admin)
            ->delete(route('admin.trash.empty'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sliders', ['id' => $slider->id]);
        $this->assertDatabaseMissing('blogs', ['id' => $blog->id]);
        Storage::disk('public')->assertMissing($sliderImage);
        Storage::disk('public')->assertMissing($blogImage);
    }

    public function test_dependent_views_render_safely_when_parent_category_product_or_user_is_soft_deleted(): void
    {
        $category = Category::create(['name' => 'Archived Category', 'slug' => 'archived-category', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Safe Product',
            'slug' => 'safe-product',
            'price' => 149,
            'stock' => 10,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'HB-SAFE-ORD-1',
            'user_id' => $this->customer->id,
            'subtotal' => 149,
            'total_amount' => 149,
            'order_status' => 'placed',
            'qr_token' => 'QR-SAFE-1',
            'shipping_address' => [
                'recipient_name' => 'Safe Devotee',
                'address_line1' => 'Ghat Marg',
                'city' => 'Haridwar',
                'state' => 'Uttarakhand',
                'postal_code' => '249401',
            ],
        ]);

        $membership = Membership::create([
            'user_id' => $this->customer->id,
            'status' => 'active',
            'fee_paid' => 500,
            'validity_years' => 5,
            'starts_at' => now(),
            'expires_at' => now()->addYears(5),
            'invoice_number' => 'INV-SAFE-001',
        ]);

        $review = Review::create([
            'product_id' => $product->id,
            'user_id' => $this->customer->id,
            'rating' => 5,
            'comment' => 'Great!',
            'status' => 'approved',
        ]);

        // Soft-delete parents
        $category->delete();
        $product->delete();
        $this->customer->delete();

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('admin.orders.packingSlip', $order))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('admin.memberships.index'))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('admin.reviews.index'))->assertStatus(200);

        // Restore product (while its category remains soft-deleted) and verify public product view still renders safely
        $product->restore();
        $this->get(route('products.show', $product->slug))->assertStatus(200);
    }
}
