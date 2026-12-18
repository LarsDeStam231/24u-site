<script setup>
import { computed } from 'vue';
import ActionButton from './ActionButton.vue';
import { formatMoney } from '../../utils/format';
import { studentThemeStyle } from '../../utils/studentPage';

const props = defineProps({
    student: { type: Object, required: true },
    themes: { type: Object, required: true },
    goalCents: { type: Number, required: true },
    showLink: { type: Boolean, default: true },
    donationsClosed: { type: Boolean, default: false },
});

const themeStyle = computed(() => studentThemeStyle(props.student.theme, props.themes, props.student.customColor));
const initials = computed(() => (props.student.name || 'Student').trim().split(/\s+/).slice(0, 2)
    .map(part => Array.from(part)[0]).join('').toLocaleUpperCase('nl-NL'));
const raisedCents = computed(() => props.student.raisedCents || 0);
const personalGoalCents = computed(() => props.student.goalCents ?? props.goalCents);
const progress = computed(() => Math.min(100, Math.max(0, raisedCents.value / Math.max(1, personalGoalCents.value) * 100)));
</script>

<template>
    <article class="student-card student-themed grid min-w-0 content-start gap-5 rounded-2xl bg-white p-5 shadow-sm" :style="themeStyle">
        <header class="flex items-center gap-3">
            <span class="student-avatar flex size-14 shrink-0 items-center justify-center rounded-2xl text-lg font-bold" aria-hidden="true">{{ initials }}</span>
            <div class="grid min-w-0 gap-1">
                <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Student in actie</p>
                <h3 class="text-lg font-bold text-slate-950">{{ student.name || 'Jouw naam' }}</h3>
            </div>
        </header>
        <p class="student-card-bio line-clamp-3 min-h-[4.5em] text-sm leading-relaxed whitespace-pre-line text-slate-600">{{ student.bio || (donationsClosed ? 'Ik deed mee voor het goede doel. Bedankt voor alle steun!' : 'Ik doe mee voor het goede doel. Help jij mee om samen het verschil te maken?') }}</p>
        <div class="grid gap-2">
            <p class="flex flex-wrap items-baseline justify-between gap-2 text-sm text-slate-500">
                <strong class="text-lg font-bold text-slate-950">{{ formatMoney(raisedCents) }}</strong>
                <span>van {{ formatMoney(personalGoalCents) }}</span>
            </p>
            <div class="student-progress-track h-2.5 overflow-hidden rounded-full" role="progressbar" :aria-label="`Donatiedoel van ${student.name || 'de student'}`" :aria-valuenow="Number(progress.toFixed(2))" aria-valuemin="0" aria-valuemax="100" :aria-valuetext="`${formatMoney(raisedCents)} van ${formatMoney(personalGoalCents)}`">
                <span class="block h-full rounded-full" :style="{ width: `${progress}%` }"></span>
            </div>
        </div>
        <ActionButton v-if="showLink && student.url" :href="student.url" variant="outline" arrow :aria-label="donationsClosed ? `Bekijk de actie van ${student.name}` : `Bekijk en steun de actie van ${student.name}`">{{ donationsClosed ? 'Bekijk mijn actie' : 'Bekijk en steun mijn actie' }}</ActionButton>
    </article>
</template>
