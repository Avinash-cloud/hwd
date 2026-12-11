<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WaterCollectionLead;
use App\Models\WaterCollectionPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class WaterCollectionTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'email' => 'admin@test.com',
            'is_admin' => true,
        ]);
    }

    private function createCustomer(): User
    {
        return User::factory()->create([
            'email' => 'customer@test.com',
            'is_admin' => false,
        ]);
    }

    public function test_water_collection_page_is_accessible_and_seeds_default_packages(): void
    {
        $response = $this->get(route('water-collection'));

        $response->assertStatus(200);
        $response->assertSee('Haridwar Kumbh 2027 Ganga Jal Collection Service');
        $response->assertSee('हरिद्वार महाकुम्भ 2027 पवित्र गंगाजल संग्रह एवं देवस्थान होम डिलीवरी');
        $response->assertSee('1 Litre Sacred Kumbh 2027 Ganga Jal');
        $response->assertSee('Hotel / Dharamshala / Ashram Name');
        $response->assertSee('Resident Street Address');
        $response->assertSee('Submit Ganga Jal Collection Request');
        $response->assertDontSee('checkout.razorpay.com');
        $response->assertDontSee('water-collection/razorpay-order');

        $this->assertDatabaseHas('water_collection_packages', [
            'name' => '1 Litre Sacred Kumbh 2027 Ganga Jal',
            'is_active' => true,
        ]);
    }

    public function test_devotee_can_submit_kumbh_water_collection_lead(): void
    {
        WaterCollectionPackage::seedDefaultPackagesIfEmpty();
        $package = WaterCollectionPackage::first();

        $postData = [
            'name' => 'Rajesh Kumar Sharma',
            'mobile' => '+91 7042482555',
            'email' => 'rajesh.sharma@example.com',
            'delivery_address' => 'Flat 402, Shiv Ganga Apartments, Sector 62',
            'delivery_city' => 'Noida',
            'delivery_state' => 'Uttar Pradesh',
            'delivery_pincode' => '201309',
            'hotel_or_dharamshala' => 'Hotel Ganga Kinare, Haridwar',
            'pickup_room_or_landmark' => 'Room 204, Near Haridwar Station',
            'package_id' => $package->id,
            'quantity_count' => 2,
            'pickup_date' => now()->addDays(2)->format('Y-m-d'),
            'notes' => 'Shandilya Gotra, Auspicious Somvati Amavasya snan jal sankalp.',
        ];

        $response = $this->post(route('water-collection.store'), $postData);

        $lead = WaterCollectionLead::where('mobile', '+91 7042482555')->first();
        $this->assertNotNull($lead);
        $this->assertEquals('Rajesh Kumar Sharma', $lead->name);
        $this->assertEquals('Hotel Ganga Kinare, Haridwar', $lead->hotel_or_dharamshala);
        $this->assertEquals($package->price * 2, (float) $lead->total_price);
        $this->assertEquals('pending', $lead->status);

        $response->assertRedirect(route('water-collection.confirmed', ['lead_number' => $lead->lead_number]));

        // Visit the confirmed page
        $confirmedResponse = $this->get(route('water-collection.confirmed', ['lead_number' => $lead->lead_number]));
        $confirmedResponse->assertStatus(200);
        $confirmedResponse->assertSee($lead->lead_number);
        $confirmedResponse->assertSee('Hotel Ganga Kinare, Haridwar');
        $confirmedResponse->assertSee('Flat 402, Shiv Ganga Apartments');
        $confirmedResponse->assertSee('Service Request Submitted (No Online Payment)');
        $this->assertSame('inquiry', $lead->payment_method);
        $this->assertSame('unpaid', $lead->payment_status);
        $this->assertNull($lead->razorpay_payment_id);
    }

    public function test_water_collection_lead_validation_errors(): void
    {
        $response = $this->post(route('water-collection.store'), []);

        $response->assertSessionHasErrors([
            'name',
            'mobile',
            'delivery_address',
            'hotel_or_dharamshala',
            'package_id',
            'quantity_count',
        ]);
    }

    public function test_admin_can_view_and_filter_water_collection_leads(): void
    {
        $admin = $this->createAdmin();

        $lead = WaterCollectionLead::create([
            'lead_number' => 'KMB-20261119-TEST',
            'name' => 'Smt. Sunita Verma',
            'mobile' => '+91 9811223344',
            'email' => 'sunita@example.com',
            'delivery_address' => 'House 12, Civil Lines',
            'delivery_city' => 'Jaipur',
            'delivery_state' => 'Rajasthan',
            'delivery_pincode' => '302006',
            'hotel_or_dharamshala' => 'Birla Dharamshala, Haridwar',
            'pickup_room_or_landmark' => 'Block B Room 12',
            'package_name' => '5 Litres Maha Kumbh Pavitra Canister',
            'water_quantity' => '5 Litres',
            'quantity_count' => 1,
            'unit_price' => 501.00,
            'total_price' => 501.00,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.water-collection-leads.index'));

        $response->assertStatus(200);
        $response->assertSee('KMB-20261119-TEST');
        $response->assertSee('Smt. Sunita Verma');
        $response->assertSee('Birla Dharamshala, Haridwar');

        // Show page
        $showResponse = $this->actingAs($admin)->get(route('admin.water-collection-leads.show', $lead));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Smt. Sunita Verma');
        $showResponse->assertSee('Birla Dharamshala, Haridwar');
        $showResponse->assertSee('House 12, Civil Lines');
    }

    public function test_admin_can_update_lead_status_and_notes(): void
    {
        $admin = $this->createAdmin();

        $lead = WaterCollectionLead::create([
            'lead_number' => 'KMB-20261119-UPDT',
            'name' => 'Alok Nath',
            'mobile' => '+91 9999988888',
            'delivery_address' => 'Varanasi Ghat Road',
            'hotel_or_dharamshala' => 'Ganga Lahari Hotel',
            'package_name' => '2 Litres Sacred Family Snan Pack',
            'water_quantity' => '2 Litres',
            'quantity_count' => 1,
            'unit_price' => 251.00,
            'total_price' => 251.00,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.water-collection-leads.update', $lead), [
            'status' => 'scheduled',
            'admin_notes' => 'Collection volunteer assigned: Ramesh (Haridwar Sewa). AWB #BLISS8899.',
            'pickup_date' => '2026-11-28',
        ]);

        $response->assertSessionHas('success');
        $lead->refresh();
        $this->assertEquals('scheduled', $lead->status);
        $this->assertEquals('Collection volunteer assigned: Ramesh (Haridwar Sewa). AWB #BLISS8899.', $lead->admin_notes);
        $this->assertEquals('2026-11-28', $lead->pickup_date->format('Y-m-d'));
    }

    public function test_admin_can_create_update_and_toggle_water_packages(): void
    {
        $admin = $this->createAdmin();

        // 1. Create a dynamic package tier
        $response = $this->actingAs($admin)->post(route('admin.water-collection-packages.store'), [
            'name' => '20 Litres Maha Kumbh Brass Temple Kalash',
            'quantity_litres' => 20.00,
            'unit' => 'Litres',
            'container_type' => 'Sacred Heavy Brass Vessel',
            'price' => 2100.00,
            'original_price' => 3500.00,
            'badge' => 'Temple Exclusive',
            'description' => 'Specially energized during Shahi Snan for temples.',
            'sort_order' => 5,
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.water-collection-packages.index'));

        $package = WaterCollectionPackage::where('name', '20 Litres Maha Kumbh Brass Temple Kalash')->first();
        $this->assertNotNull($package);
        $this->assertEquals(2100.00, (float) $package->price);

        // 2. Toggle active status
        $toggleResponse = $this->actingAs($admin)->post(route('admin.water-collection-packages.toggle', $package));
        $toggleResponse->assertSessionHas('success');
        $package->refresh();
        $this->assertFalse($package->is_active);

        // 3. Update package
        $updateResponse = $this->actingAs($admin)->put(route('admin.water-collection-packages.update', $package), [
            'name' => '25 Litres Maha Kumbh Brass Temple Kalash',
            'quantity_litres' => 25.00,
            'unit' => 'Litres',
            'container_type' => 'Sacred Heavy Brass Vessel',
            'price' => 2500.00,
            'original_price' => 4000.00,
            'badge' => 'Mega Kumbh Special',
            'description' => 'Updated description.',
            'sort_order' => 6,
            'is_active' => 1,
        ]);

        $updateResponse->assertRedirect(route('admin.water-collection-packages.index'));
        $package->refresh();
        $this->assertEquals('25 Litres Maha Kumbh Brass Temple Kalash', $package->name);
        $this->assertEquals(2500.00, (float) $package->price);
        $this->assertTrue($package->is_active);
    }

    public function test_water_collection_razorpay_order_endpoint_is_disabled_and_submission_ignores_payment_fields(): void
    {
        WaterCollectionPackage::seedDefaultPackagesIfEmpty();
        $package = WaterCollectionPackage::first();

        $this->postJson('/water-collection/razorpay-order', [
            'package_id' => $package->id,
            'quantity_count' => 2,
        ])->assertNotFound();

        $response = $this->post(route('water-collection.store'), [
            'name' => 'Amitabh Sharma',
            'mobile' => '+91 9876500001',
            'email' => 'amitabh@example.com',
            'delivery_address' => 'Villa 7, Green Glen, Outer Ring Road',
            'delivery_city' => 'Bengaluru',
            'delivery_state' => 'Karnataka',
            'delivery_pincode' => '560103',
            'hotel_or_dharamshala' => 'Haridwar Heritage Hotel',
            'package_id' => $package->id,
            'quantity_count' => 1,
            'payment_method' => 'razorpay',
            'razorpay_payment_id' => 'pay_test_kmb_123',
            'razorpay_order_id' => 'order_mock_test',
            'razorpay_signature' => 'mock_signature',
        ]);

        $lead = WaterCollectionLead::where('mobile', '+91 9876500001')->first();
        $this->assertNotNull($lead);
        $this->assertSame('inquiry', $lead->payment_method);
        $this->assertSame('unpaid', $lead->payment_status);
        $this->assertNull($lead->razorpay_payment_id);
        $response->assertRedirect(route('water-collection.confirmed', ['lead_number' => $lead->lead_number]));

        $confirmed = $this->get(route('water-collection.confirmed', ['lead_number' => $lead->lead_number]));
        $confirmed->assertStatus(200);
        $confirmed->assertSee('Service Request Submitted (No Online Payment)');
        $confirmed->assertDontSee('Paid Online via Razorpay');
        $confirmed->assertDontSee('pay_test_kmb_123');
    }

    public function test_online_puja_submits_as_request_without_razorpay_order(): void
    {
        $this->postJson('/online-puja/razorpay-order', [
            'package' => 'पैकेज 1: मंगल उत्सव एवं आयुष्मान संकल्प पूजा (₹5,100/-)',
        ])->assertNotFound();

        $bookingResponse = $this->post(route('online-puja.book'), [
            'package' => 'पैकेज 1: मंगल उत्सव एवं आयुष्मान संकल्प पूजा (₹5,100/-)',
            'devotee_name' => 'Sanjay Mishra',
            'gotra' => 'Kashyap',
            'puja_date' => now()->addDays(5)->format('Y-m-d'),
            'phone' => '+91 9988776655',
            'email' => 'sanjay@example.com',
            'address_line' => 'House 55, Model Town',
            'city' => 'Delhi',
            'state' => 'Delhi',
            'pincode' => '110009',
            'terms_agreed' => '1',
        ]);

        $bookingResponse->assertSessionHas('booking_success');

        $this->assertDatabaseHas('contact_inquiries', [
            'name' => 'Sanjay Mishra',
            'phone' => '+91 9988776655',
            'amount' => 5100.00,
            'payment_method' => 'inquiry',
            'payment_status' => 'unpaid',
            'razorpay_payment_id' => null,
        ]);
    }

    public function test_admin_can_download_water_collection_leads_in_excel_with_active_filters(): void
    {
        $admin = $this->createAdmin();
        $customer = $this->createCustomer();

        $pendingLead = WaterCollectionLead::create([
            'lead_number' => 'KMB-20261202-PEND',
            'name' => 'Devotee Pending',
            'mobile' => '+91 9811111111',
            'email' => 'pending@example.com',
            'delivery_address' => '12 Sector 15',
            'delivery_city' => 'Noida',
            'delivery_state' => 'Uttar Pradesh',
            'delivery_pincode' => '201301',
            'hotel_or_dharamshala' => 'Haridwar Ashram Stay',
            'package_name' => '5 Litres Maha Kumbh 2027 Pavitra Canister',
            'water_quantity' => '5 Litres',
            'quantity_count' => 2,
            'unit_price' => 501.00,
            'total_price' => 1002.00,
            'payment_method' => 'inquiry',
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        WaterCollectionLead::create([
            'lead_number' => 'KMB-20261202-DELV',
            'name' => 'Devotee Delivered',
            'mobile' => '+91 9822222222',
            'delivery_address' => '99 MG Road',
            'hotel_or_dharamshala' => 'Ganga Kinare Hotel',
            'package_name' => '1 Litre Sacred Kumbh 2027 Ganga Jal',
            'water_quantity' => '1 Litre',
            'quantity_count' => 1,
            'unit_price' => 151.00,
            'total_price' => 151.00,
            'payment_method' => 'inquiry',
            'payment_status' => 'unpaid',
            'status' => 'delivered',
        ]);

        // Non-admin is blocked from exporting leads
        $this->actingAs($customer)
            ->get(route('admin.water-collection-leads.export'))
            ->assertForbidden();

        // Admin index renders Download Excel button with active query params
        $indexRes = $this->actingAs($admin)->get(route('admin.water-collection-leads.index', [
            'status' => 'pending',
            'search' => 'Ashram',
        ]));
        $indexRes->assertOk();
        $indexRes->assertSee('Download Excel');
        $indexRes->assertSee(route('admin.water-collection-leads.export'), false);

        // Filtered Excel download produces valid XLSX containing only the matching lead
        $exportRes = $this->actingAs($admin)->get(route('admin.water-collection-leads.export', [
            'status' => 'pending',
            'search' => 'Ashram',
        ]));

        $exportRes->assertOk();
        $exportRes->assertHeader(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $binary = $exportRes->streamedContent();
        $tmpPath = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        $this->assertNotFalse($tmpPath);
        file_put_contents($tmpPath, $binary);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmpPath) === true);
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();

            $this->assertIsString($sheetXml);
            $this->assertStringContainsString('Lead Reference #', $sheetXml);
            $this->assertStringContainsString($pendingLead->lead_number, $sheetXml);
            $this->assertStringContainsString('Devotee Pending', $sheetXml);
            $this->assertStringContainsString('Haridwar Ashram Stay', $sheetXml);
            $this->assertStringNotContainsString('KMB-20261202-DELV', $sheetXml);
            $this->assertStringNotContainsString('Devotee Delivered', $sheetXml);
        } finally {
            @unlink($tmpPath);
        }
    }
}
