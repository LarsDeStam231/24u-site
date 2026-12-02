<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import ActionButton from '../ui/ActionButton.vue';
import StudentCard from '../ui/StudentCard.vue';

const props = defineProps({
    studentPage: { type: Object, required: true },
    themes: { type: Object, required: true },
    fundraising: { type: Object, required: true },
    endpoint: { type: String, required: true },
});
const emit = defineEmits(['saved']);
const bio = ref(props.studentPage.bio);
const theme = ref(props.studentPage.theme);
const busy = ref(false);
const message = ref('');
const error = ref('');
const errors = ref({});
const preview = computed(() => ({
    ...props.studentPage, bio: bio.value, theme: theme.value, raisedCents: props.fundraising.raisedCents,
}));

async function save() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    errors.value = {};
    message.value = '';

    try {
        const response = await axios.patch(props.endpoint, { theme: theme.value, bio: bio.value });
        bio.value = response.data.studentPage.bio;
        theme.value = response.data.studentPage.theme;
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
    <div class="student-page-editor grid items-start gap-5 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <section class="account-card grid min-w-0 gap-5" aria-labelledby="student-page-editor-title">
            <header class="grid gap-2">
                <p class="account-eyebrow">Jouw actie, jouw verhaal</p>
                <h2 id="student-page-editor-title" class="text-xl font-semibold">Pagina aanpassen</h2>
                <p class="account-muted">Geef je studentenpagina een eigen kleur en vertel waarom jij meedoet. Je kleur en bio verschijnen ook op de deelnemerspagina.</p>
            </header>
            <p v-if="message" role="status" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-950">{{ message }}</p>
            <p v-if="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-950">{{ error }}</p>
            <form class="grid gap-6" :aria-busy="busy" @submit.prevent="save">
                <fieldset class="grid gap-3" :disabled="busy" :aria-invalid="Boolean(errors.theme)" :aria-describedby="errors.theme ? 'student-theme-error' : undefined">
                    <legend class="mb-3 text-sm font-semibold">Kleur van je pagina</legend>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <label v-for="(option, key) in themes" :key="key" class="flex cursor-pointer items-center gap-2 rounded-lg border p-3 text-sm" :class="theme === key ? 'border-slate-600 bg-slate-50 ring-1 ring-slate-600' : 'border-slate-200'">
                            <input v-model="theme" type="radio" name="page-theme" :value="key" class="size-4 shrink-0 accent-slate-700" />
                            <span class="size-5 shrink-0 rounded-full" :style="{ backgroundColor: option.accent }" aria-hidden="true"></span>
                            {{ option.label }}
                        </label>
                    </div>
                    <p v-if="errors.theme" id="student-theme-error" role="alert" class="text-sm text-red-700">{{ errors.theme[0] }}</p>
                </fieldset>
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
        <aside class="grid min-w-0 gap-3" aria-labelledby="student-page-preview-title">
            <h2 id="student-page-preview-title" class="text-sm font-semibold text-slate-600">Voorbeeld van jouw deelnemerskaart</h2>
            <StudentCard :student="preview" :themes="themes" :goal-cents="fundraising.goalCents" :show-link="false" />
            <p class="account-muted">Je ziet je aanpassingen hier meteen. Klik op ‘Wijzigingen opslaan’ om ze openbaar te maken.</p>
        </aside>
    </div>
</template>
