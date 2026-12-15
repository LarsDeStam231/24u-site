<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import ActionButton from '../ui/ActionButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import { formatMoney } from '../../utils/format';

const props = defineProps({
    endpoint: { type: String, required: true },
    initialDonations: { type: Object, default: null },
    overlay: { type: Boolean, default: false },
});

const donations = ref(props.initialDonations || { data: [], current_page: 1, last_page: 1, total: 0 });
const loaded = ref(props.initialDonations !== null);
const refreshing = ref(false);
const error = ref('');
const copyStatus = ref('');
const latestDonation = computed(() => donations.value.data[0]);
let refreshInterval;
let disposed = false;

async function fetchPage(page) {
    const response = await fetch(`${props.endpoint}?page=${page}`, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
    });
    if (!response.ok) throw new Error('Donations unavailable');
    const result = await response.json();
    if (!Array.isArray(result.data)) throw new Error('Invalid donations');
    return result;
}

async function refresh(page = donations.value.current_page) {
    if (disposed || refreshing.value) return;
    refreshing.value = true;

    try {
        let result = await fetchPage(props.overlay ? 1 : page);
        if (!disposed && !props.overlay && result.current_page > result.last_page) {
            result = await fetchPage(result.last_page);
        }
        if (!disposed) {
            donations.value = result;
            loaded.value = true;
            error.value = '';
        }
    } catch {
        if (!disposed) error.value = 'De donaties zijn tijdelijk niet bereikbaar. Probeer het opnieuw.';
    } finally {
        refreshing.value = false;
    }
}

async function copyDonation(donation) {
    try {
        await navigator.clipboard.writeText(`${donation.name} doneert ${formatMoney(donation.amountCents)}${donation.message ? `\n${donation.message}` : ''}`);
        copyStatus.value = 'Gekopieerd voor je livestream.';
    } catch {
        copyStatus.value = 'Kopiëren is niet gelukt. Selecteer de tekst van de donatie en kopieer deze handmatig.';
    }
}

onMounted(() => {
    refresh();
    refreshInterval = window.setInterval(() => refresh(), 10_000);
});

onUnmounted(() => {
    disposed = true;
    window.clearInterval(refreshInterval);
});
</script>

<template>
    <div v-if="overlay" class="donation-overlay p-4">
        <article v-if="latestDonation && !error" class="donation-overlay-card grid w-full max-w-3xl gap-4 rounded-2xl border-l-8 border-rose-500 bg-slate-950/95 p-6 text-white" aria-live="polite">
            <p class="flex items-center gap-2 text-sm font-bold tracking-widest text-rose-300 uppercase"><AppIcon name="heart" />Bedankt voor je donatie!</p>
            <div class="flex flex-wrap items-baseline justify-between gap-4">
                <h1 class="min-w-0 text-3xl font-bold">{{ latestDonation.name }}</h1>
                <strong class="text-4xl tabular-nums text-rose-300">{{ formatMoney(latestDonation.amountCents) }}</strong>
            </div>
            <p v-if="latestDonation.message" class="text-xl leading-relaxed whitespace-pre-wrap">{{ latestDonation.message }}</p>
        </article>
    </div>
    <section v-else class="grid gap-5" aria-labelledby="public-donations-title" :aria-busy="refreshing">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div class="grid gap-1">
                <h2 id="public-donations-title" class="text-xl font-bold">Openbare donaties</h2>
                <p class="text-sm text-slate-600">Deze lijst wordt elke 10 seconden automatisch bijgewerkt.</p>
            </div>
            <ActionButton variant="outline" :disabled="refreshing" @click="refresh()">{{ refreshing ? 'Bijwerken…' : 'Vernieuwen' }}</ActionButton>
        </header>
        <p v-if="error" role="status" class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">{{ error }}<template v-if="donations.data.length"> Eerder geladen donaties staan hieronder.</template></p>
        <p v-if="copyStatus" role="status" class="rounded-lg border border-slate-200 bg-white p-3 text-sm">{{ copyStatus }}</p>
        <div v-if="donations.data.length" class="grid gap-4 md:grid-cols-2">
            <article v-for="donation in donations.data" :key="donation.id" class="public-donation-card content-card grid min-w-0 content-start gap-4 p-6">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <h3 class="min-w-0 text-lg font-bold">{{ donation.name }}</h3>
                    <strong class="shrink-0 rounded-lg bg-rose-50 px-3 py-2 text-lg tabular-nums text-rose-700">{{ formatMoney(donation.amountCents) }}</strong>
                </header>
                <p v-if="donation.message" class="text-sm leading-relaxed whitespace-pre-wrap text-slate-700">{{ donation.message }}</p>
                <button type="button" class="justify-self-start text-xs font-semibold text-slate-500 underline decoration-slate-300 underline-offset-4 hover:text-rose-700" :aria-label="`Kopieer donatie van ${donation.name} voor livestream`" @click="copyDonation(donation)">Kopieer voor livestream</button>
            </article>
        </div>
        <p v-else-if="loaded && !error" class="content-card rounded-xl border border-dashed border-slate-300 p-8 text-center text-slate-600">Nog geen openbare donaties. Na de eerste betaalde, niet-anonieme donatie verschijnt deze hier.</p>
        <p v-else-if="!error" role="status" class="text-sm text-slate-600">Donaties laden…</p>
        <nav v-if="donations.last_page > 1" class="flex flex-wrap items-center justify-between gap-3" aria-label="Openbare donatiepagina's">
            <ActionButton variant="outline" :disabled="refreshing || donations.current_page <= 1" @click="refresh(donations.current_page - 1)">Vorige</ActionButton>
            <span class="text-sm text-slate-600">Pagina {{ donations.current_page }} van {{ donations.last_page }}</span>
            <ActionButton variant="outline" :disabled="refreshing || donations.current_page >= donations.last_page" @click="refresh(donations.current_page + 1)">Volgende</ActionButton>
        </nav>
    </section>
</template>
