<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentSponsorshipTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PAYMENTS_URL = 'https://api.mollie.com/v2/payments';

    private const PAYMENT_URL = 'https://api.mollie.com/v2/payments/tr_student';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mollie.key' => 'test_'.str_repeat('a', 30), 'app.url' => 'https://24uur.example']);
    }

    public function test_the_donation_form_lists_existing_approved_students_by_name_without_requiring_qr_activation(): void
    {
        $zoe = User::factory()->approved()->create(['role' => 'student', 'name' => 'Zoë de Vries',
            'email' => 'private-zoe@example.com', 'student_number' => 'p123456', 'donation_token' => str_repeat('z', 64)]);
        $lisa = User::factory()->approved()->create(['role' => 'student', 'name' => 'Lisa Jansen', 'donation_token' => null]);
        User::factory()->create(['role' => 'student', 'name' => 'Nog niet goedgekeurd']);
        User::factory()->create(['role' => 'student', 'name' => 'Afgewezen student', 'registration_status' => 'rejected']);
        User::factory()->approved()->create(['role' => 'organisatie', 'name' => 'Organisatielid']);
        User::factory()->approved()->count(2)->sequence(['name' => null], ['name' => '   '])->create(['role' => 'student']);

        $this->get(route('donations.index'))->assertOk()
            ->assertViewHas('pageData.page.students', [
                ['id' => $lisa->id, 'name' => 'Lisa Jansen'],
                ['id' => $zoe->id, 'name' => 'Zoë de Vries'],
            ])
            ->assertDontSee($zoe->email)->assertDontSee($zoe->student_number)->assertDontSee($zoe->donation_token);
    }

    public function test_a_selected_students_donation_updates_both_totals_once_after_confirmation_and_is_removed_after_a_refund(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'name' => 'Lisa Jansen', 'donation_token' => null]);
        $other = User::factory()->approved()->create(['role' => 'student']);
        Donation::factory()->completed()->create(['amount' => '10.00']);
        Donation::factory()->completed()->for($other, 'student')->create(['amount' => '5.00']);
        Http::preventStrayRequests();
        $paid = ['status' => 'paid', 'paidAt' => '2026-12-16T10:00:00+00:00', 'method' => 'ideal'];
        Http::fake([
            self::PAYMENTS_URL => Http::response($this->payment(), 201),
            self::PAYMENT_URL => Http::sequence()->push($this->payment($paid))->push($this->payment($paid))
                ->push($this->payment([...$paid, 'amountRefunded' => ['value' => '12.50', 'currency' => 'EUR']])),
        ]);

        $this->postJson(route('donations.store'), [...$this->payload(), 'studentId' => $student->id,
            'user_id' => $other->id, 'status' => 'completed', 'amount' => '999.00'])->assertCreated();

        $this->assertDatabaseHas('donations', [
            'payment_id' => 'tr_student', 'user_id' => $student->id, 'amount' => '12.50', 'status' => 'pending', 'is_anonymous' => true,
        ]);
        $this->getJson(route('donations.total'))->assertExactJson(['raisedCents' => 1500]);
        $this->actingAs($student)->getJson(route('account.donations.total'))->assertExactJson(['raisedCents' => 0]);

        $this->post(route('api.mollie.webhook'), ['id' => 'tr_student'])->assertOk();
        $this->getJson(route('donations.total'))->assertExactJson(['raisedCents' => 2750]);
        $this->getJson(route('account.donations.total'))->assertExactJson(['raisedCents' => 1250]);
        $this->actingAs($other)->getJson(route('account.donations.total'))->assertExactJson(['raisedCents' => 500]);

        $this->post(route('api.mollie.webhook'), ['id' => 'tr_student'])->assertOk();
        $this->getJson(route('donations.total'))->assertExactJson(['raisedCents' => 2750]);
        $this->assertDatabaseCount('donations', 3);

        $this->post(route('api.mollie.webhook'), ['id' => 'tr_student'])->assertOk();
        $this->getJson(route('donations.total'))->assertExactJson(['raisedCents' => 1500]);
        $this->actingAs($student)->getJson(route('account.donations.total'))->assertExactJson(['raisedCents' => 0]);
        Http::assertSentCount(4);
    }

    public function test_a_donor_can_choose_no_specific_student(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::PAYMENTS_URL => Http::response($this->payment(), 201)]);

        $this->postJson(route('donations.store'), [...$this->payload(), 'studentId' => null])->assertCreated();

        $this->assertDatabaseHas('donations', ['user_id' => null, 'status' => 'pending', 'amount' => '12.50']);
        Http::assertSentCount(1);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function ineligibleStudents(): array
    {
        return [
            'pending' => [['registration_status' => 'pending']],
            'rejected' => [['registration_status' => 'rejected']],
            'not a student' => [['role' => 'admin']],
            'missing name' => [['name' => null]],
            'blank name' => [['name' => '   ']],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('ineligibleStudents')]
    public function test_returns_422_without_creating_a_donor_or_payment_for_an_ineligible_student(array $attributes): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', ...$attributes]);
        Http::preventStrayRequests();
        Http::fake([self::PAYMENTS_URL => Http::response($this->payment(), 201)]);

        $this->postJson(route('donations.store'), [...$this->payload(), 'studentId' => $student->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['studentId' => 'Deze student kan niet worden gesponsord. Kies een andere student.']);

        $this->assertDatabaseCount('donations', 0);
        $this->assertDatabaseCount('donors', 0);
        Http::assertNothingSent();
    }

    /** @return array<string, array{mixed}> */
    public static function invalidStudentIds(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'text' => ['not-a-student'], 'array' => [[1, 2]], 'sql' => ['1 OR 1=1']];
    }

    #[DataProvider('invalidStudentIds')]
    public function test_returns_422_without_creating_a_payment_for_an_invalid_student_id(mixed $studentId): void
    {
        Http::preventStrayRequests();
        Http::fake([self::PAYMENTS_URL => Http::response($this->payment(), 201)]);

        $this->postJson(route('donations.store'), [...$this->payload(), 'studentId' => $studentId])
            ->assertUnprocessable()->assertJsonValidationErrors(['studentId' => 'Kies een geldige student.']);

        $this->assertDatabaseCount('donations', 0);
        Http::assertNothingSent();
    }

    public function test_returns_422_instead_of_silently_making_a_general_donation_for_an_unknown_student(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::PAYMENTS_URL => Http::response($this->payment(), 201)]);

        $this->postJson(route('donations.store'), [...$this->payload(), 'studentId' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['studentId' => 'Deze student kan niet worden gesponsord. Kies een andere student.']);

        $this->assertDatabaseCount('donations', 0);
        Http::assertNothingSent();
    }

    public function test_returns_422_when_a_request_combines_a_personal_link_with_another_student_selection(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'donation_token' => str_repeat('s', 64)]);
        Http::preventStrayRequests();
        Http::fake([self::PAYMENTS_URL => Http::response($this->payment(), 201)]);

        $this->postJson(route('donations.store'), [...$this->payload(), 'student' => $student->donation_token, 'studentId' => $student->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['studentId' => 'Kies een geldige student.']);

        $this->assertDatabaseCount('donations', 0);
        Http::assertNothingSent();
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return ['amountCents' => 1250, 'name' => 'Dana Donateur', 'email' => 'dana@example.com', 'anonymous' => true];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payment(array $overrides = []): array
    {
        return array_replace([
            'resource' => 'payment', 'id' => 'tr_student', 'mode' => 'test', 'profileId' => 'pfl_test',
            'amount' => ['value' => '12.50', 'currency' => 'EUR'], 'description' => 'Donatie', 'status' => 'open',
            '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/student', 'type' => 'text/html']],
        ], $overrides);
    }
}
