<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentPageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_student_receives_their_own_saved_page_settings_in_the_account(): void
    {
        $student = User::factory()->approved()->create([
            'role' => 'student', 'name' => 'Lisa Jansen', 'page_theme' => 'blue', 'bio' => 'Ik haal geld op om wensen waar te maken.',
        ]);

        $this->actingAs($student)->get(route('account.index'))->assertOk()
            ->assertViewHas('pageData.qr.studentPage', [
                'id' => $student->id, 'name' => 'Lisa Jansen', 'bio' => $student->bio, 'theme' => 'blue',
                'url' => route('students.show', $student),
            ])
            ->assertViewHas('pageData.qr.endpoints.studentPageUpdate', route('account.student-page.update'))
            ->assertViewHas('pageData.qr.studentPageThemes.blue.label', 'Blauw');
    }

    public function test_a_student_can_only_save_their_own_bio_and_colour_without_changing_protected_fields(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'donation_token' => str_repeat('s', 64)]);
        $other = User::factory()->approved()->create(['role' => 'student', 'bio' => 'Mijn eigen verhaal.']);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), [
            'theme' => 'purple', 'bio' => "Hoi, ik ben Lisa!\nIk doe mee voor het goede doel.",
            'user_id' => $other->id, 'id' => $other->id, 'role' => 'admin', 'name' => 'Andere naam',
            'email' => 'other@example.com', 'donation_token' => str_repeat('x', 64), 'raisedCents' => 99999,
        ])->assertOk()->assertExactJson([
            'message' => 'Je pagina is aangepast.',
            'studentPage' => [
                'id' => $student->id, 'name' => $student->name, 'theme' => 'purple',
                'bio' => "Hoi, ik ben Lisa!\nIk doe mee voor het goede doel.", 'url' => route('students.show', $student),
            ],
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $student->id, 'page_theme' => 'purple', 'bio' => "Hoi, ik ben Lisa!\nIk doe mee voor het goede doel.",
            'name' => $student->name, 'email' => $student->email, 'role' => 'student', 'donation_token' => str_repeat('s', 64),
        ]);
        $this->assertDatabaseHas('users', ['id' => $other->id, 'page_theme' => 'rose', 'bio' => 'Mijn eigen verhaal.']);
        $this->assertDatabaseCount('donations', 0);
    }

    public function test_a_student_can_clear_their_bio(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'bio' => 'Oude tekst.']);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), ['theme' => 'green', 'bio' => ''])
            ->assertOk()->assertJsonPath('studentPage.bio', '');

        $this->assertDatabaseHas('users', ['id' => $student->id, 'bio' => null, 'page_theme' => 'green']);
    }

    public function test_a_bio_can_contain_one_thousand_multibyte_characters(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student']);
        $bio = str_repeat('é', 1000);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), ['theme' => 'teal', 'bio' => $bio])
            ->assertOk()->assertJsonPath('studentPage.bio', $bio);

        $this->assertDatabaseHas('users', ['id' => $student->id, 'bio' => $bio, 'page_theme' => 'teal']);
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function invalidSettings(): array
    {
        $colourMessage = 'Kies een van de beschikbare paginakleuren.';
        $bioMessage = 'Schrijf een bio van maximaal 1.000 tekens.';

        return [
            'unknown colour' => [['theme' => '#000000', 'bio' => 'Verhaal.'], 'theme', $colourMessage],
            'CSS injection' => [['theme' => 'red; background:url(javascript:alert(1))', 'bio' => 'Verhaal.'], 'theme', $colourMessage],
            'array colour' => [['theme' => ['blue'], 'bio' => 'Verhaal.'], 'theme', $colourMessage],
            'missing colour' => [['bio' => 'Verhaal.'], 'theme', $colourMessage],
            'missing bio' => [['theme' => 'blue'], 'bio', $bioMessage],
            'array bio' => [['theme' => 'blue', 'bio' => ['Verhaal.']], 'bio', $bioMessage],
            'bio too long' => [['theme' => 'blue', 'bio' => str_repeat('é', 1001)], 'bio', $bioMessage],
        ];
    }

    /** @param array<string, mixed> $settings */
    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_return_422_without_changing_the_page(array $settings, string $field, string $message): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'page_theme' => 'amber', 'bio' => 'Bestaand verhaal.']);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), $settings)
            ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

        $this->assertDatabaseHas('users', ['id' => $student->id, 'page_theme' => 'amber', 'bio' => 'Bestaand verhaal.']);
    }

    public function test_guests_receive_401_when_attempting_to_change_a_page(): void
    {
        $this->patchJson(route('account.student-page.update'), ['theme' => 'blue', 'bio' => 'Verhaal.'])->assertUnauthorized();
    }

    /** @return array<string, array{string, string}> */
    public static function forbiddenAccounts(): array
    {
        return [
            'pending student' => ['student', 'pending'], 'rejected student' => ['student', 'rejected'],
            'admin' => ['admin', 'approved'], 'organisation' => ['organisatie', 'approved'],
            'volunteer' => ['vrijwilliger', 'approved'], 'donor' => ['donateur', 'approved'], 'guest' => ['gast', 'approved'],
        ];
    }

    #[DataProvider('forbiddenAccounts')]
    public function test_other_roles_and_unapproved_accounts_receive_403_without_changing_their_page(string $role, string $status): void
    {
        $user = User::factory()->create(['role' => $role, 'registration_status' => $status, 'bio' => 'Bestaand verhaal.']);

        $this->actingAs($user)->patchJson(route('account.student-page.update'), ['theme' => 'blue', 'bio' => 'Nieuw verhaal.'])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'bio' => 'Bestaand verhaal.', 'page_theme' => 'rose']);
    }

    public function test_non_student_accounts_receive_no_page_editor_settings(): void
    {
        $user = User::factory()->approved()->create(['role' => 'organisatie']);

        $this->actingAs($user)->get(route('account.index'))->assertOk()->assertViewHas('pageData.qr.studentPage', null);
    }

    /** @return array<string, array{string}> */
    public static function publicPageRoutes(): array
    {
        return ['stable student page' => ['students.show'], 'existing QR link' => ['students.donation']];
    }

    #[DataProvider('publicPageRoutes')]
    public function test_public_pages_show_the_saved_story_and_real_personal_total_without_private_details(string $routeName): void
    {
        $student = User::factory()->approved()->create([
            'role' => 'student', 'name' => 'Lisa Jansen', 'page_theme' => 'green', 'bio' => '<script>alert("bio")</script>',
            'email' => 'private-lisa@example.com', 'student_number' => 'private-number',
            'attendance_token' => str_repeat('a', 64), 'donation_token' => str_repeat('s', 64),
        ]);
        Donation::factory()->completed()->for($student, 'student')->create(['amount' => '12.50']);
        Donation::factory()->for($student, 'student')->create(['amount' => '99.00']);
        $parameter = $routeName === 'students.donation' ? $student->donation_token : $student;

        $this->get(route($routeName, $parameter))->assertOk()
            ->assertViewHas('pageData.qr.studentPage', [
                'id' => $student->id, 'name' => 'Lisa Jansen', 'bio' => $student->bio, 'theme' => 'green',
                'url' => route('students.show', $student),
            ])
            ->assertViewHas('pageData.qr.studentId', $student->id)
            ->assertViewHas('pageData.qr.personalFundraising', ['goalCents' => 50000, 'raisedCents' => 1250])
            ->assertViewHas('pageData.qr.personalDonationTotalUrl', route('students.donations.total', $student))
            ->assertDontSee($student->email)->assertDontSee($student->student_number)->assertDontSee($student->attendance_token)
            ->assertDontSee($student->bio, false);
    }

    public function test_a_student_page_is_public_without_qr_activation_and_does_not_create_tokens(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'donation_token' => null]);

        $this->get(route('students.show', $student))->assertOk()
            ->assertViewHas('pageData.qr.studentToken', null)
            ->assertViewHas('pageData.qr.studentPage.theme', 'rose');

        $this->assertDatabaseHas('users', ['id' => $student->id, 'donation_token' => null, 'attendance_token' => null]);
    }

    public function test_the_public_meter_only_exposes_the_bound_students_total(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student']);
        $other = User::factory()->approved()->create(['role' => 'student']);
        Donation::factory()->completed()->for($student, 'student')->create(['amount' => '12.50']);
        Donation::factory()->completed()->for($other, 'student')->create(['amount' => '20.00']);

        $this->getJson(route('students.donations.total', ['student' => $student, 'user_id' => $other->id]))->assertOk()
            ->assertExactJson(['raisedCents' => 1250])->assertHeader('Cache-Control', 'no-store, private');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function hiddenStudents(): array
    {
        return [
            'pending student' => [['registration_status' => 'pending']],
            'rejected student' => [['registration_status' => 'rejected']],
            'organisation' => [['role' => 'organisatie']],
            'unnamed student' => [['name' => null]],
            'blank name' => [['name' => '   ']],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('hiddenStudents')]
    public function test_ineligible_students_return_404_for_the_public_page_and_meter(array $attributes): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', ...$attributes]);

        $this->get(route('students.show', $student))->assertNotFound();
        $this->getJson(route('students.donations.total', $student))->assertNotFound();
    }

    public function test_a_student_without_a_name_can_edit_their_page_but_is_not_offered_a_broken_public_link(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'name' => null]);

        $this->actingAs($student)->get(route('account.index'))->assertOk()
            ->assertViewHas('pageData.qr.studentPage.url', null);
    }

    public function test_missing_students_return_404_instead_of_a_page_or_total(): void
    {
        $this->get(route('students.show', 999))->assertNotFound();
        $this->getJson(route('students.donations.total', 999))->assertNotFound();
    }
}
