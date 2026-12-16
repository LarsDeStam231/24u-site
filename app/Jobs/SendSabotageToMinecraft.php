<?php

namespace App\Jobs;

use App\HarpyExpressSabotages;
use App\Models\Donation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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

        $sabotages->run($sabotages->commandFor($sabotage, $donation->amountCents()));

        $donation->sabotage_delivered_at = now();
        $donation->save();
    }
}
