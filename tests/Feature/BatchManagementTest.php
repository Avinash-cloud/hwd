<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BatchManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'is_admin' => true,
        ]);

        $this->regularUser = User::factory()->create([
            'is_admin' => false,
        ]);
    }

    public function test_guest_cannot_access_admin_batches(): void
    {
        $response = $this->get(route('admin.batches.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_access_admin_batches(): void
    {
        $response = $this->actingAs($this->regularUser)->get(route('admin.batches.index'));

        $response->assertStatus(403);
    }

    public function test_admin_can_filter_search_and_sort_batches_with_status_counts(): void
    {
        $readyOlder = Batch::create([
            'batch_number' => 'HB-GANG-2026-001',
            'sourcing_ghat' => 'Har Ki Pauri, Haridwar',
            'collection_date' => now()->subDays(10),
            'packaging_date' => now()->subDays(9),
            'purity_notes' => 'pH 7.8 Verified',
            'lab_certificate_path' => '/certificates/cert-1.pdf',
            'status' => Batch::STATUS_READY,
        ]);

        $readyNewest = Batch::create([
            'batch_number' => 'HB-GANG-2026-002',
            'sourcing_ghat' => 'Brahmakund Ghat, Haridwar',
            'collection_date' => now()->subDays(2),
            'packaging_date' => now()->subDay(),
            'status' => Batch::STATUS_READY,
        ]);

        $dispatchedBatch = Batch::create([
            'batch_number' => 'HB-GANG-2026-003',
            'sourcing_ghat' => 'Subhash Ghat, Haridwar',
            'collection_date' => now()->subDays(20),
            'packaging_date' => now()->subDays(19),
            'status' => Batch::STATUS_DISPATCHED,
        ]);

        $indexRes = $this->actingAs($this->admin)->get(route('admin.batches.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSee('HB-GANG-2026-001');
        $indexRes->assertSee('HB-GANG-2026-002');
        $indexRes->assertSee('HB-GANG-2026-003');
        $indexRes->assertSee('Auto-Checkout');

        $counts = $indexRes->viewData('counts');
        $this->assertSame(3, $counts['all']);
        $this->assertSame(2, $counts['ready']);
        $this->assertSame(1, $counts['dispatched']);
        $this->assertSame(0, $counts['archived']);
        $this->assertSame($readyNewest->id, $indexRes->viewData('activeCheckoutBatchId'));

        $searchRes = $this->actingAs($this->admin)->get(route('admin.batches.index', [
            'status' => 'ready',
            'certificate' => 'with',
            'search' => 'Har Ki Pauri',
        ]));
        $searchRes->assertStatus(200);
        $searchRes->assertSee($readyOlder->batch_number);
        $searchRes->assertDontSee($readyNewest->batch_number);
        $searchRes->assertDontSee($dispatchedBatch->batch_number);
    }

    public function test_admin_can_create_batch_with_uploaded_photo_and_lab_certificate(): void
    {
        Storage::fake('public');

        $photo = UploadedFile::fake()->image('ghat.jpg', 800, 600);
        $certificate = UploadedFile::fake()->create('lab-report.pdf', 250, 'application/pdf');

        $response = $this->actingAs($this->admin)->post(route('admin.batches.store'), [
            'batch_number' => 'HB-GANG-2026-010',
            'sourcing_ghat' => 'Brahmakund, Har Ki Pauri, Haridwar',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'description' => 'Morning Aarti collection',
            'purity_notes' => 'pH 7.8, Zero Coliform',
            'image_file' => $photo,
            'lab_certificate_file' => $certificate,
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'status' => Batch::STATUS_READY,
        ]);

        $response->assertRedirect(route('admin.batches.index'));

        $batch = Batch::where('batch_number', 'HB-GANG-2026-010')->first();
        $this->assertNotNull($batch);
        $this->assertNotNull($batch->image);
        $this->assertNotNull($batch->lab_certificate_path);

        Storage::disk('public')->assertExists($batch->image);
        Storage::disk('public')->assertExists($batch->lab_certificate_path);
    }

    public function test_create_validation_rejects_invalid_packaging_date_and_duplicate_code(): void
    {
        Batch::create([
            'batch_number' => 'HB-DUP-001',
            'sourcing_ghat' => 'Haridwar Ghat',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'status' => Batch::STATUS_READY,
        ]);

        $response = $this->actingAs($this->admin)
            ->from(route('admin.batches.create'))
            ->post(route('admin.batches.store'), [
                'batch_number' => 'HB-DUP-001',
                'sourcing_ghat' => 'Haridwar Ghat',
                'collection_date' => '2026-12-05',
                'packaging_date' => '2026-12-03',
                'status' => 'ready',
            ]);

        $response->assertRedirect(route('admin.batches.create'));
        $response->assertSessionHasErrors(['batch_number', 'packaging_date']);
    }

    public function test_admin_can_clone_batch_from_create_page(): void
    {
        $source = Batch::create([
            'batch_number' => 'HB-GANG-2026-001',
            'sourcing_ghat' => 'Brahmakund Sacred Ghat',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'description' => 'Brahma Muhurta collection',
            'purity_notes' => 'pH 7.9, 0 CFU',
            'lab_certificate_path' => '/certificates/sample.pdf',
            'status' => Batch::STATUS_READY,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.batches.create', ['clone' => $source->id]));

        $response->assertStatus(200);
        $response->assertSee('Cloned from Batch #HB-GANG-2026-001');
        $response->assertSee('Brahmakund Sacred Ghat');
        $response->assertSee('HB-GANG-2026-002');
    }

    public function test_admin_can_update_batch_and_remove_uploaded_media(): void
    {
        Storage::fake('public');

        $oldImage = UploadedFile::fake()->image('old.jpg')->store('batches/images', 'public');
        $oldCert = UploadedFile::fake()->create('old.pdf', 50, 'application/pdf')->store('batches/certificates', 'public');

        $batch = Batch::create([
            'batch_number' => 'HB-UPD-001',
            'sourcing_ghat' => 'Old Ghat',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'image' => $oldImage,
            'lab_certificate_path' => $oldCert,
            'status' => Batch::STATUS_READY,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.batches.edit', $batch))
            ->assertOk()
            ->assertSee('Edit Batch #HB-UPD-001')
            ->assertSee('Old Ghat');

        $response = $this->actingAs($this->admin)->put(route('admin.batches.update', $batch), [
            'batch_number' => 'HB-UPD-001-REV',
            'sourcing_ghat' => 'Updated Har Ki Pauri',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-03',
            'remove_image' => '1',
            'remove_lab_certificate' => '1',
            'status' => Batch::STATUS_DISPATCHED,
        ]);

        $response->assertRedirect(route('admin.batches.index'));

        $fresh = $batch->fresh();
        $this->assertSame('HB-UPD-001-REV', $fresh->batch_number);
        $this->assertSame('Updated Har Ki Pauri', $fresh->sourcing_ghat);
        $this->assertSame(Batch::STATUS_DISPATCHED, $fresh->status);
        $this->assertNull($fresh->image);
        $this->assertNull($fresh->lab_certificate_path);

        Storage::disk('public')->assertMissing($oldImage);
        Storage::disk('public')->assertMissing($oldCert);
    }

    public function test_admin_can_quick_update_status_and_bulk_update_batches(): void
    {
        $batch1 = Batch::create([
            'batch_number' => 'HB-BULK-001',
            'sourcing_ghat' => 'Haridwar',
            'collection_date' => now()->subDays(3),
            'packaging_date' => now()->subDays(2),
            'status' => Batch::STATUS_READY,
        ]);

        $batch2 = Batch::create([
            'batch_number' => 'HB-BULK-002',
            'sourcing_ghat' => 'Haridwar',
            'collection_date' => now()->subDays(2),
            'packaging_date' => now()->subDay(),
            'status' => Batch::STATUS_READY,
        ]);

        $statusRes = $this->actingAs($this->admin)->post(route('admin.batches.status', $batch1), [
            'status' => Batch::STATUS_DISPATCHED,
        ]);
        $statusRes->assertSessionHas('success');
        $this->assertSame(Batch::STATUS_DISPATCHED, $batch1->fresh()->status);

        $bulkArchiveRes = $this->actingAs($this->admin)->post(route('admin.batches.bulkUpdate'), [
            'batch_ids' => [$batch1->id, $batch2->id],
            'bulk_action' => 'mark_archived',
        ]);
        $bulkArchiveRes->assertSessionHas('success');
        $this->assertSame(Batch::STATUS_ARCHIVED, $batch1->fresh()->status);
        $this->assertSame(Batch::STATUS_ARCHIVED, $batch2->fresh()->status);

        // Link an order to batch1 so bulk delete skips batch1 and deletes batch2
        $customer = User::factory()->create();
        Order::create([
            'order_number' => 'HB-ORD-LINK-1',
            'user_id' => $customer->id,
            'batch_id' => $batch1->id,
            'subtotal' => 149,
            'total_amount' => 149,
            'order_status' => 'new',
            'qr_token' => 'QR-LINK-1',
            'shipping_address' => ['recipient_name' => 'Devotee', 'address_line1' => 'Ghat', 'city' => 'Haridwar', 'state' => 'Uttarakhand', 'postal_code' => '249401'],
        ]);

        $bulkDeleteRes = $this->actingAs($this->admin)->post(route('admin.batches.bulkUpdate'), [
            'batch_ids' => [$batch1->id, $batch2->id],
            'bulk_action' => 'delete',
        ]);
        $bulkDeleteRes->assertSessionHas('success');
        $this->assertSoftDeleted('batches', ['id' => $batch1->id]);
        $this->assertSoftDeleted('batches', ['id' => $batch2->id]);
    }

    public function test_admin_can_view_show_page_and_assign_or_unlink_products_and_orders(): void
    {
        $batch = Batch::create([
            'batch_number' => 'HB-SHOW-001',
            'sourcing_ghat' => 'Har Ki Pauri',
            'collection_date' => now()->subDay(),
            'packaging_date' => now(),
            'status' => Batch::STATUS_READY,
        ]);

        $otherBatch = Batch::create([
            'batch_number' => 'HB-OTHER-002',
            'sourcing_ghat' => 'Har Ki Pauri',
            'collection_date' => now()->subDays(2),
            'packaging_date' => now()->subDay(),
            'status' => Batch::STATUS_READY,
        ]);

        $category = Category::create(['name' => 'Sacred Gangajal', 'slug' => 'sacred-gangajal']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Pure Gangajal 500ml',
            'slug' => 'pure-gangajal-500ml',
            'price' => 149,
            'stock' => 25,
            'is_gangajal' => true,
        ]);

        $customer = User::factory()->create();
        $order = Order::create([
            'order_number' => 'HB-ORD-SHOW-1',
            'user_id' => $customer->id,
            'subtotal' => 149,
            'total_amount' => 149,
            'order_status' => 'new',
            'inventory_deducted' => false,
            'qr_token' => 'QR-SHOW-BATCH-1',
            'shipping_address' => ['recipient_name' => 'Aarav', 'address_line1' => 'Street 1', 'city' => 'Haridwar', 'state' => 'Uttarakhand', 'postal_code' => '249401'],
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 149,
            'quantity' => 2,
            'total_price' => 298,
        ]);

        $showRes = $this->actingAs($this->admin)->get(route('admin.batches.show', $batch));
        $showRes->assertStatus(200);
        $showRes->assertSee('HB-SHOW-001');
        $showRes->assertSee($product->name);
        $showRes->assertSee($order->order_number);

        // Assign product
        $this->actingAs($this->admin)->post(route('admin.batches.assignProducts', $batch), [
            'product_ids' => [$product->id],
        ])->assertSessionHas('success');
        $this->assertSame($batch->id, $product->fresh()->batch_id);

        // Assign order and mark batched -> should also sync inventory (25 - 2 = 23)
        $this->actingAs($this->admin)->post(route('admin.batches.assignOrders', $batch), [
            'order_ids' => [$order->id],
            'mark_batched' => '1',
        ])->assertSessionHas('success');

        $freshOrder = $order->fresh();
        $this->assertSame($batch->id, $freshOrder->batch_id);
        $this->assertSame('batched', $freshOrder->order_status);
        $this->assertTrue($freshOrder->inventory_deducted);
        $this->assertSame(23, $product->fresh()->stock);

        // Unlinking from wrong batch returns 404
        $this->actingAs($this->admin)
            ->delete(route('admin.batches.unlinkOrder', [$otherBatch, $order]))
            ->assertStatus(404);

        // Unlink product & order from correct batch
        $this->actingAs($this->admin)
            ->delete(route('admin.batches.unlinkProduct', [$batch, $product]))
            ->assertSessionHas('success');
        $this->assertNull($product->fresh()->batch_id);

        $this->actingAs($this->admin)
            ->delete(route('admin.batches.unlinkOrder', [$batch, $order]))
            ->assertSessionHas('success');
        $this->assertNull($order->fresh()->batch_id);
    }

    public function test_admin_can_soft_delete_linked_batch_keeping_files_and_force_delete_removes_files(): void
    {
        Storage::fake('public');

        $imagePath = UploadedFile::fake()->image('ghat.jpg')->store('batches/images', 'public');
        $certPath = UploadedFile::fake()->create('cert.pdf', 50, 'application/pdf')->store('batches/certificates', 'public');

        $batch = Batch::create([
            'batch_number' => 'HB-DEL-001',
            'sourcing_ghat' => 'Haridwar',
            'collection_date' => now()->subDay(),
            'packaging_date' => now(),
            'image' => $imagePath,
            'lab_certificate_path' => $certPath,
            'status' => Batch::STATUS_READY,
        ]);

        $category = Category::create(['name' => 'Gangajal', 'slug' => 'gangajal']);
        Product::create([
            'category_id' => $category->id,
            'batch_id' => $batch->id,
            'name' => 'Test Bottle',
            'slug' => 'test-bottle',
            'price' => 149,
            'stock' => 10,
        ]);

        // Soft-delete succeeds even while linked, and keeps files intact for restoration
        $deleteRes = $this->actingAs($this->admin)->delete(route('admin.batches.destroy', $batch));
        $deleteRes->assertRedirect(route('admin.batches.index'));
        $deleteRes->assertSessionHas('success');
        $this->assertSoftDeleted('batches', ['id' => $batch->id]);

        Storage::disk('public')->assertExists($imagePath);
        Storage::disk('public')->assertExists($certPath);

        // Permanent force-delete via Trash removes row and files
        $forceRes = $this->actingAs($this->admin)->delete(
            route('admin.trash.forceDelete', ['type' => 'batches', 'id' => $batch->id])
        );
        $forceRes->assertSessionHas('success');
        $this->assertDatabaseMissing('batches', ['id' => $batch->id]);

        Storage::disk('public')->assertMissing($imagePath);
        Storage::disk('public')->assertMissing($certPath);
    }

    public function test_admin_can_download_qr_svg_print_label_and_public_verify_shows_certificate_and_photo(): void
    {
        Storage::fake('public');

        $imagePath = UploadedFile::fake()->image('ghat-proof.jpg')->store('batches/images', 'public');
        $certPath = UploadedFile::fake()->create('lab-assay.pdf', 80, 'application/pdf')->store('batches/certificates', 'public');

        $batch = Batch::create([
            'batch_number' => 'HB-QR-2026-099',
            'sourcing_ghat' => 'Brahmakund Ghat, Haridwar',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'image' => $imagePath,
            'lab_certificate_path' => $certPath,
            'purity_notes' => 'pH 7.8 Verified',
            'status' => Batch::STATUS_READY,
        ]);

        $downloadRes = $this->actingAs($this->admin)->get(route('admin.batches.downloadQr', $batch));
        $downloadRes->assertStatus(200);
        $downloadRes->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $this->assertStringContainsString('<svg', $downloadRes->getContent());

        $labelRes = $this->actingAs($this->admin)->get(route('admin.batches.printQrLabel', $batch));
        $labelRes->assertStatus(200);
        $labelRes->assertSee('HB-QR-2026-099');
        $labelRes->assertSee('Brahmakund Ghat, Haridwar');

        $verifyRes = $this->get(route('verify.batch', $batch->batch_number));
        $verifyRes->assertStatus(200);
        $verifyRes->assertSee('View Official Lab Certificate');
        $verifyRes->assertSee('Batch #HB-QR-2026-099 Collection Proof');
    }

    public function test_admin_can_create_and_verify_batch_with_slash_separated_code(): void
    {
        $batchCode = 'NH/HBFB/2026-001';

        $response = $this->actingAs($this->admin)->post(route('admin.batches.store'), [
            'batch_number' => $batchCode,
            'sourcing_ghat' => 'Brahmakund, Har Ki Pauri, Haridwar',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'status' => Batch::STATUS_READY,
        ]);

        $response->assertRedirect(route('admin.batches.index'));

        $batch = Batch::where('batch_number', $batchCode)->first();
        $this->assertNotNull($batch);
        $this->assertStringEndsWith('/verify/NH/HBFB/2026-001', $batch->verification_url);

        $verifyRes = $this->get('/verify/NH/HBFB/2026-001');
        $verifyRes->assertStatus(200);
        $verifyRes->assertSee('Batch #NH/HBFB/2026-001');

        $this->actingAs($this->admin)
            ->get(route('admin.batches.printQrLabel', $batch))
            ->assertStatus(200)
            ->assertSee($batchCode);

        $this->actingAs($this->admin)
            ->get(route('admin.batches.downloadQr', $batch))
            ->assertStatus(200)
            ->assertHeader('Content-Disposition', 'attachment; filename="batch-nhhbfb2026-001-qr.svg"');
    }

    public function test_batch_code_validation_rejects_malformed_slashes_and_dot_segments(): void
    {
        foreach (['/NH/HBFB/2026-001', 'NH/HBFB/2026-001/', 'NH//HBFB/2026-001', 'NH/../2026-001', 'NH/./2026-001'] as $invalidCode) {
            $response = $this->actingAs($this->admin)
                ->from(route('admin.batches.create'))
                ->post(route('admin.batches.store'), [
                    'batch_number' => $invalidCode,
                    'sourcing_ghat' => 'Har Ki Pauri',
                    'collection_date' => '2026-12-01',
                    'packaging_date' => '2026-12-02',
                    'status' => Batch::STATUS_READY,
                ]);

            $response->assertRedirect(route('admin.batches.create'));
            $response->assertSessionHasErrors(['batch_number']);
        }
    }

    public function test_admin_can_upload_multiple_gallery_images_and_display_them_on_show_and_verify(): void
    {
        Storage::fake('public');

        $cover = UploadedFile::fake()->image('cover.jpg', 800, 600);
        $gallery1 = UploadedFile::fake()->image('ghat-1.jpg', 800, 600);
        $gallery2 = UploadedFile::fake()->image('ghat-2.png', 800, 600);

        $response = $this->actingAs($this->admin)->post(route('admin.batches.store'), [
            'batch_number' => 'NH/HBFB/2026-002',
            'sourcing_ghat' => 'Har Ki Pauri, Haridwar',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'image_file' => $cover,
            'gallery_files' => [$gallery1, $gallery2],
            'gallery_urls' => "https://example.com/extra-ghat.jpg\n",
            'status' => Batch::STATUS_READY,
        ]);

        $response->assertRedirect(route('admin.batches.index'));

        $batch = Batch::where('batch_number', 'NH/HBFB/2026-002')->first();
        $this->assertNotNull($batch);
        $this->assertNotNull($batch->image);
        $this->assertIsArray($batch->gallery);
        $this->assertCount(3, $batch->gallery);
        $this->assertCount(4, $batch->all_image_urls);

        Storage::disk('public')->assertExists($batch->image);
        Storage::disk('public')->assertExists($batch->gallery[0]);
        Storage::disk('public')->assertExists($batch->gallery[1]);

        $this->actingAs($this->admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertSee('4 photos');

        $verifyRes = $this->get(route('verify.batch', $batch->batch_number));
        $verifyRes->assertStatus(200);
        $verifyRes->assertSee('Collection Proof #1');
        $verifyRes->assertSee('Collection Proof #4');
    }

    public function test_admin_can_reorder_remove_and_clear_batch_gallery_images_and_trash_force_delete_cleans_up(): void
    {
        Storage::fake('public');

        $photoA = UploadedFile::fake()->image('a.jpg')->store('batches/gallery', 'public');
        $photoB = UploadedFile::fake()->image('b.jpg')->store('batches/gallery', 'public');
        $photoC = UploadedFile::fake()->image('c.jpg');

        $batch = Batch::create([
            'batch_number' => 'HB-GAL-UPD-001',
            'sourcing_ghat' => 'Haridwar',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'gallery' => [$photoA, $photoB],
            'status' => Batch::STATUS_READY,
        ]);

        // Keep only photoB, remove photoA, and add photoC
        $this->actingAs($this->admin)->put(route('admin.batches.update', $batch), [
            'batch_number' => 'HB-GAL-UPD-001',
            'sourcing_ghat' => 'Haridwar',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'gallery_managed' => '1',
            'keep_gallery' => [$photoB],
            'gallery_files' => [$photoC],
            'status' => Batch::STATUS_READY,
        ])->assertRedirect(route('admin.batches.index'));

        $fresh = $batch->fresh();
        $this->assertCount(2, $fresh->gallery);
        $this->assertSame($photoB, $fresh->gallery[0]);
        $photoCPath = $fresh->gallery[1];

        Storage::disk('public')->assertMissing($photoA);
        Storage::disk('public')->assertExists($photoB);
        Storage::disk('public')->assertExists($photoCPath);

        // Soft delete keeps gallery files; force delete via Trash removes all remaining gallery files
        $this->actingAs($this->admin)->delete(route('admin.batches.destroy', $fresh))->assertRedirect(route('admin.batches.index'));
        Storage::disk('public')->assertExists($photoB);
        Storage::disk('public')->assertExists($photoCPath);

        $this->actingAs($this->admin)->delete(route('admin.trash.forceDelete', ['type' => 'batches', 'id' => $fresh->id]))
            ->assertSessionHas('success');
        Storage::disk('public')->assertMissing($photoB);
        Storage::disk('public')->assertMissing($photoCPath);
    }

    public function test_gallery_files_validation_rejects_non_image_files(): void
    {
        Storage::fake('public');

        $invalidFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $response = $this->actingAs($this->admin)
            ->from(route('admin.batches.create'))
            ->post(route('admin.batches.store'), [
                'batch_number' => 'HB-GAL-ERR-001',
                'sourcing_ghat' => 'Har Ki Pauri',
                'collection_date' => '2026-12-01',
                'packaging_date' => '2026-12-02',
                'gallery_files' => [$invalidFile],
                'status' => Batch::STATUS_READY,
            ]);

        $response->assertRedirect(route('admin.batches.create'));
        $response->assertSessionHasErrors(['gallery_files.0']);
    }

    public function test_unified_photo_manifest_sets_first_photo_as_preview_and_supports_reordering_and_cloning(): void
    {
        Storage::fake('public');

        $photo1 = UploadedFile::fake()->image('one.jpg', 800, 600);
        $photo2 = UploadedFile::fake()->image('two.jpg', 800, 600);
        $photo3 = UploadedFile::fake()->image('three.jpg', 800, 600);

        // Create batch with 3 photos where the 1st slot becomes primary preview ($batch->image)
        $this->actingAs($this->admin)->post(route('admin.batches.store'), [
            'batch_number' => 'NH/HBFB/2026-003',
            'sourcing_ghat' => 'Har Ki Pauri',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'photo_manifest' => json_encode([
                ['type' => 'file', 'index' => 0],
                ['type' => 'file', 'index' => 1],
                ['type' => 'url', 'value' => 'https://example.com/ghat-remote.jpg'],
            ]),
            'photo_files' => [$photo1, $photo2],
            'status' => Batch::STATUS_READY,
        ])->assertRedirect(route('admin.batches.index'));

        $batch = Batch::where('batch_number', 'NH/HBFB/2026-003')->firstOrFail();
        $firstImagePath = $batch->image;
        $secondImagePath = $batch->gallery[0];
        $this->assertNotNull($firstImagePath);
        $this->assertCount(2, $batch->gallery);
        $this->assertSame('https://example.com/ghat-remote.jpg', $batch->gallery[1]);
        Storage::disk('public')->assertExists($firstImagePath);
        Storage::disk('public')->assertExists($secondImagePath);

        // Drag 2nd photo to 1st position (preview), remove URL, and append photo3
        $this->actingAs($this->admin)->put(route('admin.batches.update', $batch), [
            'batch_number' => 'NH/HBFB/2026-003',
            'sourcing_ghat' => 'Har Ki Pauri',
            'collection_date' => '2026-12-01',
            'packaging_date' => '2026-12-02',
            'photo_manifest' => json_encode([
                ['type' => 'existing', 'path' => $secondImagePath],
                ['type' => 'file', 'index' => 0],
            ]),
            'photo_files' => [$photo3],
            'status' => Batch::STATUS_READY,
        ])->assertRedirect(route('admin.batches.index'));

        $updated = $batch->fresh();
        $this->assertSame($secondImagePath, $updated->image);
        $this->assertCount(1, $updated->gallery);
        $thirdImagePath = $updated->gallery[0];
        Storage::disk('public')->assertMissing($firstImagePath);
        Storage::disk('public')->assertExists($secondImagePath);
        Storage::disk('public')->assertExists($thirdImagePath);

        // Clone batch: cloned local files are duplicated independently
        $this->actingAs($this->admin)->post(route('admin.batches.store'), [
            'batch_number' => 'NH/HBFB/2026-004',
            'sourcing_ghat' => 'Har Ki Pauri',
            'collection_date' => '2026-12-03',
            'packaging_date' => '2026-12-04',
            'clone_source_id' => $updated->id,
            'photo_manifest' => json_encode([
                ['type' => 'existing', 'path' => $secondImagePath],
            ]),
            'status' => Batch::STATUS_READY,
        ])->assertRedirect(route('admin.batches.index'));

        $cloned = Batch::where('batch_number', 'NH/HBFB/2026-004')->firstOrFail();
        $this->assertNotSame($secondImagePath, $cloned->image);
        Storage::disk('public')->assertExists($cloned->image);

        // Clearing all photos on cloned batch removes its own file without touching the original batch's file
        $this->actingAs($this->admin)->put(route('admin.batches.update', $cloned), [
            'batch_number' => 'NH/HBFB/2026-004',
            'sourcing_ghat' => 'Har Ki Pauri',
            'collection_date' => '2026-12-03',
            'packaging_date' => '2026-12-04',
            'photo_manifest' => '[]',
            'status' => Batch::STATUS_READY,
        ])->assertRedirect(route('admin.batches.index'));

        $this->assertNull($cloned->fresh()->image);
        $this->assertNull($cloned->fresh()->gallery);
        Storage::disk('public')->assertMissing($cloned->image);
        Storage::disk('public')->assertExists($secondImagePath);
    }
}
