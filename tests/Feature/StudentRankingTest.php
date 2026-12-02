<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentRankingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_public_top_five_is_empty_until_a_student_receives_a_confirmed_donation(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student']);
        Donation::factory()->for($student, 'student')->create();
        Donation::factory()->completed()->create();

        $this->getJson(route('students.ranking'))->assertOk()->assertExactJson(['students' => []])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_public_ranking_only_returns_the_top_five_even_when_a_larger_limit_is_requested(): void
    {
        $sixth = $this->studentWithAmount('Zesde Student', '10.00');
        $fifth = $this->studentWithAmount('Vijfde Student', '20.00');
        $fourth = $this->studentWithAmount('Vierde Student', '30.00');
        $third = $this->studentWithAmount('Derde Student', '40.00');
        $second = $this->studentWithAmount('Tweede Student', '50.00');
        $first = $this->studentWithAmount('Eerste Student', '60.00');
        Donation::factory()->completed()->for($first, 'student')->create(['amount' => '5.25', 'is_anonymous' => true]);
        Donation::factory()->for($sixth, 'student')->count(5)->sequence(
            ['status' => 'pending'], ['status' => 'failed'], ['status' => 'cancelled'], ['status' => 'expired'], ['status' => 'refunded'],
        )->create(['amount' => '1000.00']);
        $unapproved = User::factory()->create(['role' => 'student']);
        $admin = User::factory()->approved()->create(['role' => 'admin']);
        Donation::factory()->completed()->count(2)->sequence(['user_id' => $unapproved->id], ['user_id' => $admin->id])
            ->create(['amount' => '2000.00']);

        $expected = [
            ['id' => $first->id, 'name' => 'Eerste Student', 'rank' => 1, 'raisedCents' => 6525],
            ['id' => $second->id, 'name' => 'Tweede Student', 'rank' => 2, 'raisedCents' => 5000],
            ['id' => $third->id, 'name' => 'Derde Student', 'rank' => 3, 'raisedCents' => 4000],
            ['id' => $fourth->id, 'name' => 'Vierde Student', 'rank' => 4, 'raisedCents' => 3000],
            ['id' => $fifth->id, 'name' => 'Vijfde Student', 'rank' => 5, 'raisedCents' => 2000],
        ];
        $this->getJson(route('students.ranking', ['limit' => 100, 'full' => true]))->assertOk()
            ->assertExactJson(['students' => $expected]);
        $this->get(route('donations.index'))->assertOk()
            ->assertViewHas('pageData.page.studentRanking', $expected)
            ->assertViewHas('pageData.links.studentRanking', route('students.ranking'));
    }

    public function test_equal_amounts_share_a_place_and_names_and_ids_break_ties_consistently(): void
    {
        $zoe = $this->studentWithAmount('Zoë de Vries', '25.00');
        $firstLisa = $this->studentWithAmount('Lisa Jansen', '25.00');
        $secondLisa = $this->studentWithAmount('Lisa Jansen', '25.00');
        $sam = $this->studentWithAmount('Sam de Vries', '10.00');

        $this->getJson(route('students.ranking'))->assertOk()->assertExactJson(['students' => [
            ['id' => $firstLisa->id, 'name' => 'Lisa Jansen', 'rank' => 1, 'raisedCents' => 2500],
            ['id' => $secondLisa->id, 'name' => 'Lisa Jansen', 'rank' => 1, 'raisedCents' => 2500],
            ['id' => $zoe->id, 'name' => 'Zoë de Vries', 'rank' => 1, 'raisedCents' => 2500],
            ['id' => $sam->id, 'name' => 'Sam de Vries', 'rank' => 4, 'raisedCents' => 1000],
        ]]);
    }

    public function test_refunded_donations_disappear_from_the_public_ranking(): void
    {
        $student = $this->studentWithAmount('Lisa Jansen', '25.00');
        $student->donations()->update(['status' => 'refunded']);

        $this->getJson(route('students.ranking'))->assertOk()->assertExactJson(['students' => []]);
    }

    /** @return array<string, array{string}> */
    public static function rankingRoles(): array
    {
        return ['admin' => ['admin'], 'organisation' => ['organisatie']];
    }

    #[DataProvider('rankingRoles')]
    public function test_admins_and_organisers_can_read_the_full_ranking_including_students_at_zero(string $role): void
    {
        $viewer = User::factory()->approved()->create(['role' => $role]);
        $students = User::factory()->approved()->count(6)->create(['role' => 'student']);
        $zero = User::factory()->approved()->create(['role' => 'student', 'name' => 'Nog geen donaties', 'donation_token' => null]);
        Donation::factory()->completed()->count(6)->sequence(
            ...$students->map(fn (User $student): array => ['user_id' => $student->id])->all(),
        )->create();

        $this->actingAs($viewer)->getJson(route('account.students.ranking'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(7, 'students')
            ->assertJsonPath('students.6', ['id' => $zero->id, 'name' => 'Nog geen donaties', 'rank' => 7, 'raisedCents' => 0]);
        $this->get(route('account.index'))->assertOk()
            ->assertViewHas('pageData.qr.canViewStudentRanking', true)
            ->assertViewHas('pageData.qr.endpoints.studentRanking', route('account.students.ranking'));
    }

    public function test_guests_receive_401_and_students_receive_403_for_the_full_ranking(): void
    {
        $this->getJson(route('account.students.ranking'))->assertUnauthorized();
        $student = User::factory()->approved()->create(['role' => 'student']);

        $this->actingAs($student)->getJson(route('account.students.ranking'))->assertForbidden();
        $this->get(route('account.index'))->assertOk()->assertViewHas('pageData.qr.canViewStudentRanking', false);
    }

    /** @return array<string, array{string, string, bool}> */
    public static function rankingPermissions(): array
    {
        return [
            'approved admin' => ['admin', 'approved', true],
            'approved organisation' => ['organisatie', 'approved', true],
            'student' => ['student', 'approved', false],
            'volunteer' => ['vrijwilliger', 'approved', false],
            'donor' => ['donateur', 'approved', false],
            'guest' => ['gast', 'approved', false],
            'pending admin' => ['admin', 'pending', false],
            'rejected organisation' => ['organisatie', 'rejected', false],
        ];
    }

    #[DataProvider('rankingPermissions')]
    public function test_the_full_ranking_permission_is_only_granted_to_approved_admins_and_organisers(string $role, string $status, bool $allowed): void
    {
        $user = User::factory()->make(['role' => $role, 'registration_status' => $status]);

        $this->assertSame($allowed, Gate::forUser($user)->allows('view-student-ranking'));
    }

    public function test_personal_donation_and_payment_return_pages_do_not_offer_the_public_ranking(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'donation_token' => str_repeat('s', 64)]);
        $donation = Donation::factory()->completed()->for($student, 'student')->create();

        $this->get(route('students.donation', $student->donation_token))->assertOk()
            ->assertViewMissing('pageData.page.studentRanking')->assertViewMissing('pageData.links.studentRanking');
        $this->get(URL::signedRoute('donations.return', ['donation' => $donation], absolute: false))->assertOk()
            ->assertViewMissing('pageData.page.studentRanking')->assertViewMissing('pageData.links.studentRanking');
    }

    private function studentWithAmount(string $name, string $amount): User
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'name' => $name]);
        Donation::factory()->completed()->for($student, 'student')->create(['amount' => $amount]);

        return $student;
    }
}
