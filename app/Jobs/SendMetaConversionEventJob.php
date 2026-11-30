<?php

namespace App\Jobs;

use App\Models\MetaTrackingEvent;
use App\Services\Meta\MetaConfigService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendMetaConversionEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    public int $timeout = 15;

    /**
     * Create a new job instance.
     *
     * @param  array<string, mixed>  $eventPayload
     */
    public function __construct(
        public int $trackingEventId,
        public array $eventPayload,
        public ?string $overrideTestEventCode = null
    ) {}

    /**
     * Execute the job.
     */
    public function handle(MetaConfigService $config): void
    {
        $record = MetaTrackingEvent::find($this->trackingEventId);
        if ($record && $record->status === 'sent') {
            return;
        }

        $pixelId = $config->getPixelId();
        $accessToken = $config->getAccessToken();
        $apiVersion = $config->getGraphApiVersion();

        if (! $pixelId || ! $accessToken || ! $config->isCapiEnabled()) {
            if ($record) {
                $record->update([
                    'status' => 'skipped',
                    'error_message' => 'Meta CAPI is disabled or missing Pixel ID / Access Token.',
                ]);
            }

            return;
        }

        $body = [
            'data' => [$this->eventPayload],
        ];

        $testCode = $this->overrideTestEventCode ?? $config->getTestEventCode();
        if ($testCode !== null && $testCode !== '') {
            $body['test_event_code'] = $testCode;
        }

        $endpoint = sprintf('https://graph.facebook.com/%s/%s/events', $apiVersion, $pixelId);

        if ($record) {
            $record->increment('attempts');
        }

        try {
            $response = Http::timeout(10)
                ->asJson()
                ->withQueryParameters(['access_token' => $accessToken])
                ->post($endpoint, $body);

            $status = $response->status();
            $json = $response->json() ?? [];
            $fbtraceId = is_array($json) ? ($json['fbtrace_id'] ?? null) : null;

            if ($response->successful()) {
                if ($record) {
                    $record->update([
                        'status' => 'sent',
                        'http_status' => $status,
                        'events_received' => is_array($json) ? ($json['events_received'] ?? 1) : 1,
                        'fbtrace_id' => $fbtraceId,
                        'error_message' => null,
                        'sent_at' => now(),
                    ]);
                }

                if ($config->isDebugLogging()) {
                    Log::channel('meta')->info('Meta CAPI event sent', [
                        'event_name' => $this->eventPayload['event_name'] ?? null,
                        'event_id' => $this->eventPayload['event_id'] ?? null,
                        'http_status' => $status,
                        'fbtrace_id' => $fbtraceId,
                    ]);
                }

                return;
            }

            $errorDetail = is_array($json) && isset($json['error']['message'])
                ? (string) $json['error']['message']
                : mb_substr($response->body(), 0, 1000);

            if ($record) {
                $record->update([
                    'status' => 'failed',
                    'http_status' => $status,
                    'fbtrace_id' => $fbtraceId,
                    'error_message' => $errorDetail,
                ]);
            }

            Log::channel('meta')->warning('Meta CAPI rejected event', [
                'event_name' => $this->eventPayload['event_name'] ?? null,
                'event_id' => $this->eventPayload['event_id'] ?? null,
                'http_status' => $status,
                'fbtrace_id' => $fbtraceId,
                'error' => $errorDetail,
            ]);

            // Retry only transient 5xx or rate-limit 429 responses
            if ($status >= 500 || $status === 429) {
                $this->release($this->backoff[min(($record?->attempts ?? 1) - 1, count($this->backoff) - 1)]);
            }
        } catch (Throwable $e) {
            if ($record) {
                $record->update([
                    'status' => 'failed',
                    'error_message' => mb_substr($e->getMessage(), 0, 1000),
                ]);
            }

            Log::channel('meta')->error('Meta CAPI network exception', [
                'event_name' => $this->eventPayload['event_name'] ?? null,
                'event_id' => $this->eventPayload['event_id'] ?? null,
                'exception' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
