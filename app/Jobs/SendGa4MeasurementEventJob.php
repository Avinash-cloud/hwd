<?php

namespace App\Jobs;

use App\Services\Google\GoogleConfigService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendGa4MeasurementEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    public int $timeout = 15;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $payload
    ) {}

    public function handle(GoogleConfigService $config): void
    {
        if (! $config->isMeasurementProtocolEnabled()) {
            return;
        }

        $measurementId = $config->getGa4MeasurementId();
        $apiSecret = $config->getGa4ApiSecret();

        if (! $measurementId || ! $apiSecret) {
            return;
        }

        try {
            $response = Http::timeout(10)
                ->asJson()
                ->withQueryParameters([
                    'measurement_id' => $measurementId,
                    'api_secret' => $apiSecret,
                ])
                ->post('https://www.google-analytics.com/mp/collect', $this->payload);

            if ($response->successful()) {
                if ($config->isDebugLogging()) {
                    Log::channel('google_tracking')->info('GA4 Measurement Protocol event sent', [
                        'events' => array_column($this->payload['events'] ?? [], 'name'),
                        'http_status' => $response->status(),
                    ]);
                }

                return;
            }

            Log::channel('google_tracking')->warning('GA4 Measurement Protocol rejected event', [
                'http_status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            if ($response->status() >= 500 || $response->status() === 429) {
                $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
            }
        } catch (Throwable $e) {
            Log::channel('google_tracking')->error('GA4 Measurement Protocol network error', [
                'exception' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
