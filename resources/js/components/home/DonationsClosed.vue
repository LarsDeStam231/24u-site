<script setup>
import { computed, ref } from 'vue';
import DonationCounter from './DonationCounter.vue';
import ActionButton from '../ui/ActionButton.vue';
import AppIcon from '../ui/AppIcon.vue';

const props = defineProps({
    event: { type: Object, required: true },
    links: { type: Object, required: true },
});

const raisedCents = ref(props.event.fundraising.raisedCents);
const unlockedChallenges = computed(() => props.event.challenges.filter((challenge) => challenge.amountCents <= raisedCents.value).length);
</script>

<template>
    <section class="donations-closed" aria-labelledby="donations-closed-title">
        <span v-for="heart in 3" :key="heart" class="donations-closed-heart" aria-hidden="true"><AppIcon name="heart" /></span>
        <span class="donations-closed-icon"><AppIcon name="heart" /></span>
        <p class="donations-closed-badge">Donaties gesloten</p>
        <h2 id="donations-closed-title">De actie is afgelopen. Wat een succes!</h2>
        <p class="donations-closed-text">{{ event.name }} zit erop en doneren kan niet meer. Aan alle donateurs, studenten, docenten, sponsoren en kijkers: dankjewel! Samen helpen we {{ event.foundation.name }} om bijzondere wensen waar te maken.</p>
        <DonationCounter :fundraising="event.fundraising" :challenges="[]" :endpoint="links.donationTotal" title="Samen opgehaald" :show-next-challenge="false" @raised-cents-updated="raisedCents = $event" />
        <p v-if="unlockedChallenges" class="donations-closed-text">Goed voor <strong>{{ unlockedChallenges }} van de {{ event.challenges.length }}</strong> challenge-mijlpalen.</p>
        <div class="flex flex-wrap justify-center gap-3">
            <ActionButton :href="links.challenges" icon="trophy">Bekijk de challenges</ActionButton>
            <ActionButton :href="links.participants" variant="outline" icon="users">Ontmoet de deelnemers</ActionButton>
        </div>
    </section>
</template>
