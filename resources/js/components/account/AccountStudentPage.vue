<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import ActionButton from '../ui/ActionButton.vue';
import StudentCard from '../ui/StudentCard.vue';
import AppIcon from '../ui/AppIcon.vue';
import { isStudentColor, studentThemeStyle } from '../../utils/studentPage';

const props = defineProps({
    studentPage: { type: Object, required: true },
    themes: { type: Object, required: true },
    fundraising: { type: Object, required: true },
    endpoint: { type: String, required: true },
});
const emit = defineEmits(['saved']);
const bio = ref(props.studentPage.bio);
const theme = ref(props.studentPage.theme);
const customColor = ref(props.studentPage.customColor || props.themes[theme.value]?.accent || '#e11d48');
const useCustomColor = ref(Boolean(props.studentPage.customColor));
const minGoalCents = 50000;
const goalEuro = ref(((props.studentPage.goalCents ?? props.fundraising.goalCents) / 100).toFixed(2));
const colorChoice = computed({
    get: () => useCustomColor.value ? 'custom' : theme.value,
    set: value => {
        useCustomColor.value = value === 'custom';
        if (!useCustomColor.value) {
            theme.value = value;
            customColor.value = props.themes[value]?.accent || customColor.value;
        }
    },
});
const palette = computed(() => Object.entries(props.themes).map(([key, option]) => ({
    ...option, key, style: studentThemeStyle(key, props.themes),
})));
const selectedColorStyle = computed(() => studentThemeStyle(theme.value, props.themes, useCustomColor.value ? customColor.value : null));
const pickerColor = computed(() => isStudentColor(customColor.value) ? customColor.value : '#e11d48');
const goalCents = computed(() => {
    const value = String(goalEuro.value).trim().replace(',', '.');
    if (!/^\d+(?:\.\d{1,2})?$/.test(value)) return null;
    const [euros, cents = ''] = value.split('.');
    const amount = Number(euros) * 100 + Number(cents.padEnd(2, '0'));
    return Number.isSafeInteger(amount) && amount >= minGoalCents && amount <= 4294967295 ? amount : null;
});
const busy = ref(false);
const message = ref('');
const error = ref('');
const errors = ref({});
const preview = computed(() => ({
    ...props.studentPage, bio: bio.value, theme: theme.value,
    customColor: useCustomColor.value ? customColor.value : null,
    goalCents: goalCents.value ?? props.fundraising.goalCents,
    raisedCents: props.fundraising.raisedCents,
}));

function pickCustomColor(value) {
    customColor.value = value;
    useCustomColor.value = true;
}

async function save() {
    if (busy.value) return;
    error.value = '';
    errors.value = {};
    message.value = '';

    if (useCustomColor.value && !isStudentColor(customColor.value)) {
        errors.value.customColor = ['Vul een geldige kleurcode in, bijvoorbeeld #3b82f6.'];
    }
    if (goalCents.value === null) {
        errors.value.goalCents = ['Vul een streefbedrag in tussen € 500,00 en € 42.949.672,95, met maximaal twee decimalen.'];
    }
    if (Object.keys(errors.value).length) return;
    busy.value = true;

    try {
        const response = await axios.patch(props.endpoint, {
            theme: theme.value, bio: bio.value,
            customColor: useCustomColor.value ? customColor.value : null,
            goalCents: goalCents.value,
        });
        bio.value = response.data.studentPage.bio;
        theme.value = response.data.studentPage.theme;
        useCustomColor.value = Boolean(response.data.studentPage.customColor);
        customColor.value = response.data.studentPage.customColor || props.themes[theme.value]?.accent || '#e11d48';
        goalEuro.value = ((response.data.studentPage.goalCents ?? props.fundraising.goalCents) / 100).toFixed(2);
        message.value = response.data.message;
        emit('saved', response.data.studentPage);
    } catch (failure) {
        errors.value = failure.response?.data?.errors || {};
        if (!Object.keys(errors.value).length) {
            error.value = failure.response?.data?.message || 'Je pagina kon niet worden opgeslagen. Probeer het opnieuw.';
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="student-page-editor grid items-start gap-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
        <section class="account-card student-editor-card grid min-w-0 gap-6" aria-labelledby="student-page-editor-title">
            <header class="grid gap-2">
                <p class="account-eyebrow">Jouw actie, jouw verhaal</p>
                <h2 id="student-page-editor-title" class="text-xl font-semibold">Pagina aanpassen</h2>
                <p class="account-muted">Maak er echt jouw actie van. Kies je kleur, bepaal je doel en vertel jouw verhaal.</p>
            </header>
            <p v-if="message" role="status" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-950">{{ message }}</p>
            <p v-if="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-950">{{ error }}</p>
            <form class="grid gap-6" :aria-busy="busy" @submit.prevent="save">
                <fieldset class="grid min-w-0 gap-4" :disabled="busy" :aria-invalid="Boolean(errors.theme)" :aria-describedby="errors.theme ? 'student-palette-help student-theme-error' : 'student-palette-help'">
                    <legend class="mb-2 text-base font-semibold">Kies jouw kleur</legend>
                    <p id="student-palette-help" class="account-muted">{{ palette.length }} standaardkleuren om direct te kiezen. Of kies iedere andere tint met de kleurenkiezer of een HEX-code. Wat je hier kiest, zie je terug op jouw pagina.</p>
                    <div class="student-color-grid grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <label v-for="option in palette" :key="option.key" class="student-color-option student-themed" :class="{ 'student-color-option--selected': colorChoice === option.key }" :style="option.style">
                            <input v-model="colorChoice" type="radio" name="page-theme" :value="option.key" class="sr-only" :aria-label="`${option.label}, ${option.accent.toUpperCase()}`" />
                            <span class="student-color-swatch" aria-hidden="true">
                                <span v-if="colorChoice === option.key" class="student-color-check"><AppIcon name="check" /></span>
                            </span>
                            <span class="student-color-caption">
                                <span class="student-color-name">{{ option.label }}</span>
                                <span class="student-color-code">{{ option.accent.toUpperCase() }}</span>
                            </span>
                        </label>
                    </div>
                    <p v-if="errors.theme" id="student-theme-error" role="alert" class="text-sm text-red-700">{{ errors.theme[0] }}</p>
                    <div class="student-custom-color grid gap-4 rounded-xl border p-4" :class="{ 'student-custom-color--selected': useCustomColor }">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold">
                                <input v-model="colorChoice" type="radio" name="page-theme" value="custom" class="size-4 accent-slate-700" />
                                Eigen kleur
                            </label>
                            <span class="rounded-full bg-white px-2.5 py-1 text-[0.65rem] font-semibold tracking-wide text-slate-500 uppercase">Alle tinten mogelijk</span>
                        </div>
                        <p id="student-custom-color-help" class="account-muted">Jouw favoriete tint zit er niet bij? Klik op de kleurenkiezer of vul de exacte HEX-code in.</p>
                        <div class="flex flex-wrap items-end gap-3">
                            <label class="account-field grid gap-2" for="student-color-picker">
                                Kleurenkiezer
                                <input id="student-color-picker" type="color" :value="pickerColor" class="student-native-color" :disabled="busy" aria-describedby="student-custom-color-help" @input="pickCustomColor($event.target.value)" />
                            </label>
                            <label class="account-field grid min-w-0 flex-1 gap-2" for="student-custom-color">
                                HEX-kleurcode
                                <input id="student-custom-color" v-model="customColor" type="text" class="account-input font-mono" maxlength="7" :pattern="useCustomColor ? '#[0-9a-fA-F]{6}' : undefined" placeholder="#3b82f6" autocomplete="off" spellcheck="false" :required="useCustomColor" :disabled="busy" :aria-invalid="Boolean(errors.customColor)" :aria-describedby="errors.customColor ? 'student-custom-color-help student-custom-color-error' : 'student-custom-color-help'" @input="useCustomColor = true" />
                            </label>
                        </div>
                        <p v-if="errors.customColor" id="student-custom-color-error" role="alert" class="text-sm text-red-700">{{ errors.customColor[0] }}</p>
                    </div>
                </fieldset>
                <label class="account-field grid gap-2" for="student-goal">
                    Mijn streefbedrag in euro
                    <input id="student-goal" v-model="goalEuro" type="number" min="500" max="42949672.95" step="0.01" inputmode="decimal" class="account-input" required :disabled="busy" :aria-invalid="Boolean(errors.goalCents)" :aria-describedby="errors.goalCents ? 'student-goal-help student-goal-error' : 'student-goal-help'" />
                    <span id="student-goal-help" class="account-muted">Kies je eigen doel van minimaal € 500. Dit verandert alleen je streefbedrag, niet je opgehaalde donaties.</span>
                    <span v-if="errors.goalCents" id="student-goal-error" role="alert" class="text-sm text-red-700">{{ errors.goalCents[0] }}</span>
                </label>
                <label class="account-field grid gap-2" for="student-bio">
                    Over mij en mijn actie
                    <textarea id="student-bio" v-model="bio" rows="8" maxlength="1000" class="account-input resize-y" placeholder="Wie ben je? Waarom doe je mee en waarom vind je dit goede doel belangrijk?" :disabled="busy" :aria-invalid="Boolean(errors.bio)" aria-describedby="student-bio-help student-bio-count" />
                    <span id="student-bio-help" class="account-muted">Vertel je verhaal in je eigen woorden. Deze tekst is openbaar: deel geen privégegevens.</span>
                    <span id="student-bio-count" class="text-right text-xs text-slate-500">{{ Array.from(bio || '').length }} / 1.000 tekens</span>
                    <span v-if="errors.bio" role="alert" class="text-sm text-red-700">{{ errors.bio[0] }}</span>
                </label>
                <div class="flex flex-wrap gap-3">
                    <ActionButton type="submit" :disabled="busy">{{ busy ? 'Opslaan…' : 'Wijzigingen opslaan' }}</ActionButton>
                    <ActionButton v-if="studentPage.url" :href="studentPage.url" variant="outline">Bekijk mijn pagina</ActionButton>
                </div>
            </form>
        </section>
        <aside class="student-editor-preview grid min-w-0 gap-4 rounded-2xl border border-slate-200 p-4 sm:p-5" aria-labelledby="student-page-preview-title">
            <header class="flex items-start justify-between gap-3">
                <div class="grid gap-1">
                    <p class="account-eyebrow">Jouw pagina, jouw stijl</p>
                    <h2 id="student-page-preview-title" class="text-base font-semibold text-slate-800">Zo ziet jouw actie eruit</h2>
                </div>
                <span class="student-preview-live flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[0.65rem] font-semibold"><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>Live voorbeeld</span>
            </header>
            <StudentCard :student="preview" :themes="themes" :goal-cents="fundraising.goalCents" :show-link="false" />
            <div class="student-button-preview student-themed grid gap-3 rounded-xl border border-slate-200 bg-white p-4" :style="selectedColorStyle">
                <p class="text-xs font-semibold text-slate-500">Jouw donatieknop</p>
                <div class="student-button-sample flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-sm font-semibold"><AppIcon name="heart" />Steun mijn actie<AppIcon name="arrow" class="ml-auto" /></div>
                <p class="text-xs leading-relaxed text-slate-500">Exact jouw gekozen kleur. Alleen de tekstkleur past zich aan voor goede leesbaarheid.</p>
            </div>
            <p class="account-muted">Alles verandert direct mee in dit voorbeeld. Tevreden? Klik op ‘Wijzigingen opslaan’ om je kleur, verhaal en streefbedrag openbaar te maken.</p>
        </aside>
    </div>
</template>
