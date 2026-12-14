<script setup>
import PageHeading from '../components/layout/PageHeading.vue';
import PublicDonationFeed from '../components/home/PublicDonationFeed.vue';
import ActionButton from '../components/ui/ActionButton.vue';
import AppIcon from '../components/ui/AppIcon.vue';

defineProps({
    event: { type: Object, required: true },
    page: { type: Object, required: true },
    links: { type: Object, required: true },
});
</script>

<template>
    <div class="donation-page">
        <PageHeading class="donation-page-heading" :page="page" :event="event" />
        <div class="page-container grid gap-6 py-8 pb-16">
            <section class="content-card flex flex-col gap-5 p-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="grid min-w-0 max-w-2xl gap-2">
                    <p class="section-label flex items-center gap-2"><AppIcon name="heart" />Bedankt voor jullie steun</p>
                    <h2 class="text-2xl">Elke donatie maakt verschil.</h2>
                    <p class="text-sm leading-relaxed text-slate-600">Hier zie je alleen betaalde, openbare donaties, de nieuwste bovenaan. Anonieme donaties blijven privé en tellen wel mee in de tussenstand. Vrijwillige kostenbijdragen staan niet bij het bedrag.</p>
                </div>
                <ActionButton :href="links.donations" icon="heart" class="shrink-0">Doneer ook</ActionButton>
            </section>

            <PublicDonationFeed :endpoint="links.publicDonationFeed" :initial-donations="page.publicDonations" />

            <details class="content-card block p-6">
                <summary class="cursor-pointer font-bold">Donaties gebruiken in je livestream</summary>
                <div class="grid gap-4 pt-4 text-sm leading-relaxed text-slate-600">
                    <p>Gebruik ‘Kopieer voor livestream’ bij een donatie om de naam, het bedrag en het bericht als tekst over te nemen.</p>
                    <p>Automatisch in beeld? Voeg onderstaande link in OBS toe als <strong>Browserbron</strong>, bijvoorbeeld met breedte 900 en hoogte 500. De transparante overlay toont de nieuwste openbare donatie en controleert elke 10 seconden op updates. Zonder donaties blijft de overlay leeg.</p>
                    <label class="grid gap-2 font-semibold text-slate-950" for="donation-overlay-url">
                        Link voor je browserbron
                        <input id="donation-overlay-url" type="url" readonly :value="links.donationOverlay" class="w-full rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm font-normal" @focus="$event.target.select()" />
                    </label>
                    <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-950">Let op: donorberichten worden niet vooraf gecontroleerd. De automatische overlay toont ze direct. Wil je eerst controleren wat je uitzendt? Gebruik dan de kopieerknoppen in plaats van de overlay.</p>
                    <ActionButton :href="links.donationOverlay" variant="outline" target="_blank" rel="noopener noreferrer" class="justify-self-start">Open de overlay</ActionButton>
                </div>
            </details>
        </div>
    </div>
</template>
