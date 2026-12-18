<script setup>
import PageHeading from '../components/layout/PageHeading.vue';
import { computed } from 'vue';
import DonationCard from '../components/home/DonationCard.vue';
import DonationForm from '../components/home/DonationForm.vue';
import DonationCounter from '../components/home/DonationCounter.vue';
import DonationsClosed from '../components/home/DonationsClosed.vue';
import StudentRanking from '../components/home/StudentRanking.vue';
import FoundationLogo from '../components/home/FoundationLogo.vue';
import ActionButton from '../components/ui/ActionButton.vue';
import AppIcon from '../components/ui/AppIcon.vue';
import { formatMoney } from '../utils/format';

const props = defineProps({
    event: { type: Object, required: true },
    page: { type: Object, required: true },
    links: { type: Object, required: true },
});

const results = {
    completed: { title: 'Bedankt voor je donatie!', text: amount => `Je betaling van ${amount} is ontvangen. Je donatie telt mee in de tussenstand; de kostenbijdrage niet.` },
    pending: { title: 'We wachten op je betaling', text: amount => `Je betaling van ${amount} is nog niet bevestigd. Zodra dat gebeurt, telt je donatie automatisch mee.` },
    refunded: { title: 'Je donatie is terugbetaald', text: amount => `De betaling van ${amount} is teruggestort en telt niet mee in de tussenstand.` },
};
const failedResult = {
    title: 'Je betaling is niet gelukt',
    text: () => props.event.donationsClosed
        ? 'Er is niets afgeschreven. De donatieactie is inmiddels afgelopen, dus opnieuw proberen kan niet meer.'
        : 'Er is niets afgeschreven. Je kunt het hieronder opnieuw proberen.',
};
const result = computed(() => {
    const donation = props.page.donationResult;
    if (!donation) return null;
    const { title, text } = results[donation.status] || failedResult;

    const totalAmountCents = donation.totalAmountCents ?? donation.amountCents;
    return {
        title, text: text(formatMoney(totalAmountCents)), amountCents: donation.amountCents,
        transactionFeeCents: donation.transactionFeeCents ?? 0, totalAmountCents,
    };
});
</script>

<template>
    <div class="donation-page">
        <PageHeading class="donation-page-heading" :page="page" :event="event" />
        <div class="page-container donation-layout grid items-start gap-6 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:gap-8">
            <div class="grid min-w-0 gap-5">
                <section v-if="result" class="content-card donation-result" role="status">
                    <h2>{{ result.title }}</h2>
                    <p>{{ result.text }}</p>
                    <dl class="mt-4 grid gap-2 text-sm">
                        <div class="flex items-baseline justify-between gap-3"><dt>Donatie</dt><dd>{{ formatMoney(result.amountCents) }}</dd></div>
                        <div class="flex items-baseline justify-between gap-3"><dt>Vrijwillige kostenbijdrage</dt><dd>{{ formatMoney(result.transactionFeeCents) }}</dd></div>
                        <div class="flex items-baseline justify-between gap-3 border-t border-slate-200 pt-2 font-semibold"><dt>Totaalbedrag</dt><dd>{{ formatMoney(result.totalAmountCents) }}</dd></div>
                    </dl>
                </section>
                <DonationsClosed v-if="event.donationsClosed" :event="event" :links="links" />
                <DonationForm v-else-if="links.donationStore" :endpoint="links.donationStore" :foundation="event.foundation" :limits="event.donation" :students="page.students || []" :sabotages="page.sabotages || []" />
                <DonationCard v-else :foundation="event.foundation" />
                <section v-if="!event.donationsClosed && !links.donationStore" class="donation-impact" aria-labelledby="donation-impact-title">
                    <span class="donation-impact-icon"><AppIcon name="heart" /></span>
                    <div class="grid gap-3">
                        <p class="section-label">Daar doen we het voor</p>
                        <h2 id="donation-impact-title">Een klein gebaar.<br>Een groot verschil.</h2>
                        <p>{{ event.foundation.description }} Met jouw bijdrage helpen we bijzondere momenten mogelijk te maken.</p>
                        <div class="donation-impact-notes flex flex-wrap gap-x-5 gap-y-2">
                            <span><AppIcon name="check" />Iedere bijdrage telt</span>
                            <span><AppIcon name="users" />Samen voor Drenthe</span>
                        </div>
                    </div>
                </section>
            </div>
            <aside class="donation-sidebar grid min-w-0 gap-5" aria-label="Het goede doel en de tussenstand">
                <DonationCounter :fundraising="event.fundraising" :challenges="event.challenges" :endpoint="links.donationTotal" />
                <StudentRanking v-if="links.studentRanking" :endpoint="links.studentRanking" :students="page.studentRanking || []" />
                <ActionButton v-if="links['donation-wall']" :href="links['donation-wall']" variant="outline" arrow>Bekijk alle openbare donaties</ActionButton>
                <section class="content-card prose-card donation-foundation">
                    <div class="donation-foundation-heading flex items-center gap-4">
                        <FoundationLogo :foundation="event.foundation" :image="event.images.foundation" />
                        <div class="grid min-w-0 gap-1">
                            <p class="section-label">Samen voor het goede doel</p>
                            <h2>Voor {{ event.foundation.name }}</h2>
                        </div>
                    </div>
                    <p>{{ event.foundation.description }}</p>
                    <ActionButton :href="links.about" variant="outline" arrow>Meer over het goede doel</ActionButton>
                </section>
            </aside>
        </div>
    </div>
</template>
