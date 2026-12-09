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
            'page_color' => '#fedcba', 'fundraising_goal_cents' => 75025,
        ]);

        $this->actingAs($student)->get(route('account.index'))->assertOk()
            ->assertViewHas('pageData.qr.studentPage', [
                'id' => $student->id, 'name' => 'Lisa Jansen', 'bio' => $student->bio, 'theme' => 'blue',
                'customColor' => '#fedcba', 'goalCents' => 75025,
                'url' => route('students.show', $student),
            ])
            ->assertViewHas('pageData.qr.endpoints.studentPageUpdate', route('account.student-page.update'))
            ->assertViewHas('pageData.qr.studentPageThemes.blue.label', 'Blauw');
    }

    public function test_a_student_can_only_save_their_own_page_settings_without_changing_protected_fields(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'donation_token' => str_repeat('s', 64)]);
        $other = User::factory()->approved()->create(['role' => 'student', 'bio' => 'Mijn eigen verhaal.']);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), [
            'theme' => 'purple', 'bio' => "Hoi, ik ben Lisa!\nIk doe mee voor het goede doel.",
            'customColor' => '#AB12CD', 'goalCents' => 75025,
            'user_id' => $other->id, 'id' => $other->id, 'role' => 'admin', 'name' => 'Andere naam',
            'email' => 'other@example.com', 'donation_token' => str_repeat('x', 64), 'raisedCents' => 99999,
        ])->assertOk()->assertExactJson([
            'message' => 'Je pagina is aangepast.',
            'studentPage' => [
                'id' => $student->id, 'name' => $student->name, 'theme' => 'purple',
                'customColor' => '#ab12cd', 'goalCents' => 75025,
                'bio' => "Hoi, ik ben Lisa!\nIk doe mee voor het goede doel.", 'url' => route('students.show', $student),
            ],
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $student->id, 'page_theme' => 'purple', 'bio' => "Hoi, ik ben Lisa!\nIk doe mee voor het goede doel.",
            'name' => $student->name, 'email' => $student->email, 'role' => 'student', 'donation_token' => str_repeat('s', 64),
            'page_color' => '#ab12cd', 'fundraising_goal_cents' => 75025,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $other->id, 'page_theme' => 'rose', 'bio' => 'Mijn eigen verhaal.',
            'page_color' => null, 'fundraising_goal_cents' => null,
        ]);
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
        $customColourMessage = 'Vul een geldige kleurcode in, bijvoorbeeld #3b82f6.';
        $goalMessage = 'Vul een streefbedrag in tussen € 500,00 en € 42.949.672,95, met maximaal twee decimalen.';
        $valid = ['theme' => 'blue', 'bio' => 'Nieuw verhaal.'];

        return [
            'unknown colour' => [['theme' => '#000000', 'bio' => 'Verhaal.'], 'theme', $colourMessage],
            'CSS injection' => [['theme' => 'red; background:url(javascript:alert(1))', 'bio' => 'Verhaal.'], 'theme', $colourMessage],
            'array colour' => [['theme' => ['blue'], 'bio' => 'Verhaal.'], 'theme', $colourMessage],
            'missing colour' => [['bio' => 'Verhaal.'], 'theme', $colourMessage],
            'missing bio' => [['theme' => 'blue'], 'bio', $bioMessage],
            'array bio' => [['theme' => 'blue', 'bio' => ['Verhaal.']], 'bio', $bioMessage],
            'bio too long' => [['theme' => 'blue', 'bio' => str_repeat('é', 1001)], 'bio', $bioMessage],
            'CSS in custom colour' => [[...$valid, 'customColor' => '#123456;background:red'], 'customColor', $customColourMessage],
            'custom colour without hash' => [[...$valid, 'customColor' => '123456'], 'customColor', $customColourMessage],
            'short custom colour' => [[...$valid, 'customColor' => '#abc'], 'customColor', $customColourMessage],
            'transparent custom colour' => [[...$valid, 'customColor' => '#12345600'], 'customColor', $customColourMessage],
            'array custom colour' => [[...$valid, 'customColor' => ['#123456']], 'customColor', $customColourMessage],
            'goal below the minimum' => [[...$valid, 'goalCents' => 49999], 'goalCents', $goalMessage],
            'one cent goal' => [[...$valid, 'goalCents' => 1], 'goalCents', $goalMessage],
            'zero goal' => [[...$valid, 'goalCents' => 0], 'goalCents', $goalMessage],
            'negative goal' => [[...$valid, 'goalCents' => -1], 'goalCents', $goalMessage],
            'fractional cent goal' => [[...$valid, 'goalCents' => 100.5], 'goalCents', $goalMessage],
            'overflowing goal' => [[...$valid, 'goalCents' => 4294967296], 'goalCents', $goalMessage],
            'empty goal' => [[...$valid, 'goalCents' => null], 'goalCents', $goalMessage],
            'array goal' => [[...$valid, 'goalCents' => [50000]], 'goalCents', $goalMessage],
        ];
    }

    /** @param array<string, mixed> $settings */
    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_return_422_without_changing_the_page(array $settings, string $field, string $message): void
    {
        $student = User::factory()->approved()->create([
            'role' => 'student', 'page_theme' => 'amber', 'bio' => 'Bestaand verhaal.',
            'page_color' => '#123456', 'fundraising_goal_cents' => 35000,
        ]);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), $settings)
            ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

        $this->assertDatabaseHas('users', [
            'id' => $student->id, 'page_theme' => 'amber', 'bio' => 'Bestaand verhaal.',
            'page_color' => '#123456', 'fundraising_goal_cents' => 35000,
        ]);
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
                'customColor' => null, 'goalCents' => 50000,
                'url' => route('students.show', $student),
            ])
            ->assertViewHas('pageData.qr.studentId', $student->id)
            ->assertViewHas('pageData.qr.personalFundraising', ['goalCents' => 50000, 'raisedCents' => 1250])
            ->assertViewHas('pageData.qr.personalDonationTotalUrl', route('students.donations.total', $student))
            ->assertDontSee($student->email)->assertDontSee($student->student_number)->assertDontSee($student->attendance_token)
            ->assertDontSee($student->bio, false);
    }

    public function test_a_goal_saved_below_the_minimum_is_shown_as_the_minimum(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'fundraising_goal_cents' => 1]);

        $this->get(route('students.show', $student))->assertOk()
            ->assertViewHas('pageData.qr.studentPage.goalCents', 50000)
            ->assertViewHas('pageData.qr.personalFundraising.goalCents', 50000);
    }

    public function test_a_student_page_is_public_without_qr_activation_and_does_not_create_tokens(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'donation_token' => null]);

        $this->get(route('students.show', $student))->assertOk()
            ->assertViewHas('pageData.qr.studentToken', null)
            ->assertViewHas('pageData.qr.studentPage.theme', 'rose')
            ->assertViewHas('pageData.qr.studentPage.customColor', null)
            ->assertViewHas('pageData.qr.studentPage.goalCents', 50000);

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

    public function test_students_can_return_to_a_standard_colour_without_resetting_their_goal(): void
    {
        $student = User::factory()->approved()->create([
            'role' => 'student', 'page_color' => '#abcdef', 'fundraising_goal_cents' => 75000,
        ]);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), [
            'theme' => 'yellow', 'customColor' => null, 'bio' => 'Mijn actie.',
        ])->assertOk()->assertJsonPath('studentPage.customColor', null)
            ->assertJsonPath('studentPage.theme', 'yellow')->assertJsonPath('studentPage.goalCents', 75000);

        $this->assertDatabaseHas('users', [
            'id' => $student->id, 'page_theme' => 'yellow', 'page_color' => null, 'fundraising_goal_cents' => 75000,
        ]);
    }

    public function test_saving_a_bio_with_an_older_payload_preserves_the_saved_colour_and_goal(): void
    {
        $student = User::factory()->approved()->create([
            'role' => 'student', 'page_color' => '#abcdef', 'fundraising_goal_cents' => 75000,
        ]);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), [
            'theme' => 'rose', 'bio' => 'Nieuw verhaal.',
        ])->assertOk()->assertJsonPath('studentPage.customColor', '#abcdef')->assertJsonPath('studentPage.goalCents', 75000);

        $this->assertDatabaseHas('users', [
            'id' => $student->id, 'page_color' => '#abcdef', 'fundraising_goal_cents' => 75000, 'bio' => 'Nieuw verhaal.',
        ]);
    }

    /** @return array<string, array{string}> */
    public static function customColours(): array
    {
        return [
            'white' => ['#ffffff'], 'black' => ['#000000'], 'arbitrary colour' => ['#f3a219'],
        ];
    }

    #[DataProvider('customColours')]
    public function test_any_opaque_colour_is_saved_and_published(string $colour): void
    {
        $student = User::factory()->approved()->create(['role' => 'student']);

        $this->actingAs($student)->patchJson(route('account.student-page.update'), [
            'theme' => 'rose', 'bio' => '', 'customColor' => $colour,
        ])->assertOk()->assertJsonPath('studentPage.customColor', $colour);

        $this->assertDatabaseHas('users', ['id' => $student->id, 'page_color' => $colour]);
        $this->get(route('students.show', $student))->assertOk()->assertViewHas('pageData.qr.studentPage.customColor', $colour);
        $this->getJson(route('students.directory'))->assertOk()->assertJsonPath('students.0.customColor', $colour);
    }

    public function test_students_receive_twenty_standard_colours_and_can_save_a_new_standard_colour(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student']);

        $response = $this->actingAs($student)->get(route('account.index'))->assertOk()
            ->assertViewHas('pageData.qr.studentPageThemes.orange.label', 'Oranje')
            ->assertViewHas('pageData.qr.studentPageThemes.orange.accent', '#f97316')
            ->assertViewHas('pageData.qr.studentPageThemes.amber.label', 'Amber')
            ->assertViewHas('pageData.qr.studentPageThemes.amber.accent', '#f59e0b')
            ->assertViewHas('pageData.qr.studentPageThemes.rose.label', 'Framboos');

        $this->assertCount(20, $response->viewData('pageData')['qr']['studentPageThemes']);
        $this->patchJson(route('account.student-page.update'), ['theme' => 'white', 'bio' => ''])
            ->assertOk()->assertJsonPath('studentPage.theme', 'white');
        $this->assertDatabaseHas('users', ['id' => $student->id, 'page_theme' => 'white', 'page_color' => null]);
    }
}
