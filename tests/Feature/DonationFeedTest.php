<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Donor;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class DonationFeedTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.donation_feed.api_key' => 'test-feed-key']);
    }

    public function test_feed_is_empty_without_completed_donations(): void
    {
        Donation::factory()->create(['amount' => '50.00']);

        $this->withToken('test-feed-key')->getJson(route('api.donations.feed'))->assertOk()
            ->assertExactJson(['donationCount' => 0, 'raisedCents' => 0, 'latestDonation' => null, 'recentDonations' => []])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_feed_reports_the_count_total_and_the_most_recently_completed_donation(): void
    {
        $student = User::factory()->approved()->create(['role' => 'student', 'name' => 'Lisa Jansen']);
        $donor = Donor::factory()->create(['name' => 'Piet Pietersen', 'email' => 'private@example.com']);
        $this->travel(-10)->minutes();
        $older = Donation::factory()->for($donor)->completed()->create(['amount' => '10.00']);
        $this->travelBack();
        $latest = Donation::factory()->for($donor)->for($student, 'student')->completed()->create(['amount' => '25.50']);
        Donation::factory()->count(2)->sequence(['status' => 'pending'], ['status' => 'refunded'])->create(['amount' => '99.00']);

        $response = $this->withToken('test-feed-key')->getJson(route('api.donations.feed'))->assertOk()
            ->assertJsonPath('donationCount', 2)
            ->assertJsonPath('raisedCents', 3550)
            ->assertJsonPath('latestDonation', [
                'id' => $latest->id, 'amountCents' => 2550, 'donorName' => 'Piet Pietersen',
                'studentId' => $student->id, 'studentName' => 'Lisa Jansen',
                'completedAt' => $latest->updated_at->toIso8601String(),
            ])
            ->assertJsonPath('recentDonations.*.id', [$latest->id, $older->id])
            ->assertDontSee('private@example.com');
    }

    public function test_a_donation_that_completes_later_becomes_the_latest(): void
    {
        $this->travel(-10)->minutes();
        $pending = Donation::factory()->create(['amount' => '5.00']);
        $this->travelBack();
        $this->travel(-5)->minutes();
        Donation::factory()->completed()->create(['amount' => '7.00']);
        $this->travelBack();

        $pending->status = 'completed';
        $pending->save();

        $this->withToken('test-feed-key')->getJson(route('api.donations.feed'))->assertOk()
            ->assertJsonPath('latestDonation.id', $pending->id);
    }

    public function test_anonymous_donations_hide_the_donor_name(): void
    {
        $donor = Donor::factory()->create(['name' => 'Geheime Gever']);
        Donation::factory()->for($donor)->completed()->create(['is_anonymous' => true]);

        $this->withToken('test-feed-key')->getJson(route('api.donations.feed'))->assertOk()
            ->assertJsonPath('latestDonation.donorName', null)
            ->assertDontSee('Geheime Gever');
    }

    public function test_feed_requires_the_api_key(): void
    {
        $this->getJson(route('api.donations.feed'))->assertUnauthorized();
        $this->withToken('wrong-key')->getJson(route('api.donations.feed'))->assertUnauthorized();

        config(['services.donation_feed.api_key' => '']);
        $this->withToken('')->getJson(route('api.donations.feed'))->assertUnauthorized();
    }
}
