<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountRegistrationSearchTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, array{string}> */
    public static function matchingSearches(): array
    {
        return [
            'partial first name' => ['LiSa'],
            'last name containing an apostrophe' => ["o'neill"],
            'full name with surrounding whitespace' => ["  LISA O'NEILL  "],
            'student number ignoring case' => ['p0012345'],
            'partial student number' => ['1234'],
            'student number with leading zeros' => ['00123'],
            'zero is a valid search term' => ['0'],
        ];
    }

    #[DataProvider('matchingSearches')]
    public function test_admins_can_find_registrations_by_name_or_student_number(string $search): void
    {
        $admin = User::factory()->approved()->create(['role' => 'admin', 'name' => 'Beheerder']);
        $student = User::factory()->create([
            'role' => 'student', 'name' => "Lisa O'Neill", 'student_number' => 'P0012345',
            'login_token_hash' => str_repeat('s', 64),
        ]);
        User::factory()->create(['name' => 'Sam de Vries', 'student_number' => 'P99887766']);

        $this->actingAs($admin)->getJson(route('account.requests', ['search' => $search]))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('data.0.studentNumber', 'P0012345')
            ->assertJsonPath('data.0.approveUrl', route('account.approve', $student))
            ->assertDontSee($student->login_token_hash);
    }

    public function test_search_covers_all_registration_pages_and_keeps_the_filter_when_paginating(): void
    {
        $admin = User::factory()->approved()->create(['role' => 'admin', 'name' => 'Beheerder']);
        User::factory()->count(26)->create(['name' => 'Andere deelnemer']);
        $matches = User::factory()->count(26)->create(['name' => 'Zoekstudent']);

        $response = $this->actingAs($admin)->getJson(route('account.requests', ['search' => 'Zoekstudent']));

        $response->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('total', 26)
            ->assertJsonPath('data.0.id', $matches->first()->id)
            ->assertJsonPath('next_page_url', route('account.requests', ['search' => 'Zoekstudent', 'page' => 2]));
        $this->getJson($response->json('next_page_url'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $matches->last()->id)
            ->assertJsonPath('total', 26)->assertJsonPath('current_page', 2);
    }

    /** @return array<string, array{string}> */
    public static function emptySearches(): array
    {
        return ['empty' => [''], 'whitespace' => ['   ']];
    }

    #[DataProvider('emptySearches')]
    public function test_clearing_search_returns_all_registrations_including_unnamed_accounts(string $search): void
    {
        $admin = User::factory()->approved()->create(['role' => 'admin']);
        $unnamed = User::factory()->create(['name' => null, 'student_number' => null]);

        $this->actingAs($admin)->getJson(route('account.requests', ['search' => $search]))->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('total', 2)
            ->assertJsonPath('data.1.id', $unnamed->id)->assertJsonPath('data.1.studentNumber', null);
    }

    /** @return array<string, array{string}> */
    public static function unmatchedSearches(): array
    {
        return ['no match' => ['Onvindbare naam'], 'SQL injection' => ["x' OR 1=1 --"]];
    }

    #[DataProvider('unmatchedSearches')]
    public function test_unmatched_or_injected_searches_return_an_empty_list(string $search): void
    {
        $admin = User::factory()->approved()->create(['role' => 'admin', 'name' => 'Beheerder']);
        User::factory()->create(['role' => 'student', 'name' => 'Lisa Jansen', 'student_number' => 'P123456']);

        $this->actingAs($admin)->getJson(route('account.requests', ['search' => $search]))->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('total', 0);
    }

    /** @return array<string, array{mixed}> */
    public static function invalidSearches(): array
    {
        return ['array' => [['Lisa']], 'too long' => [str_repeat('a', 256)]];
    }

    #[DataProvider('invalidSearches')]
    public function test_invalid_search_input_returns_422_with_a_readable_message(mixed $search): void
    {
        $admin = User::factory()->approved()->create(['role' => 'admin']);

        $this->actingAs($admin)->getJson(route('account.requests', ['search' => $search]))->assertUnprocessable()
            ->assertJsonValidationErrors(['search' => 'Zoek op naam of studentnummer met maximaal 255 tekens.']);
    }

    public function test_guests_receive_401_when_searching_registrations(): void
    {
        $this->getJson(route('account.requests', ['search' => 'P123456']))->assertUnauthorized();
    }

    /** @return array<string, array{string, string}> */
    public static function forbiddenAccounts(): array
    {
        return [
            'student' => ['student', 'approved'],
            'organization' => ['organisatie', 'approved'],
            'volunteer' => ['vrijwilliger', 'approved'],
            'donor' => ['donateur', 'approved'],
            'guest account' => ['gast', 'approved'],
            'pending admin' => ['admin', 'pending'],
            'rejected admin' => ['admin', 'rejected'],
        ];
    }

    #[DataProvider('forbiddenAccounts')]
    public function test_non_admin_and_unapproved_accounts_receive_403_without_student_details(string $role, string $status): void
    {
        $user = User::factory()->create(['role' => $role, 'registration_status' => $status]);
        User::factory()->create(['role' => 'student', 'student_number' => 'P123456']);

        $this->actingAs($user)->getJson(route('account.requests', ['search' => 'P123456']))
            ->assertForbidden()->assertDontSee('P123456');
    }
}
