<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import StudentRanking from './StudentRanking.vue';
import StudentCard from '../ui/StudentCard.vue';
import ActionButton from '../ui/ActionButton.vue';
import AppIcon from '../ui/AppIcon.vue';

const props = defineProps({
    students: { type: Array, required: true },
    ranking: { type: Array, required: true },
    themes: { type: Object, required: true },
    goalCents: { type: Number, required: true },
    endpoint: { type: String, required: true },
    rankingEndpoint: { type: String, required: true },
    donationsClosed: { type: Boolean, default: false },
});

const students = ref(props.students);
const search = ref('');
const sort = ref('name');
const error = ref('');
const refreshing = ref(false);
let refreshInterval;
let disposed = false;

function searchableName(value) {
    return value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('nl-NL');
}

const visibleStudents = computed(() => {
    const query = searchableName(search.value.trim());

    return students.value.filter(student => searchableName(student.name).includes(query))
        .sort((first, second) => (sort.value === 'raised' ? second.raisedCents - first.raisedCents : 0)
            || first.name.localeCompare(second.name, 'nl-NL', { sensitivity: 'base' }) || first.id - second.id);
});

async function refresh() {
    if (disposed || refreshing.value) return;
    refreshing.value = true;

    try {
        const response = await fetch(props.endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) throw new Error('Students unavailable');
        const result = await response.json();
        if (!Array.isArray(result.students)) throw new Error('Invalid students');
        if (!disposed) {
            students.value = result.students;
            error.value = '';
        }
    } catch {
        if (!disposed) error.value = 'Het deelnemersoverzicht kon niet worden bijgewerkt. Je ziet de laatst bekende gegevens.';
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
    <section id="deelnemers" class="students-section grid gap-6 py-6 lg:gap-8 lg:py-10" aria-label="Studenten en tussenstand">
        <StudentRanking :endpoint="rankingEndpoint" :students="ranking" :final="donationsClosed" />
        <div class="grid gap-5">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="grid gap-1">
                    <h2 class="text-xl font-bold">Alle studenten</h2>
                    <p class="text-sm text-slate-500" role="status">{{ visibleStudents.length }} van {{ students.length }} studenten</p>
                </div>
                <div class="grid w-full gap-3 sm:w-auto sm:grid-cols-[minmax(14rem,1fr)_auto]">
                    <label class="account-field grid gap-2" for="participant-search">
                        Zoek een student
                        <span class="relative">
                            <AppIcon name="users" class="pointer-events-none absolute top-3 left-3 size-4 text-slate-400" />
                            <input id="participant-search" v-model="search" type="search" class="account-input pl-10!" placeholder="Zoek op naam…" autocomplete="off" />
                        </span>
                    </label>
                    <label class="account-field grid gap-2" for="participant-sort">
                        Sorteren op
                        <select id="participant-sort" v-model="sort" class="account-input">
                            <option value="name">Naam A–Z</option>
                            <option value="raised">Hoogste bedrag</option>
                        </select>
                    </label>
                </div>
            </div>
            <div v-if="error" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4">
                <p role="status" class="text-sm text-amber-950">{{ error }}</p>
                <ActionButton variant="outline" :disabled="refreshing" @click="refresh">Opnieuw proberen</ActionButton>
            </div>
            <div v-if="visibleStudents.length" class="students-grid grid items-stretch gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <StudentCard v-for="student in visibleStudents" :key="student.id" :student="student" :themes="themes" :goal-cents="goalCents" :donations-closed="donationsClosed" />
            </div>
            <div v-else class="account-empty-state">
                <AppIcon name="users" class="size-8" />
                <p v-if="!students.length">De eerste studenten verschijnen hier zodra hun deelname is goedgekeurd.</p>
                <template v-else>
                    <p>Geen studenten gevonden voor ‘{{ search }}’.</p>
                    <ActionButton variant="outline" @click="search = ''">Zoekopdracht wissen</ActionButton>
                </template>
            </div>
        </div>
    </section>
</template>
