<script setup>
import { ref } from 'vue';
import HeroSection from '../components/home/HeroSection.vue';
import EventHighlights from '../components/home/EventHighlights.vue';
import HomeContentGrid from '../components/home/HomeContentGrid.vue';
import LivestreamCard from '../components/home/LivestreamCard.vue';
import DonationCard from '../components/home/DonationCard.vue';
import ChallengesCard from '../components/home/ChallengesCard.vue';
import ProgramCard from '../components/home/ProgramCard.vue';
import SponsorsSection from '../components/home/SponsorsSection.vue';

const props = defineProps({
    event: { type: Object, required: true },
    page: { type: Object, required: true },
    links: { type: Object, required: true },
});

const raisedCents = ref(props.event.fundraising.raisedCents);

function updateRaisedCents(amount) {
    raisedCents.value = amount;
}
</script>

<template>
    <div>
        <HeroSection :event="event" :links="links" @raised-cents-updated="updateRaisedCents" />
        <EventHighlights :items="event.highlights" />
        <div class="home-content page-container">
            <HomeContentGrid>
                <LivestreamCard :stream="event.stream" :image="event.images.livestream" :starts-at="event.startsAt" />
                <DonationCard :foundation="event.foundation" :donate-page="links.donationStore ? links.donations : null" :closed-page="event.donationsClosed ? links.donations : null" />
                <ChallengesCard :challenges="event.challenges" :raised-cents="raisedCents" :href="links.challenges" />
                <ProgramCard :items="event.schedule" :href="links.program" />
            </HomeContentGrid>
            <SponsorsSection :tiers="event.sponsorTiers" :foundation-name="event.foundation.name" :benefits="event.sponsorBenefits" :href="links.sponsors" />
        </div>
    </div>
</template>
