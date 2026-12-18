<script setup>
import { computed } from 'vue';
import DonationCounter from '../components/home/DonationCounter.vue';
import DonationForm from '../components/home/DonationForm.vue';
import ActionButton from '../components/ui/ActionButton.vue';
import AppIcon from '../components/ui/AppIcon.vue';
import { studentThemeStyle } from '../utils/studentPage';

const props = defineProps({
    qr: { type: Object, required: true },
    event: { type: Object, required: true },
    links: { type: Object, required: true },
});
const student = computed(() => props.qr.studentPage);
const defaultBio = computed(() => props.event.donationsClosed
    ? `Ik deed mee aan ${props.event.name} om samen bijzondere wensen mogelijk te maken. Bedankt voor alle steun!`
    : `Ik doe mee aan ${props.event.name} om samen bijzondere wensen mogelijk te maken. Help jij mij om mijn donatiedoel te behalen?`);
const themeStyle = computed(() => studentThemeStyle(student.value.theme, props.event.studentPageThemes, student.value.customColor));
</script>

<template>
    <div class="student-donation-page student-themed mx-auto grid w-full max-w-6xl gap-6" :style="themeStyle">
        <a :href="links.participants" class="justify-self-start text-sm font-semibold text-slate-600 underline underline-offset-4">← Alle deelnemers</a>
        <section class="student-story grid gap-4 rounded-2xl border border-slate-200 p-6 sm:p-8" aria-labelledby="student-story-title">
            <p class="student-story-label flex items-center gap-3 text-sm font-bold"><span class="student-story-icon flex size-10 shrink-0 items-center justify-center rounded-xl"><AppIcon name="heart" /></span>Mijn actie voor {{ event.foundation.name }}</p>
            <h1 id="student-story-title" class="text-3xl font-extrabold sm:text-4xl">{{ student.name }}</h1>
            <p class="max-w-3xl leading-relaxed whitespace-pre-line text-slate-700">{{ student.bio || defaultBio }}</p>
        </section>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
            <section v-if="event.donationsClosed" class="content-card grid gap-5" aria-labelledby="student-donations-closed-title">
                <p class="section-label">Donaties gesloten</p>
                <h2 id="student-donations-closed-title" class="text-2xl">Bedankt voor jullie steun!</h2>
                <p>{{ event.name }} is afgelopen. Doneren voor {{ student.name }} kan niet meer. Alle bijdragen gaan naar {{ event.foundation.name }}.</p>
                <ActionButton :href="links.donations" icon="trophy">Bekijk de eindstand</ActionButton>
            </section>
            <DonationForm v-else-if="links.donationStore" :endpoint="links.donationStore" :foundation="event.foundation" :limits="event.donation" :student-token="qr.studentToken" :fixed-student-id="qr.studentId" :student-name="student.name" :sabotages="qr.sabotages || []" />
            <section v-else class="content-card grid gap-5">
                <h2 class="text-2xl">Steun de actie van {{ student.name }}</h2>
                <p>Samen helpen we {{ event.foundation.name }} tijdens {{ event.name }}.</p>
                <ActionButton :href="qr.donateUrl" target="_blank" rel="noopener noreferrer">Doneer via het goede doel</ActionButton>
                <p class="text-sm leading-relaxed text-slate-600">Je betaalt rechtstreeks op de website van het goede doel. We ontvangen daarvan geen betaalbevestiging: deze donatie wordt niet automatisch aan de persoonlijke of algemene teller toegevoegd.</p>
            </section>
            <aside class="grid min-w-0 gap-4" aria-label="Persoonlijke tussenstand">
                <DonationCounter :fundraising="qr.personalFundraising" :challenges="[]" :endpoint="qr.personalDonationTotalUrl" :title="`Opgehaald door ${student.name}`" :show-next-challenge="false" :show-goal-status="!event.donationsClosed" />
                <p v-if="!event.donationsClosed" class="text-sm leading-relaxed text-slate-600">Bevestigde donaties via deze website tellen mee voor {{ student.name }} én voor het algemene totaal. Zo maken we samen het verschil.</p>
            </aside>
        </div>
    </div>
</template>
