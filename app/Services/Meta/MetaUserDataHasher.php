<?php

namespace App\Services\Meta;

use App\Models\Order;
use App\Models\User;

class MetaUserDataHasher
{
    /**
     * Indian state/UT name to ISO 3166-2:IN 2-letter code mapping for Meta CAPI `st` normalization.
     *
     * @var array<string, string>
     */
    protected const INDIAN_STATE_CODES = [
        'andaman and nicobar islands' => 'an',
        'andhra pradesh' => 'ap',
        'arunachal pradesh' => 'ar',
        'assam' => 'as',
        'bihar' => 'br',
        'chandigarh' => 'ch',
        'chhattisgarh' => 'cg',
        'dadra and nagar haveli and daman and diu' => 'dh',
        'delhi' => 'dl',
        'new delhi' => 'dl',
        'goa' => 'ga',
        'gujarat' => 'gj',
        'haryana' => 'hr',
        'himachal pradesh' => 'hp',
        'jammu and kashmir' => 'jk',
        'jharkhand' => 'jh',
        'karnataka' => 'ka',
        'kerala' => 'kl',
        'ladakh' => 'la',
        'lakshadweep' => 'ld',
        'madhya pradesh' => 'mp',
        'maharashtra' => 'mh',
        'manipur' => 'mn',
        'meghalaya' => 'ml',
        'mizoram' => 'mz',
        'nagaland' => 'nl',
        'odisha' => 'or',
        'orissa' => 'or',
        'puducherry' => 'py',
        'punjab' => 'pb',
        'rajasthan' => 'rj',
        'sikkim' => 'sk',
        'tamil nadu' => 'tn',
        'telangana' => 'tg',
        'tripura' => 'tr',
        'uttar pradesh' => 'up',
        'uttarakhand' => 'uk',
        'uttaranchal' => 'uk',
        'west bengal' => 'wb',
    ];

    /**
     * Build a compliant Meta CAPI `user_data` object with SHA-256 hashed PII and unhashed technical IDs.
     *
     * @param  array{
     *     email?: ?string,
     *     phone?: ?string,
     *     first_name?: ?string,
     *     last_name?: ?string,
     *     full_name?: ?string,
     *     city?: ?string,
     *     state?: ?string,
     *     postal_code?: ?string,
     *     country?: ?string,
     *     external_id?: string|int|null,
     *     fbp?: ?string,
     *     fbc?: ?string,
     *     client_ip_address?: ?string,
     *     client_user_agent?: ?string
     * }  $raw
     * @return array<string, mixed>
     */
    public function buildCapiUserData(array $raw): array
    {
        $userData = [];

        if ($hash = $this->hashEmail($raw['email'] ?? null)) {
            $userData['em'] = [$hash];
        }

        if ($hash = $this->hashPhone($raw['phone'] ?? null)) {
            $userData['ph'] = [$hash];
        }

        [$firstName, $lastName] = $this->resolveNameParts(
            $raw['first_name'] ?? null,
            $raw['last_name'] ?? null,
            $raw['full_name'] ?? null
        );

        if ($hash = $this->hashNamePart($firstName)) {
            $userData['fn'] = [$hash];
        }

        if ($hash = $this->hashNamePart($lastName)) {
            $userData['ln'] = [$hash];
        }

        if ($hash = $this->hashCity($raw['city'] ?? null)) {
            $userData['ct'] = [$hash];
        }

        if ($hash = $this->hashState($raw['state'] ?? null)) {
            $userData['st'] = [$hash];
        }

        if ($hash = $this->hashPostalCode($raw['postal_code'] ?? null)) {
            $userData['zp'] = [$hash];
        }

        if ($hash = $this->hashCountry($raw['country'] ?? null)) {
            $userData['country'] = [$hash];
        }

        if (! empty($raw['external_id'])) {
            $userData['external_id'] = [$this->hashExternalId((string) $raw['external_id'])];
        }

        // Unhashed Meta technical parameters
        if (! empty($raw['fbp'])) {
            $userData['fbp'] = (string) $raw['fbp'];
        }
        if (! empty($raw['fbc'])) {
            $userData['fbc'] = (string) $raw['fbc'];
        }
        if (! empty($raw['client_ip_address'])) {
            $userData['client_ip_address'] = (string) $raw['client_ip_address'];
        }
        if (! empty($raw['client_user_agent'])) {
            $userData['client_user_agent'] = (string) $raw['client_user_agent'];
        }

        return $userData;
    }

    /**
     * Build raw user data array from a User model plus optional overrides.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function extractFromUser(?User $user, array $overrides = []): array
    {
        if (! $user) {
            return $overrides;
        }

        $defaultAddress = $user->relationLoaded('defaultAddress')
            ? $user->defaultAddress
            : $user->defaultAddress()->first();

        $base = [
            'email' => $user->email,
            'phone' => $user->phone ?: $defaultAddress?->phone,
            'full_name' => $user->name,
            'city' => $defaultAddress?->city,
            'state' => $defaultAddress?->state,
            'postal_code' => $defaultAddress?->postal_code,
            'country' => $defaultAddress?->country ?? 'in',
            'external_id' => 'hb_user_'.$user->id,
        ];

        return array_merge($base, array_filter($overrides, static fn (mixed $v): bool => $v !== null && $v !== ''));
    }

    /**
     * Build raw user data array from an Order model plus optional overrides.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function extractFromOrder(Order $order, array $overrides = []): array
    {
        $address = is_array($order->shipping_address) ? $order->shipping_address : [];
        $user = $order->relationLoaded('user') ? $order->user : $order->user()->first();

        $base = [
            'email' => $address['email'] ?? $order->guest_email ?? $user?->email,
            'phone' => $address['phone'] ?? $user?->phone,
            'full_name' => $address['recipient_name'] ?? $user?->name,
            'city' => $address['city'] ?? null,
            'state' => $address['state'] ?? null,
            'postal_code' => $address['postal_code'] ?? null,
            'country' => $address['country'] ?? 'in',
            'external_id' => $user ? ('hb_user_'.$user->id) : ('hb_order_'.$order->order_number),
        ];

        return array_merge($base, array_filter($overrides, static fn (mixed $v): bool => $v !== null && $v !== ''));
    }

    /**
     * Build pre-hashed Advanced Matching object for browser `fbq('init', pixelId, data)`.
     *
     * @return array<string, string>
     */
    public function buildBrowserAdvancedMatching(?User $user): array
    {
        if (! $user || $user->is_admin) {
            return [];
        }

        $raw = $this->extractFromUser($user);
        $matched = [];

        if ($em = $this->hashEmail($raw['email'] ?? null)) {
            $matched['em'] = $em;
        }
        if ($ph = $this->hashPhone($raw['phone'] ?? null)) {
            $matched['ph'] = $ph;
        }

        [$fn, $ln] = $this->resolveNameParts(null, null, $raw['full_name'] ?? null);
        if ($fnHash = $this->hashNamePart($fn)) {
            $matched['fn'] = $fnHash;
        }
        if ($lnHash = $this->hashNamePart($ln)) {
            $matched['ln'] = $lnHash;
        }
        if ($ctHash = $this->hashCity($raw['city'] ?? null)) {
            $matched['ct'] = $ctHash;
        }
        if ($stHash = $this->hashState($raw['state'] ?? null)) {
            $matched['st'] = $stHash;
        }
        if ($zpHash = $this->hashPostalCode($raw['postal_code'] ?? null)) {
            $matched['zp'] = $zpHash;
        }
        if ($countryHash = $this->hashCountry($raw['country'] ?? 'in')) {
            $matched['country'] = $countryHash;
        }
        if (! empty($raw['external_id'])) {
            $matched['external_id'] = $this->hashExternalId((string) $raw['external_id']);
        }

        return $matched;
    }

    public function hashEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($email));
        if ($normalized === '' || ! str_contains($normalized, '@')) {
            return null;
        }

        return hash('sha256', $normalized);
    }

    public function hashPhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $digits = ltrim($digits, '0');

        if ($digits === '') {
            return null;
        }

        // Default to India (+91) for 10-digit domestic mobile numbers
        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }

        if (strlen($digits) < 7) {
            return null;
        }

        return hash('sha256', $digits);
    }

    public function hashNamePart(?string $namePart): ?string
    {
        if ($namePart === null) {
            return null;
        }

        $normalized = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower(trim($namePart))) ?? '';

        return $normalized === '' ? null : hash('sha256', $normalized);
    }

    public function hashCity(?string $city): ?string
    {
        if ($city === null) {
            return null;
        }

        $normalized = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($city))) ?? '';

        return $normalized === '' ? null : hash('sha256', $normalized);
    }

    public function hashState(?string $state): ?string
    {
        if ($state === null) {
            return null;
        }

        $trimmed = mb_strtolower(trim($state));
        if ($trimmed === '') {
            return null;
        }

        $normalized = self::INDIAN_STATE_CODES[$trimmed]
            ?? (preg_replace('/[^a-z0-9]/', '', $trimmed) ?? '');

        return $normalized === '' ? null : hash('sha256', $normalized);
    }

    public function hashPostalCode(?string $postalCode): ?string
    {
        if ($postalCode === null) {
            return null;
        }

        $normalized = preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($postalCode))) ?? '';

        return $normalized === '' ? null : hash('sha256', $normalized);
    }

    public function hashCountry(?string $country): ?string
    {
        if ($country === null || trim($country) === '') {
            return null;
        }

        $trimmed = mb_strtolower(trim($country));
        if (in_array($trimmed, ['india', 'bharat', 'in'], true)) {
            $trimmed = 'in';
        } else {
            $trimmed = preg_replace('/[^a-z]/', '', $trimmed) ?? '';
            $trimmed = substr($trimmed, 0, 2);
        }

        return $trimmed === '' ? null : hash('sha256', $trimmed);
    }

    public function hashExternalId(string $externalId): string
    {
        return hash('sha256', mb_strtolower(trim($externalId)));
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function resolveNameParts(?string $firstName, ?string $lastName, ?string $fullName): array
    {
        if (($firstName !== null && trim($firstName) !== '') || ($lastName !== null && trim($lastName) !== '')) {
            return [
                $firstName !== null && trim($firstName) !== '' ? trim($firstName) : null,
                $lastName !== null && trim($lastName) !== '' ? trim($lastName) : null,
            ];
        }

        if ($fullName === null || trim($fullName) === '') {
            return [null, null];
        }

        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        if (count($parts) === 0) {
            return [null, null];
        }

        if (count($parts) === 1) {
            return [$parts[0], null];
        }

        $first = array_shift($parts);
        $last = end($parts) ?: null;

        return [$first, $last];
    }
}
