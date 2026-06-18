<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;
    public array $backoff = [30, 60, 120];
    public int $timeout = 15;

    public function __construct(
        private readonly string $webhookUrl,
        private readonly string $event,
        private readonly array $payload,
    ) {}

    public function handle(): void
    {
        $response = Http::timeout($this->timeout)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($this->webhookUrl, [
                'event'     => $this->event,
                'data'      => $this->payload,
                'timestamp' => now()->toIso8601String(),
            ]);

        if ($response->failed()) {
            Log::warning('Webhook delivery failed', [
                'url'    => $this->webhookUrl,
                'event'  => $this->event,
                'status' => $response->status(),
            ]);

            $this->fail("HTTP {$response->status()} from webhook endpoint");
        }
    }
}
