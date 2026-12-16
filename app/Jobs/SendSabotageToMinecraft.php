<?php

namespace App\Jobs;

use App\HarpyExpressSabotages;
use App\Models\Donation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SendSabotageToMinecraft implements ShouldQueue
{
    use Queueable;

    /**
     * The Minecraft server may be restarting, so keep retrying for a few minutes.
     */
    public int $tries = 8;

    public function __construct(public Donation $donation) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 10, 20, 30, 60, 60, 120];
    }

    /**
     * Run the paid sabotage's console command on the Minecraft server through the exaroton API.
     */
    public function handle(HarpyExpressSabotages $sabotages): void
    {
        $donation = $this->donation->fresh();
        $sabotage = $sabotages->find($donation?->sabotage);

        if (! $donation || ! $sabotage || $donation->status !== 'completed'
            || $donation->sabotage_delivered_at || ! $sabotages->isConfigured()) {
            return;
        }

        $response = Http::timeout(10)->connectTimeout(5)
            ->withToken(config('services.exaroton.api_key'))
            ->post('https://api.exaroton.com/v1/servers/'.config('services.exaroton.server_id').'/command/', [
                'command' => $sabotages->commandFor($sabotage, $donation->amountCents()),
            ])
            ->throw();

        if ($response->json('success') !== true) {
            throw new RuntimeException('exaroton refused the sabotage command: '.$response->json('error'));
        }

        $donation->sabotage_delivered_at = now();
        $donation->save();
    }
}
