<?php

namespace Tests\Feature;

use App\HarpyExpressSabotages;
use App\Jobs\SendSabotageToMinecraft;
use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class HarpyExpressSabotageTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const COMMAND_URL = 'https://api.exaroton.com/v1/servers/server123/command/';

    private const PAYMENT_URL = 'https://api.mollie.com/v2/payments/tr_test123';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mollie.key' => 'test_'.str_repeat('a', 30),
            'app.url' => 'https://24uur.example',
            'services.exaroton.api_key' => 'exa_test',
            'services.exaroton.server_id' => 'server123',
            'event.harpyExpress.sabotages' => [
                ['key' => 'blindness', 'name' => 'Blindheid', 'description' => 'Niemand ziet iets.', 'minCents' => 500, 'command' => 'hac blackout'],
                [
                    'key' => 'poisonplate', 'name' => 'Vergiftigd bord', 'description' => 'Gif.', 'minCents' => 500,
                    'command' => 'hac poisonplate', 'quantity' => ['perCents' => 500, 'multiplier' => 1, 'max' => 6],
                ],
                [
                    'key' => 'moneykillers', 'name' => 'Geld', 'description' => 'Geld.', 'minCents' => 500,
                    'command' => 'hac moneykillers', 'quantity' => ['perCents' => 500, 'multiplier' => 50, 'max' => null],
                ],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function molliePayment(array $overrides = []): array
    {
        return array_replace([
            'resource' => 'payment', 'id' => 'tr_test123', 'mode' => 'test', 'profileId' => 'pfl_test',
            'amount' => ['value' => '12.50', 'currency' => 'EUR'], 'description' => 'Donatie', 'status' => 'open',
            '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/test123', 'type' => 'text/html']],
        ], $overrides);
    }

    public function test_a_chosen_sabotage_is_stored_with_the_pending_donation(): void
    {
        Http::fake(['https://api.mollie.com/v2/payments' => Http::response($this->molliePayment(), 201)]);

        $this->postJson(route('donations.store'), [
            'amountCents' => 1250, 'name' => 'Jan', 'email' => 'jan@example.com', 'sabotage' => 'blindness',
        ])->assertCreated();

        $this->assertSame(['blindness', 'pending'], [Donation::query()->sole()->sabotage, Donation::query()->sole()->status]);
    }

    public function test_a_sabotage_needs_its_minimum_amount_and_a_configured_minecraft_server(): void
    {
        Http::preventStrayRequests();
        $payload = ['amountCents' => 499, 'name' => 'Jan', 'email' => 'jan@example.com', 'sabotage' => 'blindness'];

        $this->postJson(route('donations.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['sabotage' => 'minimaal € 5']);

        $this->assertArrayNotHasKey('command', app(HarpyExpressSabotages::class)->available()[0]);
        config(['services.exaroton.api_key' => null]);
        $this->assertSame([], app(HarpyExpressSabotages::class)->available());
        $this->postJson(route('donations.store'), [...$payload, 'amountCents' => 1000])
            ->assertUnprocessable()->assertJsonValidationErrors('sabotage');

        $this->assertDatabaseCount('donations', 0);
    }

    public function test_a_paid_donation_runs_its_sabotage_command_once_through_exaroton(): void
    {
        $donation = Donation::factory()->create(['amount' => '12.50', 'payment_id' => 'tr_test123', 'sabotage' => 'blindness']);
        Http::preventStrayRequests();
        Http::fake([
            self::PAYMENT_URL => Http::response($this->molliePayment(['status' => 'paid', 'paidAt' => '2026-12-16T10:00:00+00:00'])),
            self::COMMAND_URL => Http::response(['success' => true, 'error' => null, 'data' => null]),
        ]);

        $this->post(route('api.mollie.webhook'), ['id' => 'tr_test123'])->assertOk();
        $this->post(route('api.mollie.webhook'), ['id' => 'tr_test123'])->assertOk();

        $commands = Http::recorded(fn (Request $request): bool => $request->url() === self::COMMAND_URL);
        $this->assertCount(1, $commands);
        [$request] = $commands->first();
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer exa_test'));
        $this->assertSame(['command' => 'hac blackout'], $request->data());
        $this->assertNotNull($donation->fresh()->sabotage_delivered_at);
    }

    public function test_the_student_donation_page_offers_the_sabotages(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'name' => 'Lisa Jansen']);

        $sabotages = $this->get(route('students.show', $student))->assertOk()->viewData('pageData')['qr']['sabotages'];

        $this->assertSame(['blindness', 'poisonplate', 'moneykillers'], array_column($sabotages, 'key'));
    }

    public function test_quantity_sabotages_scale_with_the_amount_up_to_their_maximum(): void
    {
        $sabotages = app(HarpyExpressSabotages::class);

        $this->assertSame('hac poisonplate 3', $sabotages->commandFor($sabotages->find('poisonplate'), 1750));
        $this->assertSame('hac poisonplate 6', $sabotages->commandFor($sabotages->find('poisonplate'), 10000));
        $this->assertSame('hac moneykillers 200', $sabotages->commandFor($sabotages->find('moneykillers'), 2000));
    }

    public function test_a_failed_delivery_throws_so_the_queue_retries_it(): void
    {
        $donation = Donation::factory()->completed()->create(['sabotage' => 'blindness']);
        Http::fake([self::COMMAND_URL => Http::sequence()
            ->push(['success' => false, 'error' => 'Server is offline'], 400)
            ->push(['success' => false, 'error' => 'Server is offline'])]);

        foreach ([RequestException::class, RuntimeException::class] as $expectedException) {
            try {
                app()->call([new SendSabotageToMinecraft($donation), 'handle']);
                $this->fail('A failed delivery should throw.');
            } catch (RequestException|RuntimeException $exception) {
                $this->assertInstanceOf($expectedException, $exception);
            }
        }

        $this->assertNull($donation->fresh()->sabotage_delivered_at);
    }

    public function test_unpaid_or_delivered_sabotages_are_not_sent(): void
    {
        Http::preventStrayRequests();
        $unpaid = Donation::factory()->create(['sabotage' => 'blindness']);
        $delivered = Donation::factory()->completed()->create(['sabotage' => 'blindness', 'sabotage_delivered_at' => now()]);

        app()->call([new SendSabotageToMinecraft($unpaid), 'handle']);
        app()->call([new SendSabotageToMinecraft($delivered), 'handle']);

        Http::assertNothingSent();
    }

    public function test_the_test_command_checks_the_server_and_sends_a_sabotage_command(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.exaroton.com/v1/servers/server123/' => Http::response(['success' => true, 'data' => [
                'name' => 'Harpy', 'address' => 'harpy.exaroton.me', 'status' => 1, 'players' => ['count' => 3, 'max' => 30],
            ]]),
            self::COMMAND_URL => Http::response(['success' => true, 'error' => null, 'data' => null]),
        ]);

        $this->artisan('harpy-express:test', ['sabotage' => 'poisonplate', '--amount' => '15', '--dry-run' => true])
            ->expectsOutputToContain('hac poisonplate 3')->assertSuccessful();
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::COMMAND_URL);

        $this->artisan('harpy-express:test', ['sabotage' => 'poisonplate', '--amount' => '15', '--force' => true])
            ->expectsOutputToContain('Verstuurd')->assertSuccessful();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::COMMAND_URL
            && $request->data() === ['command' => 'hac poisonplate 3']);
    }

    public function test_the_test_command_reports_a_rejected_api_key(): void
    {
        Http::fake(['https://api.exaroton.com/v1/servers/server123/' => Http::response(['success' => false, 'error' => 'Unauthorized'], 401)]);

        $this->artisan('harpy-express:test', ['sabotage' => 'blindness', '--force' => true])
            ->expectsOutputToContain('Unauthorized')->assertFailed();
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::COMMAND_URL);
    }

    public function test_the_test_command_still_sends_when_the_key_may_not_read_the_server_details(): void
    {
        Http::fake([
            'https://api.exaroton.com/v1/servers/server123/' => Http::response(['success' => false, 'error' => 'Missing permission to access this method on server #server123'], 403),
            self::COMMAND_URL => Http::response(['success' => true, 'error' => null, 'data' => null]),
        ]);

        $this->artisan('harpy-express:test', ['--command' => 'hac status', '--force' => true])
            ->expectsOutputToContain('mag de serverinformatie niet lezen')->expectsOutputToContain('Verstuurd')->assertSuccessful();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::COMMAND_URL && $request->data() === ['command' => 'hac status']);
    }

    public function test_pending_paid_sabotages_can_be_resent(): void
    {
        Http::fake([
            'https://api.exaroton.com/v1/servers/server123/' => Http::response(['success' => true, 'data' => ['status' => 1]]),
            self::COMMAND_URL => Http::response(['success' => true, 'error' => null, 'data' => null]),
        ]);
        $missed = Donation::factory()->completed()->create(['amount' => '15.00', 'sabotage' => 'poisonplate']);
        Donation::factory()->completed()->create(['sabotage' => 'blindness', 'sabotage_delivered_at' => now()]);
        Donation::factory()->create(['sabotage' => 'blindness']);

        $this->artisan('harpy-express:test', ['--pending' => true, '--force' => true])
            ->expectsOutputToContain('1 sabotage(s) verstuurd')->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->data() === ['command' => 'hac poisonplate 3']);
        $this->assertNotNull($missed->fresh()->sabotage_delivered_at);
    }
}
