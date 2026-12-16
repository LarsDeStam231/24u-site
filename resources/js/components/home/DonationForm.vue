<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import ActionButton from '../ui/ActionButton.vue';
import AppIcon from '../ui/AppIcon.vue';
import { formatMoney } from '../../utils/format';

const props = defineProps({
    endpoint: { type: String, required: true },
    foundation: { type: Object, required: true },
    limits: { type: Object, required: true },
    studentToken: { type: String, default: null },
    fixedStudentId: { type: Number, default: null },
    studentName: { type: String, default: null },
    students: { type: Array, default: () => [] },
    sabotages: { type: Array, default: () => [] },
});

const presets = [500, 1000, 2500, 5000];
const presetCents = ref(1000);
const customAmount = ref('');
const name = ref('');
const email = ref('');
const message = ref('');
const anonymous = ref(false);
const coverTransactionCosts = ref(true);
const studentId = ref('');
const sabotageKey = ref('');
const busy = ref(false);
const errors = ref({});
const error = ref('');
const inputClass = 'w-full rounded-lg border border-slate-200 bg-white p-3 text-sm font-normal text-slate-950 placeholder:text-slate-400 focus:border-rose-400 focus:outline-none focus:ring-4 focus:ring-rose-100/70';

const amountCents = computed(() => {
    const value = String(customAmount.value).trim().replace(',', '.');
    if (value === '') return presetCents.value;
    if (!/^\d+(?:\.\d{1,2})?$/.test(value)) return null;
    const [euros, cents = ''] = value.split('.');
    const amount = Number(euros) * 100 + Number(cents.padEnd(2, '0'));
    return Number.isSafeInteger(amount) ? amount : null;
});
const selectedSabotage = computed(() => props.sabotages.find(sabotage => sabotage.key === sabotageKey.value) || null);
const minimumCents = computed(() => Math.max(props.limits.minCents, selectedSabotage.value?.minCents ?? 0));
const validAmount = computed(() => Number.isInteger(amountCents.value)
    && amountCents.value >= minimumCents.value && amountCents.value <= props.limits.maxCents);
const transactionFeeCents = computed(() => coverTransactionCosts.value ? (props.limits.transactionFeeCents ?? 0) : 0);
const totalAmountCents = computed(() => amountCents.value + transactionFeeCents.value);
const sponsoredStudentName = computed(() => props.studentName
    || props.students.find(student => student.id === studentId.value)?.name);

function chooseSabotage(sabotage) {
    sabotageKey.value = sabotage?.key ?? '';
    if (sabotage && Number.isInteger(amountCents.value) && amountCents.value < sabotage.minCents) {
        customAmount.value = (sabotage.minCents / 100).toFixed(2).replace('.', ',').replace(',00', '');
    }
}

function choosePreset(cents) {
    presetCents.value = cents;
    customAmount.value = '';
}

async function donate() {
    if (busy.value || !validAmount.value) return;
    busy.value = true;
    errors.value = {};
    error.value = '';

    try {
        const response = await axios.post(props.endpoint, {
            amountCents: amountCents.value, name: name.value, email: email.value,
            message: message.value,
            anonymous: anonymous.value,
            coverTransactionCosts: coverTransactionCosts.value,
            sabotage: sabotageKey.value || null,
            ...(props.studentToken ? { student: props.studentToken } : { studentId: props.fixedStudentId || studentId.value || null }),
        });
        window.location.assign(response.data.checkoutUrl);
    } catch (failure) {
        errors.value = failure.response?.data?.errors || {};
        if (!Object.keys(errors.value).length) {
            error.value = failure.response?.status === 429
                ? 'Je hebt te vaak geprobeerd te doneren. Wacht een minuut en probeer het opnieuw.'
                : failure.response?.data?.message || 'De betaling kon niet worden gestart. Probeer het opnieuw.';
        }
        busy.value = false;
    }
}
</script>

<template>
    <section id="doneren" class="content-card donation-card donation-form" aria-labelledby="donation-title">
        <header class="donation-form-heading flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="section-label">Jouw donatie</p>
                <h2 id="donation-title">{{ sponsoredStudentName ? `Steun de actie van ${sponsoredStudentName}` : 'Help wensen mogelijk maken!' }}</h2>
            </div>
            <span class="donation-form-icon flex size-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-500"><AppIcon name="heart" /></span>
        </header>
        <p class="card-introduction">Jouw donatie helpt {{ foundation.name }} om bijzondere wensen waar te maken. Ieder bedrag maakt verschil.</p>
        <form class="grid gap-6" :aria-busy="busy" @submit.prevent="donate">
            <fieldset class="donation-amount-section grid min-w-0 gap-3">
                <legend class="donation-section-title font-bold">Kies een bedrag</legend>
                <div class="donation-presets">
                    <button v-for="cents in presets" :key="cents" type="button" class="donation-preset" :aria-pressed="String(customAmount).trim() === '' && presetCents === cents" :disabled="busy" @click="choosePreset(cents)">{{ formatMoney(cents) }}</button>
                </div>
                <label class="grid gap-2 font-bold" for="donation-amount">
                    Of vul zelf een bedrag in (€)
                    <span class="donation-amount-input relative block">
                        <span class="donation-currency pointer-events-none absolute inset-y-0 left-4 flex items-center text-slate-400" aria-hidden="true">€</span>
                        <input id="donation-amount" v-model="customAmount" name="amount" type="text" inputmode="decimal" autocomplete="off" placeholder="Bijvoorbeeld 15" :disabled="busy" :aria-invalid="Boolean(errors.amountCents) || !validAmount" aria-describedby="donation-amount-help" :class="[inputClass, 'pl-10']" />
                    </span>
                </label>
                <p id="donation-amount-help" class="donation-note" :class="{ 'form-error': errors.amountCents || !validAmount }" :role="errors.amountCents || !validAmount ? 'alert' : undefined">
                    {{ errors.amountCents?.[0] || `Je kunt tussen ${formatMoney(minimumCents)} en ${formatMoney(limits.maxCents)} doneren, exclusief de vrijwillige kostenbijdrage.` }}
                </p>
            </fieldset>
            <fieldset v-if="sabotages.length" class="donation-sabotage-section grid min-w-0 gap-3" aria-describedby="donation-sabotage-help">
                <legend class="donation-section-title flex w-full flex-wrap items-center justify-between gap-2 font-bold">
                    <span>Saboteer de Harpy Express</span>
                    <span class="donation-optional">Optioneel</span>
                </legend>
                <p id="donation-sabotage-help" class="donation-note">Er zit een moordenaar aan boord. Maak het de passagiers in Minecraft extra moeilijk: na je betaling gebeurt je sabotage direct in de game.</p>
                <div class="grid gap-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 bg-white p-3 text-sm" :class="{ 'border-rose-400 ring-4 ring-rose-100/70': !sabotageKey }" for="donation-sabotage-none">
                        <input id="donation-sabotage-none" type="radio" name="sabotage" value="" class="mt-1 accent-rose-600" :checked="!sabotageKey" :disabled="busy" @change="chooseSabotage(null)" />
                        <span class="font-semibold">Geen sabotage</span>
                    </label>
                    <label v-for="sabotage in sabotages" :key="sabotage.key" class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 bg-white p-3 text-sm" :class="{ 'border-rose-400 ring-4 ring-rose-100/70': sabotageKey === sabotage.key }" :for="`donation-sabotage-${sabotage.key}`">
                        <input :id="`donation-sabotage-${sabotage.key}`" type="radio" name="sabotage" :value="sabotage.key" class="mt-1 accent-rose-600" :checked="sabotageKey === sabotage.key" :disabled="busy" @change="chooseSabotage(sabotage)" />
                        <span class="grid min-w-0 flex-1 gap-1">
                            <span class="flex flex-wrap items-baseline justify-between gap-2 font-semibold"><span>{{ sabotage.name }}</span><span class="text-rose-600">vanaf {{ formatMoney(sabotage.minCents) }}</span></span>
                            <span class="font-normal text-slate-600">{{ sabotage.description }}</span>
                        </span>
                    </label>
                </div>
                <p v-if="errors.sabotage" role="alert" class="form-error">{{ errors.sabotage[0] }}</p>
            </fieldset>
            <div v-if="!studentToken && !fixedStudentId" class="donation-recipient grid gap-2">
                <label class="grid gap-2 font-bold" for="donation-student">
                    <span class="flex flex-wrap items-center justify-between gap-2">
                        <span>Welke student wil je sponsoren?</span>
                        <span class="donation-optional">Optioneel</span>
                    </span>
                    <select id="donation-student" v-model="studentId" name="studentId" :disabled="busy || !students.length" :aria-invalid="Boolean(errors.studentId)" aria-describedby="donation-student-help" :class="inputClass">
                        <option value="">Geen specifieke student</option>
                        <option v-for="student in students" :key="student.id" :value="student.id">{{ student.name }}</option>
                    </select>
                </label>
                <p id="donation-student-help" class="donation-note">Je donatie telt altijd mee voor het algemene totaal. Kies je een student, dan telt deze ook mee voor die student.</p>
                <p v-if="errors.studentId" role="alert" class="form-error">{{ errors.studentId[0] }}</p>
            </div>
            <fieldset class="donation-details-section grid min-w-0 gap-3">
                <legend class="donation-section-title font-bold">Jouw gegevens</legend>
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    <label class="grid min-w-0 gap-2 font-bold" for="donation-name">
                        Naam
                        <input id="donation-name" v-model="name" name="name" type="text" required maxlength="255" autocomplete="name" placeholder="Voor- en achternaam" :disabled="busy" :aria-invalid="Boolean(errors.name)" :class="inputClass" />
                        <span v-if="errors.name" role="alert" class="form-error font-normal">{{ errors.name[0] }}</span>
                    </label>
                    <label class="grid min-w-0 gap-2 font-bold" for="donation-email">
                        E-mailadres
                        <input id="donation-email" v-model="email" name="email" type="email" required maxlength="255" autocomplete="email" placeholder="jij@voorbeeld.nl" :disabled="busy" :aria-invalid="Boolean(errors.email)" :class="inputClass" />
                        <span v-if="errors.email" role="alert" class="form-error font-normal">{{ errors.email[0] }}</span>
                    </label>
                </div>
            </fieldset>
            <div class="grid gap-2">
                <label class="grid gap-2 font-bold" for="donation-message">
                    <span class="flex flex-wrap items-center justify-between gap-2">
                        <span>Bericht voor de actie</span>
                        <span class="donation-optional">Optioneel</span>
                    </span>
                    <textarea id="donation-message" v-model="message" name="message" rows="4" maxlength="500" placeholder="Een aanmoediging, bedankje of groet…" :disabled="busy" :aria-invalid="Boolean(errors.message)" :aria-describedby="errors.message ? 'donation-message-help donation-message-error' : 'donation-message-help'" :class="[inputClass, 'resize-y']"></textarea>
                </label>
                <div class="flex flex-wrap justify-between gap-2">
                    <p id="donation-message-help" class="donation-note min-w-0 flex-1">Bij een openbare donatie verschijnen je naam, bedrag en bericht na betaling op de site en kunnen ze in de livestream worden getoond. Deel geen privégegevens in je bericht.</p>
                    <span class="donation-note shrink-0 tabular-nums">{{ message.length }}/500</span>
                </div>
                <p v-if="errors.message" id="donation-message-error" role="alert" class="form-error">{{ errors.message[0] }}</p>
            </div>
            <div class="grid gap-2">
                <label class="donation-anonymous flex items-center gap-3" for="donation-anonymous">
                    <input id="donation-anonymous" v-model="anonymous" name="anonymous" type="checkbox" :disabled="busy" />
                    Anoniem doneren: houd mijn donatie en bericht privé
                </label>
                <p class="donation-note">{{ anonymous ? 'Je naam, bedrag en bericht verschijnen niet op de openbare donatiepagina of in de livestream-overlay. De organisatie kan je donatie wel inzien.' : 'Je e-mailadres en betaalgegevens blijven privé. Alleen je naam, donatiebedrag en eventuele bericht worden openbaar.' }}</p>
            </div>
            <p v-if="errors.student || error" role="alert" class="rounded border border-red-300 bg-red-50 p-4 text-red-950">{{ errors.student?.[0] || error }}</p>
            <div class="donation-checkout grid gap-3 rounded-xl border border-slate-100 bg-slate-50 p-4">
                <div v-if="limits.transactionFeeCents" class="grid gap-2">
                    <label class="flex cursor-pointer items-start gap-3 text-sm font-semibold" for="donation-cover-transaction-costs">
                        <input id="donation-cover-transaction-costs" v-model="coverTransactionCosts" name="coverTransactionCosts" type="checkbox" class="mt-1 size-4 shrink-0 accent-rose-600" :disabled="busy" :aria-invalid="Boolean(errors.coverTransactionCosts)" :aria-describedby="errors.coverTransactionCosts ? 'donation-fee-help donation-fee-error' : 'donation-fee-help'" />
                        Ik betaal {{ formatMoney(limits.transactionFeeCents) }} extra voor de iDEAL-kosten.
                    </label>
                    <p id="donation-fee-help" class="donation-note">Deze bijdrage is vrijwillig. Zet het vinkje uit om alleen je gekozen donatiebedrag te betalen.</p>
                    <p v-if="errors.coverTransactionCosts" id="donation-fee-error" role="alert" class="form-error">{{ errors.coverTransactionCosts[0] }}</p>
                </div>
                <dl class="grid gap-2 text-sm" aria-live="polite" aria-atomic="true">
                    <div class="flex items-baseline justify-between gap-3"><dt>Donatie</dt><dd>{{ validAmount ? formatMoney(amountCents) : '—' }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt>Vrijwillige kostenbijdrage</dt><dd>{{ formatMoney(transactionFeeCents) }}</dd></div>
                    <div class="donation-checkout-total flex items-baseline justify-between gap-3 border-t border-slate-200 pt-3">
                        <dt>Totaal te betalen</dt>
                        <dd class="font-bold">{{ validAmount ? formatMoney(totalAmountCents) : '—' }}</dd>
                    </div>
                </dl>
                <ActionButton type="submit" icon="heart" class="donation-submit" :disabled="busy || !validAmount">{{ busy ? 'Betaling starten…' : `Betaal ${validAmount ? formatMoney(totalAmountCents) : ''}`.trim() }}</ActionButton>
                <p class="donation-security"><AppIcon name="shield" />Veilig betalen via Mollie. Je bankgegevens blijven privé.</p>
            </div>
        </form>
        <p class="donation-note">Na je betaling telt je donatie automatisch mee in de tussenstand.</p>
    </section>
</template>
