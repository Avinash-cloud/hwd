<?php

namespace App\Services\Meta;

use Illuminate\Support\Str;

class MetaBrowserEventBag
{
    public const FLASH_SESSION_KEY = 'meta_pixel_events';

    /**
     * Events collected for the current HTTP response.
     *
     * @var array<int, array{event_name: string, event_id: string, custom_data: array<string, mixed>, is_custom: bool}>
     */
    protected array $events = [];

    /**
     * Queue an event for immediate rendering in the current HTML response.
     *
     * @param  array<string, mixed>  $customData
     */
    public function push(string $eventName, array $customData = [], ?string $eventId = null, bool $isCustom = false): string
    {
        $resolvedEventId = $eventId ?: (string) Str::uuid();

        $this->events[] = [
            'event_name' => $eventName,
            'event_id' => $resolvedEventId,
            'custom_data' => $customData,
            'is_custom' => $isCustom,
        ];

        return $resolvedEventId;
    }

    /**
     * Flash an event into session so it fires once on the redirected page.
     *
     * @param  array<string, mixed>  $customData
     */
    public function flash(string $eventName, array $customData = [], ?string $eventId = null, bool $isCustom = false): string
    {
        $resolvedEventId = $eventId ?: (string) Str::uuid();

        if (app()->bound('session.store')) {
            session()->push(self::FLASH_SESSION_KEY, [
                'event_name' => $eventName,
                'event_id' => $resolvedEventId,
                'custom_data' => $customData,
                'is_custom' => $isCustom,
            ]);
        }

        return $resolvedEventId;
    }

    /**
     * Consume both current-request and flashed session events (clears flash so refresh never duplicates).
     *
     * @return array<int, array{event_name: string, event_id: string, custom_data: array<string, mixed>, is_custom: bool}>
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
