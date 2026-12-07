<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StudentParticipantsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_participants_page_starts_empty_and_uses_the_existing_top_five_endpoint(): void
    {
        $this->get(route('participants.index'))->assertOk()
            ->assertViewHas('pageData.page.name', 'participants')
            ->assertViewHas('pageData.page.students', [])
            ->assertViewHas('pageData.page.studentRanking', [])
            ->assertViewHas('pageData.links.students', route('students.directory'))
            ->assertViewHas('pageData.links.studentRanking', route('students.ranking'))
            ->assertViewHas('pageData.links.participants', route('participants.index'));
    }

    public function test_the_homepage_does_not_load_the_separate_participants_page(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertViewMissing('pageData.page.students')
            ->assertViewMissing('pageData.page.studentRanking')
            ->assertViewMissing('pageData.links.students')
            ->assertViewHas('pageData.links.participants', route('participants.index'));
    }

    public function test_the_public_directory_lists_all_approved_named_students_including_zero_without_private_information(): void
    {
        $zoe = User::factory()->approved()->create([
            'role' => 'student', 'name' => 'Zoë de Vries', 'bio' => 'Ik maak graag wensen waar.', 'page_theme' => 'purple',
            'email' => 'private-zoe@example.com', 'student_number' => 'private-number', 'donation_token' => str_repeat('z', 64),
            'page_color' => '#abcd12', 'fundraising_goal_cents' => 25000,
        ]);
        $lisa = User::factory()->approved()->create(['role' => 'student', 'name' => 'Lisa Jansen', 'donation_token' => null]);
        User::factory()->create(['role' => 'student', 'name' => 'Nog niet goedgekeurd']);
        User::factory()->create(['role' => 'student', 'registration_status' => 'rejected']);
        User::factory()->approved()->create(['role' => 'organisatie']);
        User::factory()->approved()->count(2)->sequence(['name' => null], ['name' => '   '])->create(['role' => 'student']);
        Donation::factory()->completed()->for($zoe, 'student')->create(['amount' => '25.25']);
        Donation::factory()->for($zoe, 'student')->create(['amount' => '100.00']);
        $expected = [
            ['id' => $lisa->id, 'name' => 'Lisa Jansen', 'bio' => '', 'theme' => 'rose',
                'customColor' => null, 'goalCents' => 50000,
                'url' => route('students.show', $lisa), 'raisedCents' => 0],
            ['id' => $zoe->id, 'name' => 'Zoë de Vries', 'bio' => 'Ik maak graag wensen waar.', 'theme' => 'purple',
                'customColor' => '#abcd12', 'goalCents' => 25000,
                'url' => route('students.show', $zoe), 'raisedCents' => 2525],
        ];

        $this->getJson(route('students.directory', ['limit' => 1, 'role' => 'admin']))->assertOk()
            ->assertExactJson(['students' => $expected])->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('participants.index'))->assertOk()->assertViewHas('pageData.page.students', $expected)
            ->assertViewHas('pageData.page.studentRanking', [
                ['id' => $zoe->id, 'name' => 'Zoë de Vries', 'rank' => 1, 'raisedCents' => 2525],
            ])->assertDontSee($zoe->email)->assertDontSee($zoe->student_number)->assertDontSee($zoe->donation_token);
    }

    public function test_the_participants_list_is_not_limited_to_the_top_five(): void
    {
        $students = User::factory()->approved()->count(7)->sequence(
            ...array_map(fn (int $number): array => ['name' => 'Student '.$number], range(1, 7)),
        )->create(['role' => 'student']);
        Donation::factory()->completed()->for($students[0], 'student')->create(['amount' => '10.00']);

        $this->getJson(route('students.directory'))->assertOk()->assertJsonCount(7, 'students')
            ->assertJsonPath('students.6.name', 'Student 7')->assertJsonPath('students.6.raisedCents', 0);
    }

    public function test_saving_a_student_story_updates_both_the_participants_card_and_public_page(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student']);
        $this->actingAs($student)->patchJson(route('account.student-page.update'), [
            'theme' => 'blue', 'bio' => 'Samen zorgen we voor bijzondere momenten.',
        ])->assertOk();

        $this->get(route('participants.index'))->assertOk()
            ->assertViewHas('pageData.page.students.0.bio', 'Samen zorgen we voor bijzondere momenten.')
            ->assertViewHas('pageData.page.students.0.theme', 'blue');
        $this->get(route('students.show', $student))->assertOk()
            ->assertViewHas('pageData.qr.studentPage.bio', 'Samen zorgen we voor bijzondere momenten.')
            ->assertViewHas('pageData.qr.studentPage.theme', 'blue');
    }

    public function test_student_bios_and_names_cannot_escape_the_participants_bootstrap_script(): void
    {
        $student = User::factory()->approved()->create([
            'role' => 'student', 'name' => '<script>alert("name")</script>', 'bio' => '</script><script>alert("bio")</script>',
        ]);

        $this->get(route('participants.index'))->assertOk()
            ->assertViewHas('pageData.page.students.0.bio', $student->bio)
            ->assertDontSee($student->name, false)->assertDontSee($student->bio, false);
    }
}
