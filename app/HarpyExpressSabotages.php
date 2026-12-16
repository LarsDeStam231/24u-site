<?php

namespace App;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HarpyExpressSabotages
{
    /**
     * Whether the exaroton API key and server are configured, so paid sabotages can be carried out.
     */
    public function isConfigured(): bool
    {
        $apiKey = config('services.exaroton.api_key');
        $serverId = config('services.exaroton.server_id');

        return is_string($apiKey) && $apiKey !== ''
            && is_string($serverId) && preg_match('/^[A-Za-z0-9]+$/', $serverId) === 1;
    }

    /**
     * The sabotages donors can choose from, without their console commands, or none while they cannot be carried out.
     *
     * @return list<array{key: string, name: string, description: string, minCents: int}>
     */
    public function available(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        return collect(config('event.harpyExpress.sabotages', []))
            ->map(fn (array $sabotage): array => [
                'key' => $sabotage['key'],
                'name' => $sabotage['name'],
                'description' => $sabotage['description'],
                'minCents' => $sabotage['minCents'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{key: string, name: string, description: string, minCents: int, command: string, quantity?: array{perCents: int, multiplier: int, max: int|null}}|null
     */
    public function find(?string $key): ?array
    {
        return collect(config('event.harpyExpress.sabotages', []))->firstWhere('key', $key);
    }

    /**
     * The console command for a sabotage, such as "hac poisonplate 3" for a € 15 donation.
     *
     * @param  array{command: string, quantity?: array{perCents: int, multiplier: int, max: int|null}}  $sabotage
     */
    public function commandFor(array $sabotage, int $amountCents): string
    {
        if (! isset($sabotage['quantity'])) {
            return $sabotage['command'];
        }

        $quantity = intdiv($amountCents, $sabotage['quantity']['perCents']) * $sabotage['quantity']['multiplier'];

        if ($sabotage['quantity']['max'] !== null) {
            $quantity = min($quantity, $sabotage['quantity']['max']);
        }

        return $sabotage['command'].' '.max(1, $quantity);
    }

    /**
     * Run a console command on the Minecraft server through the exaroton API.
     *
     * @throws RequestException|RuntimeException when exaroton does not accept the command
     */
    public function run(string $command): void
    {
        $response = $this->exaroton()->post('servers/'.config('services.exaroton.server_id').'/command/', [
            'command' => $command,
        ])->throw();

        if ($response->json('success') !== true) {
            throw new RuntimeException('exaroton refused the command: '.$response->json('error'));
        }
    }

    /**
     * The server's details from exaroton, such as its name, status and player count.
     *
     * @return array<string, mixed>
     *
     * @throws RequestException when the API key or server id is not accepted
     */
    public function server(): array
    {
        return $this->exaroton()->get('servers/'.config('services.exaroton.server_id').'/')->throw()->json('data') ?? [];
    }

    private function exaroton(): PendingRequest
    {
        return Http::baseUrl('https://api.exaroton.com/v1/')
            ->timeout(10)->connectTimeout(5)->acceptJson()
            ->withToken(config('services.exaroton.api_key'));
    }
}
