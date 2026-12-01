<?php

namespace App\Services\Google;

use Illuminate\Support\Str;

class GoogleBrowserEventBag
{
    public const FLASH_SESSION_KEY = 'google_tracking_events';

    /**
     * Events collected for the current HTTP response.
     *
     * @var array<int, array{
     *     event_name: string,
     *     event_id: string,
     *     params: array<string, mixed>,
     *     ads_key: ?string,
     *     user_data: array<string, mixed>
     * }>
     */
    protected array $events = [];

    /**
     * Queue an event for immediate rendering in the current HTML response.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $userData
     */
    public function push(
        string $eventName,
        array $params = [],
        ?string $eventId = null,
        ?string $adsKey = null,
        array $userData = []
    ): string {
        $resolvedEventId = $eventId ?: (string) Str::uuid();

        $this->events[] = [
            'event_name' => $eventName,
            'event_id' => $resolvedEventId,
            'params' => $params,
            'ads_key' => $adsKey,
            'user_data' => $userData,
        ];

        return $resolvedEventId;
    }

    /**
     * Flash an event into session so it fires once on the redirected page.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $userData
     */
    public function flash(
        string $eventName,
        array $params = [],
        ?string $eventId = null,
        ?string $adsKey = null,
        array $userData = []
    ): string {
        $resolvedEventId = $eventId ?: (string) Str::uuid();

        if (app()->bound('session.store')) {
            session()->push(self::FLASH_SESSION_KEY, [
                'event_name' => $eventName,
                'event_id' => $resolvedEventId,
                'params' => $params,
                'ads_key' => $adsKey,
                'user_data' => $userData,
            ]);
        }

        return $resolvedEventId;
    }

    /**
     * Consume both current-request and flashed session events (clears flash so refresh never duplicates).
     *
     * @return array<int, array{
     *     event_name: string,
     *     event_id: string,
     *     params: array<string, mixed>,
     *     ads_key: ?string,
     *     user_data: array<string, mixed>
     * }>
     */
    public function consumeAll(): array
    {
        $flashed = [];
        if (app()->bound('session.store')) {
            $flashed = session()->pull(self::FLASH_SESSION_KEY, []);
            if (! is_array($flashed)) {
                $flashed = [];
            }
        }

        $merged = array_merge($flashed, $this->events);
        $this->events = [];

        return $merged;
    }
}
