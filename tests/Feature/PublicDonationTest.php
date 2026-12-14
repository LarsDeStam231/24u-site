<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Donor;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PublicDonationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_public_feed_shows_only_paid_non_anonymous_donations_without_private_details(): void
    {
        $donor = Donor::factory()->create(['name' => 'Eerdere naam', 'email' => 'prive@example.com', 'phone' => '0612345678']);
        $legacy = Donation::factory()->for($donor)->completed()->create(['amount' => '1.00']);
        $public = Donation::factory()->for($donor)->completed()->create([
            'donor_name' => 'Gekozen naam', 'amount' => '12.50', 'transaction_fee_cents' => 25,
            'message' => 'Veel succes met de actie!', 'payment_id' => 'tr_prive', 'payment_method' => 'ideal',
        ]);
        Donation::factory()->for($donor)->completed()->create([
            'is_anonymous' => true, 'donor_name' => 'Anonieme naam', 'message' => 'Privé bericht',
        ]);
        Donation::factory()->for($donor)->count(5)->sequence(
            ['status' => 'pending'], ['status' => 'failed'], ['status' => 'cancelled'],
            ['status' => 'refunded'], ['status' => 'expired'],
        )->create(['donor_name' => 'Niet betaald', 'message' => 'Niet openbaar']);

        $this->getJson(route('donations.public.feed', ['status' => 'pending', 'anonymous' => true]))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data', [
                ['id' => $public->id, 'name' => 'Gekozen naam', 'amountCents' => 1250, 'message' => 'Veel succes met de actie!'],
                ['id' => $legacy->id, 'name' => 'Eerdere naam', 'amountCents' => 100, 'message' => null],
            ])
            ->assertJsonPath('total', 2)
            ->assertDontSee('prive@example.com')
            ->assertDontSee('0612345678')
            ->assertDontSee('tr_prive')
            ->assertDontSee('Privé bericht')
            ->assertDontSee('Anonieme naam')
            ->assertDontSee('Niet openbaar');
    }

    public function test_guests_can_view_the_donation_page_with_the_same_public_data_and_livestream_links(): void
    {
        $donor = Donor::factory()->create(['name' => 'Dana', 'email' => 'geheim@example.com']);
        $public = Donation::factory()->for($donor)->completed()->create(['message' => 'Zet hem op!']);
        Donation::factory()->completed()->create(['is_anonymous' => true, 'message' => 'Dit blijft privé']);

        $this->get(route('donations.public.index'))->assertOk()
            ->assertViewIs('site')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('pageData.page.publicDonations.data', [
                ['id' => $public->id, 'name' => 'Dana', 'amountCents' => 2500, 'message' => 'Zet hem op!'],
            ])
            ->assertViewHas('pageData.links.publicDonationFeed', route('donations.public.feed'))
            ->assertViewHas('pageData.links.donationOverlay', route('donations.overlay'))
            ->assertDontSee('geheim@example.com')
            ->assertDontSee('Dit blijft privé');
    }

    public function test_all_public_donations_remain_accessible_across_pages_newest_first(): void
    {
        $donations = Donation::factory()->completed()->count(25)->create();

        $this->getJson(route('donations.public.feed'))->assertOk()
            ->assertJsonCount(24, 'data')
            ->assertJsonPath('data.0.id', $donations->last()->id)
            ->assertJsonPath('total', 25)
            ->assertJsonPath('next_page_url', route('donations.public.feed', ['page' => 2]));
        $this->get(route('donations.public.index', ['page' => 2]))->assertOk()
            ->assertViewHas('pageData.page.publicDonations.data', [
                ['id' => $donations->first()->id, 'name' => $donations->first()->donor->name, 'amountCents' => 2500, 'message' => null],
            ])
            ->assertViewHas('pageData.page.publicDonations.current_page', 2);
    }

    public function test_names_and_messages_cannot_break_out_of_the_page_bootstrap_script(): void
    {
        $name = '</script><script>alert("naam")</script>';
        $message = '</script><script>alert("bericht")</script>';
        Donation::factory()->completed()->create(['donor_name' => $name, 'message' => $message]);

        $this->get(route('donations.public.index'))->assertOk()
            ->assertViewHas('pageData.page.publicDonations.data.0.name', $name)
            ->assertViewHas('pageData.page.publicDonations.data.0.message', $message)
            ->assertDontSee($name, false)
            ->assertDontSee($message, false);
    }

    public function test_the_overlay_has_a_transparent_body_and_uses_the_public_feed_without_loading_private_donations(): void
    {
        Donation::factory()->completed()->create(['is_anonymous' => true, 'message' => 'Privé voor de organisatie']);

        $this->get(route('donations.overlay'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('pageData.page.name', 'donation-overlay')
            ->assertViewHas('pageData.links.publicDonationFeed', route('donations.public.feed'))
            ->assertSee('<body class="donation-overlay-body">', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('Privé voor de organisatie');
    }

    public function test_the_public_feed_is_empty_before_any_public_donation_is_paid(): void
    {
        $this->getJson(route('donations.public.feed'))->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('total', 0);
    }
}
