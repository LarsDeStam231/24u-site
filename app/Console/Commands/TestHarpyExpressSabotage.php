<?php

namespace App\Console\Commands;

use App\HarpyExpressSabotages;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

class TestHarpyExpressSabotage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'harpy-express:test
        {sabotage? : Sleutel van de sabotage, zoals blackout of poisonplate}
        {--amount=5 : Donatiebedrag in euro\'s waarmee het commando wordt berekend}
        {--command= : Stuur dit commando letterlijk, zoals "hac status"}
        {--dry-run : Toon alleen welk commando zou worden verstuurd}
        {--force : Verstuur zonder bevestiging}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test de exaroton-koppeling van de Harpy Express: controleer de server en verstuur een sabotage';

    /**
     * Execute the console command.
     */
    public function handle(HarpyExpressSabotages $sabotages): int
    {
        if (! $sabotages->isConfigured()) {
            $this->error('Stel eerst EXAROTON_API_KEY en EXAROTON_SERVER_ID in de .env in (en voer php artisan config:clear uit).');

            return self::FAILURE;
        }

        if (! $this->checkServer($sabotages)) {
            return self::FAILURE;
        }

        $command = $this->commandToSend($sabotages);

        if ($command === null) {
            return $this->argument('sabotage') ? self::FAILURE : self::SUCCESS;
        }

        $this->line("Commando: <comment>{$command}</comment>");

        if ($this->option('dry-run')) {
            $this->info('Dry run: er is niets verstuurd.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Dit commando wordt echt uitgevoerd op de Minecraft-server. Doorgaan?')) {
            return self::SUCCESS;
        }

        try {
            $sabotages->run($command);
        } catch (RequestException|ConnectionException|RuntimeException $exception) {
            $this->error('Versturen mislukt: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Verstuurd. Kijk in de serverconsole of in de game of het effect zichtbaar is.');

        return self::SUCCESS;
    }

    /**
     * Show the server's name, status and players, which proves the API key and server id work.
     */
    private function checkServer(HarpyExpressSabotages $sabotages): bool
    {
        try {
            $server = $sabotages->server();
        } catch (RequestException $exception) {
            if ($exception->response->status() === 403 && str_contains((string) $exception->response->json('error'), 'Missing permission')) {
                $this->warn('De API-sleutel werkt, maar mag de serverinformatie niet lezen: '.$exception->response->json('error'));
                $this->line('Het versturen van commando\'s wordt nog wel geprobeerd. Lukt dat ook niet, geef dit account dan meer rechten op de server.');

                return true;
            }

            $this->error('exaroton weigert de verbinding ('.$exception->response->status().'): '.($exception->response->json('error') ?? 'onbekende fout'));
            $this->line('Controleer of de API-sleutel klopt en toegang heeft tot server '.config('services.exaroton.server_id').'.');

            return false;
        } catch (ConnectionException $exception) {
            $this->error('exaroton is niet bereikbaar: '.$exception->getMessage());

            return false;
        }

        $statuses = [0 => 'offline', 1 => 'online', 2 => 'starten', 3 => 'stoppen', 4 => 'herstarten', 5 => 'opslaan', 6 => 'laden', 7 => 'gecrasht', 8 => 'wachtrij', 10 => 'voorbereiden'];
        $status = $server['status'] ?? null;

        $this->info('Verbinding met exaroton werkt.');
        $this->table(['Server', 'Adres', 'Status', 'Spelers'], [[
            $server['name'] ?? '?', $server['address'] ?? '?', $statuses[$status] ?? (string) $status,
            ($server['players']['count'] ?? '?').' / '.($server['players']['max'] ?? '?'),
        ]]);

        if ($status !== 1) {
            $this->warn('De server is niet online, dus commando\'s worden niet uitgevoerd.');
        }

        return true;
    }

    /**
     * The command for the chosen sabotage or --command, or null after listing the sabotages.
     */
    private function commandToSend(HarpyExpressSabotages $sabotages): ?string
    {
        if (is_string($this->option('command')) && trim($this->option('command')) !== '') {
            return trim($this->option('command'));
        }

        $amountCents = (int) round((float) str_replace(',', '.', (string) $this->option('amount')) * 100);
        $all = config('event.harpyExpress.sabotages', []);

        if (! $this->argument('sabotage')) {
            $this->table(['Sleutel', 'Naam', 'Vanaf', 'Commando bij € '.number_format($amountCents / 100, 2, ',', '.')], array_map(fn (array $sabotage): array => [
                $sabotage['key'], $sabotage['name'], '€ '.number_format($sabotage['minCents'] / 100, 2, ',', '.'),
                $sabotages->commandFor($sabotage, $amountCents),
            ], $all));
            $this->line('Verstuur er een met bijvoorbeeld: php artisan harpy-express:test blackout');

            return null;
        }

        $sabotage = $sabotages->find($this->argument('sabotage'));

        if (! $sabotage) {
            $this->error('Onbekende sabotage. Kies uit: '.implode(', ', array_column($all, 'key')));

            return null;
        }

        if ($amountCents < $sabotage['minCents']) {
            $this->warn('Let op: € '.number_format($amountCents / 100, 2, ',', '.').' is minder dan het minimum voor deze sabotage.');
        }

        return $sabotages->commandFor($sabotage, $amountCents);
    }
}
