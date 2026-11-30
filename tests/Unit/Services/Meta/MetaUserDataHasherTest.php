<?php

namespace Tests\Unit\Services\Meta;

use App\Services\Meta\MetaUserDataHasher;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class MetaUserDataHasherTest extends TestCase
{
    private MetaUserDataHasher $hasher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hasher = new MetaUserDataHasher;
    }

    #[TestWith(['9876543210', '919876543210'])]
    #[TestWith(['098765-43210', '919876543210'])]
    #[TestWith(['+91 98765 43210', '919876543210'])]
    #[TestWith(['+1 (415) 555-2671', '14155552671'])]
    public function test_it_normalizes_and_hashes_phone_numbers(string $inputPhone, string $expectedDigits): void
    {
        $actual = $this->hasher->hashPhone($inputPhone);

        $this->assertSame(hash('sha256', $expectedDigits), $actual);
    }

    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['12345'])]
    public function test_it_returns_null_for_invalid_or_short_phone_numbers(?string $inputPhone): void
    {
        $this->assertNull($this->hasher->hashPhone($inputPhone));
    }

    #[TestWith(['  Devotee@Example.COM ', 'devotee@example.com'])]
    #[TestWith(['USER+Tag@Gmail.com', 'user+tag@gmail.com'])]
    public function test_it_normalizes_and_hashes_emails(string $inputEmail, string $normalized): void
    {
        $this->assertSame(hash('sha256', $normalized), $this->hasher->hashEmail($inputEmail));
    }

    #[TestWith([null])]
    #[TestWith(['   '])]
    #[TestWith(['not-an-email'])]
    public function test_it_returns_null_for_invalid_emails(?string $inputEmail): void
    {
        $this->assertNull($this->hasher->hashEmail($inputEmail));
    }

    #[TestWith(['Uttarakhand', 'uk'])]
    #[TestWith(['uttaranchal', 'uk'])]
    #[TestWith(['New Delhi', 'dl'])]
    #[TestWith(['Maharashtra', 'mh'])]
    #[TestWith(['California', 'california'])]
    public function test_it_maps_indian_states_to_iso_codes_before_hashing(string $inputState, string $expectedNormalized): void
    {
        $this->assertSame(hash('sha256', $expectedNormalized), $this->hasher->hashState($inputState));
    }

    #[TestWith(['India', 'in'])]
    #[TestWith(['Bharat', 'in'])]
    #[TestWith(['in', 'in'])]
    #[TestWith(['United States', 'un'])]
    public function test_it_normalizes_and_hashes_country_codes(string $inputCountry, string $expectedNormalized): void
    {
        $this->assertSame(hash('sha256', $expectedNormalized), $this->hasher->hashCountry($inputCountry));
    }

    public function test_build_capi_user_data_hashes_pii_and_preserves_technical_signals(): void
    {
        $payload = $this->hasher->buildCapiUserData([
            'email' => ' Aarav.Sharma@Example.com ',
            'phone' => '+91 98112 23344',
            'full_name' => 'Aarav Kumar Sharma',
            'city' => 'New Delhi',
            'state' => 'Delhi',
            'postal_code' => '110 001',
            'country' => 'India',
            'external_id' => 'hb_user_42',
            'fbp' => 'fb.1.1700000000.123456789',
            'fbc' => 'fb.1.1700000000.IwAR_test_click',
            'client_ip_address' => '203.0.113.10',
            'client_user_agent' => 'Mozilla/5.0 TestAgent',
        ]);

        $this->assertSame([hash('sha256', 'aarav.sharma@example.com')], $payload['em']);
        $this->assertSame([hash('sha256', '919811223344')], $payload['ph']);
        $this->assertSame([hash('sha256', 'aarav')], $payload['fn']);
        $this->assertSame([hash('sha256', 'sharma')], $payload['ln']);
        $this->assertSame([hash('sha256', 'newdelhi')], $payload['ct']);
        $this->assertSame([hash('sha256', 'dl')], $payload['st']);
        $this->assertSame([hash('sha256', '110001')], $payload['zp']);
        $this->assertSame([hash('sha256', 'in')], $payload['country']);
        $this->assertSame([hash('sha256', 'hb_user_42')], $payload['external_id']);

        $this->assertSame('fb.1.1700000000.123456789', $payload['fbp']);
        $this->assertSame('fb.1.1700000000.IwAR_test_click', $payload['fbc']);
        $this->assertSame('203.0.113.10', $payload['client_ip_address']);
        $this->assertSame('Mozilla/5.0 TestAgent', $payload['client_user_agent']);
    }
}
