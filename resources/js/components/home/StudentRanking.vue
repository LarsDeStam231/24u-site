<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import ActionButton from '../ui/ActionButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import { formatMoney } from '../../utils/format';

const props = defineProps({
    endpoint: { type: String, required: true },
    students: { type: Array, default: null },
    fullRanking: { type: Boolean, default: false },
    final: { type: Boolean, default: false },
});

const students = ref(props.students || []);
const loaded = ref(props.students !== null);
const refreshing = ref(false);
const error = ref('');
const heading = computed(() => {
    if (props.fullRanking) return 'Ranglijst studenten';

    return props.final ? 'Zij haalden het meeste op' : 'Wie haalt het meeste op?';
});
const headingId = computed(() => props.fullRanking ? 'account-student-ranking-title' : 'student-ranking-title');
let refreshInterval;
let disposed = false;

async function refresh() {
    if (disposed || refreshing.value) return;
    refreshing.value = true;

    try {
        const response = await fetch(props.endpoint, {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('Ranking unavailable');
        const result = await response.json();
        if (!Array.isArray(result.students)) throw new Error('Invalid ranking');
        if (!disposed) {
            students.value = result.students;
            loaded.value = true;
            error.value = '';
        }
    } catch {
        if (!disposed) error.value = 'De ranglijst is tijdelijk niet bereikbaar. Probeer het opnieuw.';
    } finally {
        refreshing.value = false;
    }
}

onMounted(() => {
    refresh();
    refreshInterval = window.setInterval(refresh, 10_000);
});

onUnmounted(() => {
    disposed = true;
    window.clearInterval(refreshInterval);
});
</script>

<template>
    <section class="content-card student-ranking gap-4 border border-slate-200" :aria-labelledby="headingId">
        <header class="student-ranking-heading flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="section-label">{{ fullRanking ? 'Studentenwedstrijd' : 'Top 5 studenten' }}</p>
                <h2 :id="headingId">{{ heading }}</h2>
            </div>
            <span class="student-ranking-symbol flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600"><AppIcon name="trophy" class="size-6" /></span>
        </header>
        <p class="student-ranking-description text-sm leading-relaxed text-slate-600">{{ fullRanking ? 'De volledige tussenstand voor de organisatie, inclusief studenten die nog geen donaties hebben ontvangen.' : final ? 'De uitslag van onze studentenwedstrijd. Bedankt voor jullie inzet!' : 'Samen in actie. Dit zijn de koplopers van onze studentenwedstrijd.' }}</p>
        <ol v-if="students.length" class="student-ranking-list grid gap-2" aria-label="Studenten op volgorde van opgehaald bedrag">
            <li v-for="student in students" :key="student.id" class="flex flex-wrap items-center gap-3 rounded-lg border p-3" :class="student.rank === 1 ? 'border-amber-200 bg-amber-50/60' : 'border-slate-100 bg-slate-50'">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold" :class="student.rank === 1 ? 'bg-amber-200 text-amber-950' : 'bg-white text-slate-500'" :aria-label="`Plaats ${student.rank}`">{{ student.rank }}</span>
                <span class="min-w-0 flex-1 break-words font-semibold text-slate-950">{{ student.name }}</span>
                <strong class="ml-auto shrink-0 text-sm tabular-nums text-slate-950">{{ formatMoney(student.raisedCents) }}</strong>
            </li>
        </ol>
        <div v-else-if="loaded" class="student-ranking-empty flex items-center gap-3 rounded-lg border border-dashed border-slate-200 p-4">
            <AppIcon name="users" class="shrink-0 text-slate-400" />
            <div class="grid gap-1">
                <h3 class="text-sm font-semibold text-slate-800">{{ fullRanking ? 'Nog geen deelnemers' : 'De eerste plek is nog vrij' }}</h3>
                <p class="text-xs leading-relaxed text-slate-500">{{ fullRanking ? 'Er zijn nog geen goedgekeurde studenten met een ingevulde naam.' : 'Na de eerste bevestigde studentendonatie verschijnt hier de top 5.' }}</p>
            </div>
        </div>
        <p v-else-if="!error" role="status" class="text-sm text-slate-600">Ranglijst laden…</p>
        <p v-if="error" role="status" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">{{ error }}</p>
        <div class="student-ranking-footer flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
            <p class="min-w-0 flex-1 text-xs leading-relaxed text-slate-500">Alleen bevestigde donaties. Gelijk bedrag? Gedeelde plaats.</p>
            <ActionButton variant="outline" class="student-ranking-refresh" :disabled="refreshing" @click="refresh">{{ refreshing ? 'Bijwerken…' : 'Vernieuwen' }}</ActionButton>
        </div>
    </section>
</template>
