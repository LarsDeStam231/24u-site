import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import { compileScript, compileTemplate, parse } from '@vue/compiler-sfc';
import { createRenderer, createSSRApp, h, nextTick, reactive } from 'vue';
import { renderToString } from 'vue/server-renderer';
import axios from 'axios';

const modules = new Map();
const cleanups = new WeakMap();

function after(t, cleanup) {
    if (!cleanups.has(t)) {
        const callbacks = [];
        cleanups.set(t, callbacks);
        t.after(() => { while (callbacks.length) callbacks.pop()(); });
    }
    cleanups.get(t).push(cleanup);
}

async function loadComponent(relativePath) {
    const filename = new URL(`../../resources/js/${relativePath}`, import.meta.url);
    return (await import(await compileComponent(filename))).default;
}

async function compileComponent(filename) {
    if (modules.has(filename.href)) return modules.get(filename.href);

    const { descriptor } = parse(await readFile(filename, 'utf8'));
    // The test renderer supports VNodes, not the raw HTML used by static hoisting.
    const templateOptions = { compilerOptions: { hoistStatic: false } };
    let code;
    if (descriptor.script || descriptor.scriptSetup) {
        code = compileScript(descriptor, { id: filename.pathname, inlineTemplate: true, templateOptions }).content;
    } else {
        const compiled = compileTemplate({ source: descriptor.template.content, filename: filename.pathname, id: filename.pathname, ...templateOptions });
        assert.deepEqual(compiled.errors, []);
        code = `${compiled.code}\nexport default { render };`;
    }

    for (const match of [...code.matchAll(/from (['"])([^'"]+)\1/g)]) {
        const specifier = match[2];
        let resolved;
        if (specifier.startsWith('.')) {
            const dependency = new URL(specifier.endsWith('.vue') ? specifier : `${specifier}.js`, filename);
            resolved = specifier.endsWith('.vue') ? await compileComponent(dependency) : dependency.href;
        } else {
            resolved = import.meta.resolve(specifier);
        }
        code = code.replace(match[0], `from ${JSON.stringify(resolved)}`);
    }

    const url = `data:text/javascript;base64,${Buffer.from(`${code}\n//# sourceURL=${filename.href}`).toString('base64')}`;
    modules.set(filename.href, url);
    return url;
}

const DonationCounter = await loadComponent('components/home/DonationCounter.vue');
const DonationCard = await loadComponent('components/home/DonationCard.vue');
const DonationForm = await loadComponent('components/home/DonationForm.vue');
const StudentRanking = await loadComponent('components/home/StudentRanking.vue');
const DonationPage = await loadComponent('pages/DonationPage.vue');
const QrPage = await loadComponent('pages/QrPage.vue');
const ChallengesPage = await loadComponent('pages/ChallengesPage.vue');
const ProgramPage = await loadComponent('pages/ProgramPage.vue');
const ProgramCard = await loadComponent('components/home/ProgramCard.vue');
const CountdownTimer = await loadComponent('components/home/CountdownTimer.vue');
const ContentManagement = await loadComponent('components/ContentManagement.vue');
const QrCards = await loadComponent('components/ui/QrCards.vue');
const AccountDashboard = await loadComponent('components/account/AccountDashboard.vue');
const AccountRegistrations = await loadComponent('components/account/AccountRegistrations.vue');
const AccountQrCodes = await loadComponent('components/account/AccountQrCodes.vue');
const SectionTabs = await loadComponent('components/ui/SectionTabs.vue');
const PersonalFlyer = await loadComponent('components/account/PersonalFlyer.vue');
const StudentsSection = await loadComponent('components/home/StudentsSection.vue');
const StudentCard = await loadComponent('components/ui/StudentCard.vue');
const AccountStudentPage = await loadComponent('components/account/AccountStudentPage.vue');
const StudentDonationPage = await loadComponent('pages/StudentDonationPage.vue');
const HomePage = await loadComponent('pages/HomePage.vue');
const ParticipantsPage = await loadComponent('pages/ParticipantsPage.vue');
const SponsorTier = await loadComponent('components/home/SponsorTier.vue');
const PublicDonationFeed = await loadComponent('components/home/PublicDonationFeed.vue');
const PublicDonationsPage = await loadComponent('pages/PublicDonationsPage.vue');
const App = await loadComponent('App.vue');

function node(type, text = '') {
    return {
        type, text, props: {}, children: [], parent: null, value: '', style: {},
        addEventListener() {},
        getRootNode() { return this; },
        get options() { return this.children.filter(child => child.type === 'option'); },
    };
}

function remove(child) {
    if (child.parent) {
        child.parent.children.splice(child.parent.children.indexOf(child), 1);
        child.parent = null;
    }
}

const renderer = createRenderer({
    createElement: type => node(type),
    createText: text => node('#text', text),
    createComment: text => node('#comment', text),
    setText: (element, text) => { element.text = text; },
    setElementText: (element, text) => { element.text = text; element.children = []; },
    patchProp: (element, key, previous, value) => {
        element.props[key] = value;
        if (key === 'value') { element.value = value; element._value = value; }
    },
    insert: (child, parent, anchor = null) => {
        remove(child);
        parent.children.splice(anchor ? parent.children.indexOf(anchor) : parent.children.length, 0, child);
        child.parent = parent;
    },
    remove,
    parentNode: element => element.parent,
    nextSibling: element => element.parent?.children[element.parent.children.indexOf(element) + 1] ?? null,
});

function mount(t, component, props) {
    const root = node('root');
    const app = renderer.createApp({ render: () => h(component, props) });
    app.mount(root);
    let mounted = true;
    const unmount = () => {
        if (mounted) app.unmount();
        mounted = false;
    };
    after(t, unmount);
    return { root, unmount };
}

function descendants(root, predicate) {
    return [root, ...root.children.flatMap(child => descendants(child, () => true))].filter(predicate);
}

function withClass(root, className) {
    return descendants(root, element => (element.props.class || '').split(' ').includes(className));
}

function text(root) {
    return root.type === '#comment' ? '' : root.text + root.children.map(text).join('');
}

function browser(t, respond) {
    const previousWindow = globalThis.window;
    const previousDocument = globalThis.document;
    const previousFetch = globalThis.fetch;
    const previousDocumentClass = globalThis.Document;
    const previousShadowRoot = globalThis.ShadowRoot;
    const timers = new Map();
    const requests = [];
    let timerId = 0;
    globalThis.window = {
        setInterval: (callback, delay) => { timers.set(++timerId, { callback, delay }); return timerId; },
        clearInterval: id => timers.delete(id),
        confirm: () => true,
    };
    globalThis.document = { querySelector: () => ({ content: 'csrf-for-test' }) };
    globalThis.Document = class {};
    globalThis.ShadowRoot = class {};
    globalThis.fetch = async (url, options) => {
        requests.push({ url, options });
        return respond(url, options);
    };
    after(t, () => {
        globalThis.window = previousWindow;
        globalThis.document = previousDocument;
        globalThis.fetch = previousFetch;
        globalThis.Document = previousDocumentClass;
        globalThis.ShadowRoot = previousShadowRoot;
    });
    return {
        timers, requests,
        refresh: async () => { await [...timers.values()][0].callback(); await nextTick(); },
    };
}

const response = raisedCents => ({ ok: true, json: async () => ({ raisedCents }) });
const fundraising = { raisedCents: 0, goalCents: 1000000 };
const challenges = [
    { amountCents: 5000, name: 'Eerste challenge', description: 'Eerste opdracht.' },
    { amountCents: 10000, name: 'Tweede challenge', description: 'Tweede opdracht.' },
];
const counterProps = { fundraising, challenges, endpoint: '/donations/total' };

async function flushUpdates() {
    await Promise.resolve();
    await Promise.resolve();
    await nextTick();
}

test('the counter polls every ten seconds and keeps the last known total after a failed refresh', async (t) => {
    let offline = false;
    const flow = browser(t, () => {
        if (offline) throw new Error('Offline');
        return response(1250);
    });
    const updatedTotals = [];
    const { root } = mount(t, DonationCounter, { ...counterProps, onRaisedCentsUpdated: amount => updatedTotals.push(amount) });
    await flushUpdates();

    assert.match(text(root), /12,50/);
    assert.doesNotMatch(text(root), /Voorbeeld/);
    assert.deepEqual(updatedTotals, [1250]);
    assert.equal([...flow.timers.values()][0].delay, 10000);
    assert.equal(flow.requests[0].options.cache, 'no-store');

    offline = true;
    await flow.refresh();

    assert.match(text(root), /12,50/);
    assert.deepEqual(updatedTotals, [1250]);
});

test('unmounting stops polling and ignores the result of an outstanding refresh', async (t) => {
    let finish;
    const flow = browser(t, () => new Promise(resolve => { finish = resolve; }));
    const updatedTotals = [];
    const { unmount } = mount(t, DonationCounter, { ...counterProps, onRaisedCentsUpdated: amount => updatedTotals.push(amount) });

    unmount();
    finish(response(1000));
    await flushUpdates();

    assert.equal(flow.timers.size, 0);
    assert.deepEqual(updatedTotals, []);
});

test('the counter does not start overlapping requests while a refresh is pending', async (t) => {
    let finishRefresh;
    const flow = browser(t, () => new Promise(resolve => { finishRefresh = resolve; }));
    const { root } = mount(t, DonationCounter, counterProps);

    await flow.refresh();

    assert.equal(flow.requests.length, 1);
    finishRefresh(response(1000));
    await flushUpdates();

    assert.match(text(withClass(root, 'counter-total')[0]), /10/);
});

test('obsolete preview flags cannot show example labels or test donation controls', async (t) => {
    const flow = browser(t, () => response(0));
    const { root } = mount(t, DonationCounter, {
        ...counterProps, fundraising: { ...fundraising, isPreview: true, canManagePreview: true },
    });
    await flushUpdates();

    assert.doesNotMatch(text(root), /Test:|Reset teller|Voorbeeld/);
    assert.equal(descendants(root, element => element.type === 'button').length, 0);
    assert.ok(flow.requests.every(request => request.url === counterProps.endpoint && !request.options.method));
});

test('a rejected refresh preserves the real total and recovers on the next refresh', async (t) => {
    let rejected = true;
    const flow = browser(t, () => rejected ? { ok: false } : response(2500));
    const updatedTotals = [];
    const { root } = mount(t, DonationCounter, {
        ...counterProps, fundraising: { ...fundraising, raisedCents: 1250 },
        onRaisedCentsUpdated: amount => updatedTotals.push(amount),
    });
    await flushUpdates();

    assert.match(text(withClass(root, 'counter-total')[0]), /12,50/);
    assert.deepEqual(updatedTotals, []);

    rejected = false;
    await flow.refresh();

    assert.match(text(withClass(root, 'counter-total')[0]), /25/);
    assert.deepEqual(updatedTotals, [2500]);
});

for (const [raisedCents, percentage, width, reached] of [
    [0, '0', 0, false], [25000, '50', 50, false], [50000, '100', 100, true], [65000, '130', 100, true],
]) test(`a personal counter shows ${percentage}% of the student goal without overflowing its progress bar`, async (t) => {
    browser(t, () => response(raisedCents));
    const { root } = mount(t, DonationCounter, {
        fundraising: { raisedCents, goalCents: 50000 }, challenges: [], endpoint: '/account/donations/total',
        title: 'Persoonlijke donatieteller', showNextChallenge: false, showGoalStatus: true,
    });
    await flushUpdates();

    const progress = withClass(root, 'progress-track')[0];
    assert.match(text(root), /Persoonlijke donatieteller/);
    assert.match(text(root), /van €\s*500/);
    assert.equal(text(withClass(root, 'counter-percentage')[0]), `${percentage}% opgehaald`);
    assert.equal(progress.children[0].props.style.width, `${width}%`);
    assert.equal(progress.props['aria-valuenow'], width);
    assert.equal(progress.props['aria-valuemax'], '100');
    assert.equal(withClass(root, 'donation-counter--goal-reached').length, reached ? 1 : 0);
    assert.match(text(withClass(root, 'counter-goal-status')[0]), reached ? /Doel behaald/ : /Nog/);
    assert.doesNotMatch(text(root), /volgende challenge|Alle mijlpalen/);
});

test('the personal counter turns green at the goal and returns to red after a refunded donation', async (t) => {
    let total = 49999;
    const flow = browser(t, () => response(total));
    const { root } = mount(t, DonationCounter, {
        fundraising: { raisedCents: total, goalCents: 50000 }, challenges: [], endpoint: '/account/donations/total',
        showNextChallenge: false, showGoalStatus: true,
    });
    await flushUpdates();

    assert.equal(withClass(root, 'donation-counter--goal-reached').length, 0);
    assert.match(text(withClass(root, 'counter-goal-status')[0]), /Nog €\s*0,01/);
    total = 50000;
    await flow.refresh();

    assert.equal(withClass(root, 'donation-counter--goal-reached').length, 1);
    assert.match(text(withClass(root, 'counter-goal-status')[0]), /Doel behaald/);
    total = 45000;
    await flow.refresh();

    assert.equal(withClass(root, 'donation-counter--goal-reached').length, 0);
    assert.match(text(withClass(root, 'counter-goal-status')[0]), /Nog €\s*50/);
    assert.equal(withClass(root, 'progress-track')[0].children[0].props.style.width, '90%');
});

test('the donation card opens the official donation page without a simulated checkout', (t) => {
    const foundation = { name: 'Wensstichting Drenthe', donateUrl: 'https://wensstichtingdrenthe.nl/doneren' };
    const { root } = mount(t, DonationCard, { foundation });
    const donationLink = descendants(root, element => element.type === 'a' && text(element) === 'Doneer nu')[0];

    assert.equal(donationLink.props.href, foundation.donateUrl);
    assert.equal(donationLink.props.target, '_blank');
    assert.equal(donationLink.props.rel, 'noopener noreferrer');
    assert.equal(descendants(root, element => ['form', 'input', 'button'].includes(element.type)).length, 0);
    assert.match(text(root), /niet automatisch in deze teller verwerkt/);
    assert.doesNotMatch(text(root), /mollie|Betaalkoppeling in voorbereiding|Voorbeeld/);
});

test('the donation card links to the on-site form once online payments are available', (t) => {
    const foundation = { name: 'Wensstichting Drenthe', donateUrl: 'https://wensstichtingdrenthe.nl/doneren' };
    const { root } = mount(t, DonationCard, { foundation, donatePage: '/doneren' });
    const donationLink = descendants(root, element => element.type === 'a' && text(element) === 'Doneer nu')[0];

    assert.equal(donationLink.props.href, '/doneren');
    assert.doesNotMatch(text(root), /niet automatisch in deze teller verwerkt/);
});

function donationForm(t, post, props = {}) {
    browser(t, () => response(0));
    const originalPost = axios.post;
    const previousWindow = globalThis.window;
    const visited = [];
    axios.post = post;
    globalThis.window = { location: { assign: url => visited.push(url) } };
    after(t, () => { axios.post = originalPost; globalThis.window = previousWindow; });
    const { root } = mount(t, DonationForm, {
        endpoint: '/doneren', foundation: { name: 'Wensstichting Drenthe' }, limits: { minCents: 100, maxCents: 500000, transactionFeeCents: 25 }, ...props,
    });
    const submit = () => descendants(root, element => element.type === 'form')[0].props.onSubmit({ preventDefault() {} });

    return { root, visited, submit };
}

test('the donation form sends the chosen amount in cents and continues to the checkout', async (t) => {
    const sent = [];
    const { root, visited, submit } = donationForm(t, async (url, payload) => {
        sent.push({ url, payload });
        return { data: { checkoutUrl: 'https://www.mollie.com/checkout/test' } };
    }, { studentToken: 'b'.repeat(64), studentName: 'Sam' });

    descendants(root, element => element.type === 'button' && /25/.test(text(element)))[0].props.onClick();
    await nextTick();
    await submit();

    assert.match(text(root), /Steun de actie van Sam/);
    assert.equal(descendants(root, element => element.props.id === 'donation-student').length, 0);
    assert.deepEqual(sent, [{ url: '/doneren', payload: { amountCents: 2500, name: '', email: '', message: '', anonymous: false, coverTransactionCosts: true, student: 'b'.repeat(64) } }]);
    assert.deepEqual(visited, ['https://www.mollie.com/checkout/test']);
});

test('the optional 25 cent contribution starts checked and changes the total without changing the donation', async (t) => {
    const { root } = donationForm(t, async () => {});
    const checkbox = field(root, 'Ik betaal');
    const total = () => text(withClass(root, 'donation-checkout-total')[0]);
    const payButton = () => descendants(root, element => element.type === 'button' && element.props.type === 'submit')[0];

    assert.equal(checkbox.checked, true);
    assert.match(text(root), /Ik betaal €\s*0,25 extra voor de iDEAL-kosten/);
    assert.match(total(), /Totaal te betalen€\s*10,25/);
    assert.match(text(payButton()), /Betaal €\s*10,25/);

    checkbox.props['onUpdate:modelValue'](false);
    await nextTick();

    assert.equal(checkbox.checked, false);
    assert.match(total(), /Totaal te betalen€\s*10$/);
    assert.match(text(root), /Vrijwillige kostenbijdrage€\s*0/);

    field(root, 'Of vul zelf een bedrag in').props['onUpdate:modelValue']('1');
    checkbox.props['onUpdate:modelValue'](true);
    await nextTick();

    assert.match(total(), /Totaal te betalen€\s*1,25/);
    assert.match(text(payButton()), /Betaal €\s*1,25/);
});

test('opting out allows a one euro donation and remains opted out after a failed payment attempt and retry', async (t) => {
    const sent = [];
    const { root, visited, submit } = donationForm(t, async (url, payload) => {
        sent.push(payload);
        if (sent.length === 1) throw { response: { status: 502, data: { message: 'Probeer het opnieuw.' } } };
        return { data: { checkoutUrl: 'https://www.mollie.com/checkout/one-euro' } };
    });
    field(root, 'Of vul zelf een bedrag in').props['onUpdate:modelValue']('1,00');
    field(root, 'Ik betaal').props['onUpdate:modelValue'](false);
    await nextTick();
    await submit();
    await nextTick();

    assert.equal(field(root, 'Ik betaal').checked, false);
    assert.equal(field(root, 'Of vul zelf een bedrag in').value, '1,00');
    assert.match(text(root), /Probeer het opnieuw/);
    assert.match(text(withClass(root, 'donation-checkout-total')[0]), /€\s*1$/);
    await submit();

    assert.deepEqual(sent.map(payload => ({ amountCents: payload.amountCents, coverTransactionCosts: payload.coverTransactionCosts })), [
        { amountCents: 100, coverTransactionCosts: false }, { amountCents: 100, coverTransactionCosts: false },
    ]);
    assert.deepEqual(visited, ['https://www.mollie.com/checkout/one-euro']);
});

for (const amount of ['0.75', '0.99', '0.999', '1.005', '-1', '5000.01', 'geen bedrag']) {
    test(`invalid donation amount ${JSON.stringify(amount)} cannot be submitted even with the cost contribution`, async (t) => {
        let requests = 0;
        const { root, submit } = donationForm(t, async () => { requests++; });
        field(root, 'Of vul zelf een bedrag in').props['onUpdate:modelValue'](amount);
        await nextTick();
        await submit();

        assert.equal(requests, 0);
        assert.equal(descendants(root, element => element.type === 'button' && element.props.type === 'submit')[0].props.disabled, true);
        assert.equal(field(root, 'Of vul zelf een bedrag in').value, amount);
        assert.match(text(withClass(root, 'donation-checkout-total')[0]), /—/);
        assert.match(text(root), /tussen €\s*1 en €\s*5\.000/);
    });
}

test('starting a payment locks the cost choice and ignores a second submit', async (t) => {
    let finish;
    let requests = 0;
    const { root, submit } = donationForm(t, () => {
        requests++;
        return new Promise(resolve => { finish = resolve; });
    });
    const pending = submit();
    await nextTick();
    await submit();

    assert.equal(field(root, 'Ik betaal').props.disabled, true);
    assert.equal(field(root, 'Bericht voor de actie').props.disabled, true);
    assert.equal(requests, 1);
    finish({ data: { checkoutUrl: 'https://www.mollie.com/checkout/test' } });
    await pending;
});

test('the donation form shows server errors and lets the donor try again', async (t) => {
    const { root, visited, submit } = donationForm(t, async () => {
        throw { response: { status: 422, data: { errors: { email: ['Vul een geldig e-mailadres in.'] } } } };
    });

    await submit();
    await nextTick();

    assert.match(text(root), /Vul een geldig e-mailadres in\./);
    assert.equal(descendants(root, element => element.type === 'button' && element.props.type === 'submit')[0].props.disabled, false);
    assert.deepEqual(visited, []);
});

test('a donor can choose any registered student by full name and the form submits that account id', async (t) => {
    browser(t, () => response(0));
    const sent = [];
    const students = ['Lisa Jansen', 'Sam de Vries', 'Noah Bakker', 'Emma Smit', 'Yara Visser', 'Zoë van Dijk']
        .map((name, index) => ({ id: index + 1, name }));
    const { root, submit } = donationForm(t, async (url, payload) => {
        sent.push(payload);
        return { data: { checkoutUrl: 'https://www.mollie.com/checkout/student' } };
    }, { students });
    const selector = field(root, 'Welke student wil je sponsoren?');

    assert.deepEqual(selector.options.map(text), ['Geen specifieke student', ...students.map(student => student.name)]);
    selector.props['onUpdate:modelValue'](6);
    field(root, 'Naam').props['onUpdate:modelValue']('Dana Donateur');
    field(root, 'E-mailadres').props['onUpdate:modelValue']('dana@example.com');
    field(root, 'Anoniem doneren').props['onUpdate:modelValue'](true);
    await nextTick();

    assert.match(text(root), /Steun de actie van Zoë van Dijk/);
    assert.match(text(root), /algemene totaal/);
    await submit();

    assert.deepEqual(sent, [{ amountCents: 1000, name: 'Dana Donateur', email: 'dana@example.com', message: '', anonymous: true, coverTransactionCosts: true, studentId: 6 }]);
});

test('clearing a student selection submits a general donation rather than the previous student', async (t) => {
    const sent = [];
    const { root, submit } = donationForm(t, async (url, payload) => {
        sent.push(payload);
        return { data: { checkoutUrl: 'https://www.mollie.com/checkout/general' } };
    }, { students: [{ id: 7, name: 'Lisa Jansen' }] });
    const selector = field(root, 'Welke student wil je sponsoren?');
    selector.props['onUpdate:modelValue'](7);
    await nextTick();
    selector.props['onUpdate:modelValue']('');
    await nextTick();
    await submit();

    assert.equal(sent[0].studentId, null);
    assert.equal('student' in sent[0], false);
    assert.match(text(root), /Help wensen mogelijk maken!/);
});

test('student selection errors are shown without discarding the selected account', async (t) => {
    const sent = [];
    const { root, submit } = donationForm(t, async (url, payload) => {
        sent.push(payload);
        throw { response: { status: 422, data: { errors: { studentId: ['Deze student kan niet worden gesponsord. Kies een andere student.'] } } } };
    }, { students: [{ id: 7, name: 'Lisa Jansen' }] });
    field(root, 'Welke student wil je sponsoren?').props['onUpdate:modelValue'](7);
    await nextTick();
    await submit();
    await nextTick();

    assert.match(text(root), /Deze student kan niet worden gesponsord/);
    assert.match(text(root), /Steun de actie van Lisa Jansen/);
    assert.equal(field(root, 'Welke student wil je sponsoren?').props.disabled, false);
    assert.equal(sent[0].studentId, 7);
});

test('donors can submit an optional message and see its validation error without losing their text', async (t) => {
    const sent = [];
    const { root, submit } = donationForm(t, async (url, payload) => {
        sent.push(payload);
        throw { response: { status: 422, data: { errors: { message: ['Gebruik een bericht van maximaal 500 tekens.'] } } } };
    });
    const message = field(root, 'Bericht voor de actie');
    message.props['onUpdate:modelValue']('Veel succes!\nGroetjes van Dana.');
    await nextTick();
    await submit();
    await nextTick();

    assert.equal(message.props.maxlength, '500');
    assert.equal(sent[0].message, 'Veel succes!\nGroetjes van Dana.');
    assert.equal(message.value, 'Veel succes!\nGroetjes van Dana.');
    assert.equal(message.props['aria-invalid'], true);
    assert.match(text(root), /Gebruik een bericht van maximaal 500 tekens/);
    assert.match(text(root), /kunnen ze in de livestream worden getoond/);

    field(root, 'Anoniem doneren').props['onUpdate:modelValue'](true);
    await nextTick();

    assert.match(text(root), /verschijnen niet op de openbare donatiepagina of in de livestream-overlay/);
    assert.equal(message.value, 'Veel succes!\nGroetjes van Dana.');
});

const publicDonation = { id: 8, name: 'Dana Donateur', amountCents: 1250, message: 'Veel succes!\nGroetjes.' };
const donationPagination = (data, currentPage = 1, lastPage = 1) => ({
    data, current_page: currentPage, last_page: lastPage, total: data.length,
});
const publicDonationResponse = (data, currentPage = 1, lastPage = 1) => ({
    ok: true, json: async () => donationPagination(data, currentPage, lastPage),
});

test('public donations refresh every ten seconds and recover without losing previously loaded messages offline', async (t) => {
    let offline = true;
    const flow = browser(t, () => {
        if (offline) throw new Error('Offline');
        return publicDonationResponse([{ ...publicDonation, id: 9, name: 'Nieuwe donateur', message: null }]);
    });
    const { root } = mount(t, PublicDonationFeed, {
        endpoint: '/donations/public', initialDonations: donationPagination([publicDonation]),
    });
    await flushUpdates();

    assert.match(text(root), /Dana Donateur/);
    assert.match(text(root), /Veel succes!\nGroetjes/);
    assert.match(text(root), /tijdelijk niet bereikbaar/);
    assert.equal([...flow.timers.values()][0].delay, 10000);
    assert.equal(flow.requests[0].options.cache, 'no-store');

    offline = false;
    await flow.refresh();

    assert.match(text(root), /Nieuwe donateur/);
    assert.doesNotMatch(text(root), /Dana Donateur|tijdelijk niet bereikbaar|Veel succes/);
});

test('the public list loads older pages and returns to the last available page after refunds remove a page', async (t) => {
    let refunded = false;
    const flow = browser(t, url => {
        if (url.endsWith('page=2')) {
            return refunded ? publicDonationResponse([], 2, 1)
                : publicDonationResponse([{ ...publicDonation, name: 'Oudere donateur' }], 2, 2);
        }
        return publicDonationResponse([publicDonation], 1, refunded ? 1 : 2);
    });
    const { root } = mount(t, PublicDonationFeed, { endpoint: '/donations/public' });
    await flushUpdates();
    await clickButton(root, 'Volgende');

    assert.match(text(root), /Oudere donateur/);
    assert.match(text(root), /Pagina 2 van 2/);
    await flow.refresh();
    assert.equal(flow.requests.at(-1).url, '/donations/public?page=2');

    refunded = true;
    await flow.refresh();

    assert.match(text(root), /Dana Donateur/);
    assert.doesNotMatch(text(root), /Oudere donateur|Pagina 2 van 1/);
    assert.equal(flow.requests.at(-1).url, '/donations/public?page=1');
});

test('public donation refreshes do not overlap and outstanding requests are ignored after unmounting', async (t) => {
    let finish;
    const flow = browser(t, () => new Promise(resolve => { finish = resolve; }));
    const { unmount } = mount(t, PublicDonationFeed, { endpoint: '/donations/public' });
    const refresh = [...flow.timers.values()][0].callback;

    await refresh();
    assert.equal(flow.requests.length, 1);
    unmount();
    finish(publicDonationResponse([publicDonation]));
    await flushUpdates();
    await refresh();

    assert.equal(flow.timers.size, 0);
    assert.equal(flow.requests.length, 1);
});

test('the public list distinguishes a failed first load from an empty donation list and can be retried', async (t) => {
    let offline = true;
    browser(t, () => offline ? { ok: false } : publicDonationResponse([]));
    const { root } = mount(t, PublicDonationFeed, { endpoint: '/donations/public' });
    await flushUpdates();

    assert.match(text(root), /tijdelijk niet bereikbaar/);
    assert.doesNotMatch(text(root), /Nog geen openbare donaties|Eerder geladen donaties/);

    offline = false;
    await clickButton(root, 'Vernieuwen');

    assert.match(text(root), /Nog geen openbare donaties/);
    assert.doesNotMatch(text(root), /tijdelijk niet bereikbaar/);
});

test('copying a donation uses only its public name, donated amount and message with a useful clipboard failure message', async (t) => {
    browser(t, () => publicDonationResponse([publicDonation]));
    const previousNavigator = Object.getOwnPropertyDescriptor(globalThis, 'navigator');
    const copied = [];
    let denied = false;
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: {
        clipboard: { writeText: async value => {
            if (denied) throw new Error('Clipboard denied');
            copied.push(value);
        } },
    } });
    after(t, () => {
        if (previousNavigator) Object.defineProperty(globalThis, 'navigator', previousNavigator);
        else delete globalThis.navigator;
    });
    const { root } = mount(t, PublicDonationFeed, { endpoint: '/donations/public' });
    await flushUpdates();
    await clickButton(root, 'Kopieer voor livestream');

    assert.match(copied[0], /^Dana Donateur doneert €\s*12,50\nVeel succes!\nGroetjes\.$/);
    assert.match(text(root), /Gekopieerd voor je livestream/);

    denied = true;
    await clickButton(root, 'Kopieer voor livestream');

    assert.match(text(root), /kopieer deze handmatig/);
    assert.equal(copied.length, 1);
});

test('the livestream overlay shows only the latest public donation and clears on removal or feed errors', async (t) => {
    let data = [publicDonation, { ...publicDonation, id: 7, name: 'Oudere donateur' }];
    let offline = false;
    const flow = browser(t, () => offline ? { ok: false } : publicDonationResponse(data));
    const { root } = mount(t, PublicDonationFeed, { endpoint: '/donations/public', overlay: true });
    await flushUpdates();

    assert.match(text(root), /Dana Donateur/);
    assert.match(text(root), /12,50/);
    assert.match(text(root), /Veel succes!\nGroetjes/);
    assert.doesNotMatch(text(root), /Oudere donateur|Kopieer|Openbare donaties/);
    assert.equal(descendants(root, element => element.type === 'button').length, 0);

    data = [{ ...publicDonation, id: 9, name: 'Nieuwe donateur', message: null }];
    await flow.refresh();
    assert.match(text(root), /Nieuwe donateur/);
    assert.doesNotMatch(text(root), /Dana Donateur|Veel succes/);

    offline = true;
    await flow.refresh();
    assert.equal(withClass(root, 'donation-overlay-card').length, 0);
    assert.doesNotMatch(text(root), /tijdelijk niet bereikbaar/);

    offline = false;
    data = [];
    await flow.refresh();
    assert.equal(withClass(root, 'donation-overlay-card').length, 0);
});

test('donor names and messages are safely escaped in both the donation list and stream overlay', async () => {
    const donation = { ...publicDonation, name: '<img src=x onerror=alert(1)>', message: '<script>alert("bericht")</script>' };

    for (const overlay of [false, true]) {
        const html = await renderToString(createSSRApp({ render: () => h(PublicDonationFeed, {
            endpoint: '/donations/public', initialDonations: donationPagination([donation]), overlay,
        }) }));

        assert.match(html, /&lt;img/);
        assert.match(html, /&lt;script&gt;/);
        assert.doesNotMatch(html, /<img src=x|<script>alert/);
    }
});

test('the public donation page offers a browser source link and warns that automatic stream messages are not moderated', async (t) => {
    browser(t, () => publicDonationResponse([]));
    const { root } = mount(t, PublicDonationsPage, {
        event: { images: {}, name: '24 Uur Live', year: 2026 },
        page: { heading: 'Donaties', publicDonations: donationPagination([]) },
        links: { donations: '/doneren', publicDonationFeed: '/donations/public', donationOverlay: '/donaties/overlay' },
    });
    await flushUpdates();

    assert.equal(field(root, 'Link voor je browserbron').value, '/donaties/overlay');
    assert.match(text(root), /niet vooraf gecontroleerd/);
    assert.match(text(root), /Anonieme donaties blijven privé/);
});

test('the overlay route renders without the site navigation or footer', async () => {
    const html = await renderToString(createSSRApp({ render: () => h(App, {
        page: { name: 'donation-overlay' }, event: {}, navigation: [], accountNavigation: [],
        socials: [], links: { publicDonationFeed: '/donations/public' }, currentRoute: 'donations.overlay',
    }) }));

    assert.match(html, /donation-overlay/);
    assert.doesNotMatch(html, /site-header|site-footer|Hoofdnavigatie/);
});

const initialRanking = [{ id: 7, name: 'Lisa Jansen', rank: 1, raisedCents: 2500 }];
const rankingResponse = students => ({ ok: true, json: async () => ({ students }) });

test('the top five refreshes every ten seconds, preserves the last stand offline and recovers after a refund', async (t) => {
    let offline = true;
    const flow = browser(t, () => {
        if (offline) throw new Error('Offline');
        return rankingResponse([{ id: 8, name: 'Sam de Vries', rank: 1, raisedCents: 1250 }]);
    });
    const { root } = mount(t, StudentRanking, { endpoint: '/donations/students/top', students: initialRanking });
    await flushUpdates();

    assert.match(text(root), /Top 5 studenten/);
    assert.match(text(root), /Lisa Jansen/);
    assert.match(text(root), /€\s*25/);
    assert.match(text(root), /tijdelijk niet bereikbaar/);
    assert.equal([...flow.timers.values()][0].delay, 10000);
    assert.equal(flow.requests[0].options.cache, 'no-store');

    offline = false;
    await flow.refresh();

    assert.match(text(root), /Sam de Vries/);
    assert.match(text(root), /€\s*12,50/);
    assert.doesNotMatch(text(root), /Lisa Jansen|tijdelijk niet bereikbaar/);
});

test('an empty top five shows an honest starting state without inventing students or amounts', async (t) => {
    browser(t, () => rankingResponse([]));
    const { root } = mount(t, StudentRanking, { endpoint: '/donations/students/top', students: [] });
    await flushUpdates();

    assert.match(text(root), /Na de eerste bevestigde studentendonatie/);
    assert.equal(descendants(root, element => element.type === 'li').length, 0);
    assert.doesNotMatch(text(root), /€|Ranglijst laden/);
});

test('a ranking without initial data can be retried after the initial request fails', async (t) => {
    let offline = true;
    browser(t, () => offline ? { ok: false } : rankingResponse(initialRanking));
    const { root } = mount(t, StudentRanking, { endpoint: '/account/studenten/ranglijst', fullRanking: true });
    await flushUpdates();

    assert.match(text(root), /tijdelijk niet bereikbaar/);
    assert.doesNotMatch(text(root), /geen goedgekeurde studenten/);
    offline = false;
    await clickButton(root, 'Vernieuwen');
    await flushUpdates();

    assert.match(text(root), /Lisa Jansen/);
    assert.doesNotMatch(text(root), /tijdelijk niet bereikbaar/);
});

test('ranking refreshes cannot overlap and unmounting stops further requests', async (t) => {
    let finish;
    const flow = browser(t, () => new Promise(resolve => { finish = resolve; }));
    const { unmount } = mount(t, StudentRanking, { endpoint: '/donations/students/top', students: initialRanking });
    const refresh = [...flow.timers.values()][0].callback;
    await refresh();

    assert.equal(flow.requests.length, 1);
    unmount();
    assert.equal(flow.timers.size, 0);
    finish(rankingResponse([]));
    await flushUpdates();
    await refresh();
    assert.equal(flow.requests.length, 1);
});

test('student names in the ranking and the sponsorship selector are escaped as text', async () => {
    const name = '<script>alert("student")</script>';
    const ranking = await renderToString(createSSRApp({ render: () => h(StudentRanking, {
        endpoint: '/donations/students/top', students: [{ id: 7, name, rank: 1, raisedCents: 2500 }],
    }) }));
    const form = await renderToString(createSSRApp({ render: () => h(DonationForm, {
        endpoint: '/doneren', foundation: { name: 'Wensstichting Drenthe' }, limits: { minCents: 100, maxCents: 500000, transactionFeeCents: 25 },
        students: [{ id: 7, name }],
    }) }));

    for (const html of [ranking, form]) {
        assert.match(html, /&lt;script&gt;/);
        assert.doesNotMatch(html, /<script>/);
    }
});

function donationPageData(overrides = {}) {
    return {
        event: {
            name: '24 Uur Live', year: 2026, images: { hero: '/hero.png', foundation: '/foundation.png' },
            fundraising, challenges, donation: { minCents: 100, maxCents: 500000, transactionFeeCents: 25 },
            foundation: { name: 'Wensstichting Drenthe', url: 'https://example.com', description: 'Samen wensen waarmaken.' },
        },
        page: { name: 'donations', heading: 'Doneren', students: [{ id: 7, name: 'Lisa Jansen' }], studentRanking: initialRanking },
        links: { donationStore: '/doneren', donationTotal: '/donations/total', studentRanking: '/donations/students/top', about: '/over-ons' },
        ...overrides,
    };
}

test('the general donation page shows the top five in the sidebar under the total and outside the form', async (t) => {
    browser(t, url => url === '/donations/students/top' ? rankingResponse(initialRanking) : response(2500));
    const { root } = mount(t, DonationPage, donationPageData());
    await flushUpdates();
    const sidebar = descendants(root, element => element.type === 'aside')[0];
    const counter = withClass(sidebar, 'donation-counter')[0];
    const ranking = withClass(sidebar, 'student-ranking')[0];
    const foundation = withClass(sidebar, 'prose-card')[0];
    const form = descendants(root, element => element.type === 'form')[0];

    assert.ok(sidebar.children.indexOf(counter) < sidebar.children.indexOf(ranking));
    assert.ok(sidebar.children.indexOf(ranking) < sidebar.children.indexOf(foundation));
    assert.equal(withClass(form, 'student-ranking').length, 0);
    assert.equal(field(root, 'Welke student wil je sponsoren?').options[1].text, 'Lisa Jansen');
});

test('closed donations replace the form with a thank-you and the final total', async (t) => {
    browser(t, url => url === '/donations/students/top' ? rankingResponse(initialRanking) : response(2500));
    const props = donationPageData();
    props.event.donationsClosed = true;
    delete props.links.donationStore;
    const { root } = mount(t, DonationPage, props);
    await flushUpdates();

    assert.equal(descendants(root, element => element.type === 'form').length, 0);
    assert.match(text(withClass(root, 'donations-closed')[0]), /De actie is afgelopen/);
    assert.equal(withClass(root, 'donation-counter').length, 1);
    assert.doesNotMatch(text(root), /Doneer nu/);
});

test('a personal page with closed donations offers neither the form nor the foundation link', async (t) => {
    browser(t, () => response(0));
    const data = publicStudentData();
    data.event.donationsClosed = true;
    delete data.links.donationStore;
    const { root } = mount(t, StudentDonationPage, data);
    await flushUpdates();

    assert.equal(descendants(root, element => element.type === 'form').length, 0);
    assert.match(text(root), /Donaties gesloten/);
    assert.doesNotMatch(text(root), /Doneer via het goede doel/);
});

test('a payment return page does not show or fetch a student ranking', async (t) => {
    const flow = browser(t, () => response(2500));
    const props = donationPageData();
    delete props.links.studentRanking;
    delete props.page.studentRanking;
    props.page.donationResult = { status: 'completed', amountCents: 2500 };
    const { root } = mount(t, DonationPage, props);
    await flushUpdates();

    assert.match(text(root), /Bedankt voor je donatie/);
    assert.equal(withClass(root, 'student-ranking').length, 0);
    assert.deepEqual(flow.requests.map(request => request.url), ['/donations/total']);
});

test('the payment confirmation separates the donated amount from the optional fee and full payment', async (t) => {
    browser(t, () => response(1000));
    const data = donationPageData();
    data.page.donationResult = { status: 'completed', amountCents: 1000, transactionFeeCents: 25, totalAmountCents: 1025 };
    const { root } = mount(t, DonationPage, data);
    await flushUpdates();
    const confirmation = withClass(root, 'donation-result')[0];

    assert.match(text(confirmation), /betaling van €\s*10,25 is ontvangen/);
    assert.match(text(confirmation), /Donatie€\s*10Vrijwillige kostenbijdrage€\s*0,25Totaalbedrag€\s*10,25/);
    assert.match(text(confirmation), /kostenbijdrage niet/);
});

test('challenge filters and the next milestone update when the polled total changes', async (t) => {
    let total = 0;
    const flow = browser(t, () => response(total));
    const { root } = mount(t, ChallengesPage, {
        event: { fundraising, challenges, foundation: { name: 'Stichting' }, images: {} },
        page: { name: 'challenges' }, links: { donationTotal: '/donations/total' },
    });
    await flushUpdates();
    assert.equal(withClass(root, 'challenge-card').length, 2);
    assert.doesNotMatch(text(root), /Voorbeeldmodus|testgegevens/);

    total = 6000;
    await flow.refresh();
    const unlockedFilter = descendants(root, element => element.type === 'button' && text(element).startsWith('Vrijgespeeld'))[0];
    unlockedFilter.props.onClick();
    await nextTick();

    assert.equal(withClass(root, 'challenge-card').length, 1);
    assert.match(text(withClass(root, 'challenge-card')[0]), /Eerste challenge/);
    assert.match(text(withClass(root, 'challenge-spotlight-copy')[0]), /Tweede challenge/);

    total = 15000;
    await flow.refresh();

    assert.equal(withClass(root, 'challenge-card').length, 2);
    assert.match(text(withClass(root, 'challenge-spotlight-copy')[0]), /Alle mijlpalen zijn behaald/);
});

function programItem(id, date = '2026-12-16') {
    return { id, date, time: '10:00–10:30', title: `Onderdeel ${id}`, description: 'Activiteit.' };
}

test('the full program groups both days and only renders supplied production details', (t) => {
    const { root } = mount(t, ProgramPage, {
        event: {
            schedule: [programItem('opening'), { ...programItem('avond'), presenter: 'Kevin' }, programItem('finale', '2026-12-17')],
            images: {}, startsAt: '2026-12-16T10:00:00+01:00', endsAt: '2026-12-17T10:00:00+01:00',
            location: { name: 'DCTerra', street: 'Straat', city: 'Emmen' },
        },
        page: { name: 'program' }, links: {},
    });

    assert.deepEqual(withClass(root, 'program-day-card').map(element => element.props.id), ['programma-2026-12-16', 'programma-2026-12-17']);
    assert.match(text(root), /woensdag 16 december/);
    assert.match(text(root), /donderdag 17 december/);
    assert.equal(withClass(root, 'timeline-description').length, 3);
    assert.equal(withClass(root, 'timeline-meta').length, 1);
    assert.match(text(root), /Presentator\(en\)Kevin/);
    assert.doesNotMatch(text(root), /OBS \/ regie \/ techniek/);
});

test('the homepage program preview stays limited to five slots', (t) => {
    const { root } = mount(t, ProgramCard, { items: Array.from({ length: 7 }, (_, index) => programItem(index)), href: '/programma' });

    assert.equal(withClass(root, 'timeline-description').length, 5);
    assert.match(text(root), /2 extra onderdelen/);
    assert.equal(descendants(root, element => element.type === 'a')[0].props.href, '/programma');
});

const countdownProps = { targetDate: '2026-12-16T10:00:00+01:00', endDate: '2026-12-17T10:00:00+01:00' };

function clock(t, initialTime) {
    const previous = Date.now;
    let currentTime = new Date(initialTime).getTime();
    Date.now = () => currentTime;
    after(t, () => { Date.now = previous; });
    return { advance: milliseconds => { currentTime += milliseconds; } };
}

test('the countdown updates each second and changes to a start message at the scheduled time', async (t) => {
    const time = clock(t, '2026-12-16T08:59:58Z');
    const flow = browser(t, () => response(0));
    const { root, unmount } = mount(t, CountdownTimer, countdownProps);

    assert.match(text(root), /We gaan live over/);
    assert.match(descendants(root, element => element.props.role === 'timer')[0].props['aria-label'], /2 seconden/);
    assert.equal([...flow.timers.values()][0].delay, 1000);

    time.advance(1000);
    await flow.refresh();
    assert.match(descendants(root, element => element.props.role === 'timer')[0].props['aria-label'], /1 seconden/);

    time.advance(1000);
    await flow.refresh();
    assert.equal(descendants(root, element => element.props.role === 'timer').length, 0);
    assert.match(text(root), /De starttijd is aangebroken/);
    unmount();
    assert.equal(flow.timers.size, 0);
});

test('a running livestream displays a live message instead of a countdown', (t) => {
    clock(t, '2026-12-16T12:00:00Z');
    browser(t, () => response(0));
    const { root } = mount(t, CountdownTimer, { ...countdownProps, isLive: true });

    assert.match(text(root), /We zijn live!/);
    assert.equal(descendants(root, element => element.props.role === 'timer').length, 0);
});

test('the countdown shows that the event has ended even if the live setting was not switched off', (t) => {
    clock(t, '2026-12-17T09:00:00Z');
    browser(t, () => response(0));
    const { root } = mount(t, CountdownTimer, { ...countdownProps, isLive: true });

    assert.match(text(root), /Deze livestream is afgelopen/);
    assert.doesNotMatch(text(root), /We zijn live!|We gaan live over/);
});

const managementEndpoints = {
    content: '/account/content', programStore: '/account/content/program',
    programUpdate: '/account/content/program/__PROGRAM_ITEM__', programDelete: '/account/content/program/__PROGRAM_ITEM__',
    challengeStore: '/account/content/challenges', challengeUpdate: '/account/content/challenges/__CHALLENGE__',
    challengeDelete: '/account/content/challenges/__CHALLENGE__', sponsorStore: '/account/content/sponsors',
    sponsorUpdate: '/account/content/sponsors/__SPONSOR__', sponsorDelete: '/account/content/sponsors/__SPONSOR__',
};

function contentApi(t, data, save = () => ({ data: { message: 'Opgeslagen.' } })) {
    const original = { get: axios.get, patch: axios.patch, post: axios.post, delete: axios.delete };
    const requests = [];
    axios.get = async url => {
        assert.equal(url, managementEndpoints.content);
        return { data: structuredClone(data) };
    };
    for (const method of ['patch', 'post', 'delete']) {
        axios[method] = async (url, payload) => {
            requests.push({ method, url, payload });
            return save(method, url, payload);
        };
    }
    after(t, () => Object.assign(axios, original));
    return requests;
}

async function clickButton(root, label) {
    const button = descendants(root, element => element.type === 'button' && text(element) === label)[0];
    assert.ok(button, `Button ${label} should be visible`);
    await button.props.onClick();
    await nextTick();
}

function field(root, label) {
    const element = descendants(root, item => item.type === 'label' && text(item).trimStart().startsWith(label))[0];
    assert.ok(element, `Field ${label} should be visible`);
    return descendants(element, item => ['input', 'textarea', 'select'].includes(item.type))[0];
}

async function submit(root) {
    const form = descendants(root, element => element.type === 'form')[0];
    await form.props.onSubmit({ preventDefault() {} });
    await nextTick();
}

test('organization can open and save challenge text without receiving an amount field or sending an amount', async (t) => {
    browser(t, () => response(0));
    const requests = contentApi(t, {
        program: [], sponsors: [], challenges: [{ id: 1, amountCents: 5000, name: 'Origineel', description: 'Beschrijving.' }],
    });
    const { root } = mount(t, ContentManagement, { endpoints: managementEndpoints, canManageChallengeLadder: false });
    await flushUpdates();
    await clickButton(root, 'Challenges');
    await clickButton(root, 'Aanpassen');

    assert.match(text(root), /Challenge aanpassen/);
    assert.doesNotMatch(text(root), /Bedrag in euro|Challenge toevoegen|Verwijderen/);
    field(root, 'Naam').props['onUpdate:modelValue']('Aangepast');
    await nextTick();
    await submit(root);

    assert.deepEqual(requests, [{ method: 'patch', url: '/account/content/challenges/1', payload: { name: 'Aangepast', description: 'Beschrijving.' } }]);
    assert.match(text(root), /Opgeslagen/);
});

test('admin challenge editing converts euro amounts to integer cents', async (t) => {
    browser(t, () => response(0));
    const requests = contentApi(t, {
        program: [], sponsors: [], challenges: [{ id: 1, amountCents: 5000, name: 'Challenge', description: 'Beschrijving.' }],
    });
    const { root } = mount(t, ContentManagement, { endpoints: managementEndpoints, canManageChallengeLadder: true });
    await flushUpdates();
    await clickButton(root, 'Challenges');
    await clickButton(root, 'Aanpassen');
    field(root, 'Bedrag in euro').props['onUpdate:modelValue']('75.25');
    await nextTick();

    await submit(root);

    assert.equal(requests[0].payload.amountCents, 7525);
    assert.equal(requests[0].method, 'patch');
});

test('a failed challenge save preserves the edited text and displays the validation message', async (t) => {
    browser(t, () => response(0));
    contentApi(t, {
        program: [], sponsors: [], challenges: [{ id: 1, amountCents: 5000, name: 'Challenge', description: 'Beschrijving.' }],
    }, () => { throw { response: { data: { errors: { name: ['Controleer de naam.'] } } } }; });
    const { root } = mount(t, ContentManagement, { endpoints: managementEndpoints, canManageChallengeLadder: false });
    await flushUpdates();
    await clickButton(root, 'Challenges');
    await clickButton(root, 'Aanpassen');
    field(root, 'Naam').props['onUpdate:modelValue']('Niet kwijtraken');
    await nextTick();

    await submit(root);

    assert.equal(field(root, 'Naam').value, 'Niet kwijtraken');
    assert.match(text(root), /Controleer de naam/);
});

test('a rejected delete does not clear the item that is being edited', async (t) => {
    browser(t, () => response(0));
    const requests = contentApi(t, {
        program: [{ ...programItem('opening'), id: 1 }, { ...programItem('finale'), id: 2 }], challenges: [], sponsors: [],
    }, () => { throw { response: { data: { message: 'Verwijderen geweigerd.' } } }; });
    const { root } = mount(t, ContentManagement, { endpoints: managementEndpoints, canManageChallengeLadder: true });
    await flushUpdates();
    await clickButton(root, 'Aanpassen');

    await clickButton(root, 'Verwijderen');

    assert.equal(requests[0].method, 'delete');
    assert.match(text(root), /Programmaonderdeel aanpassen/);
    assert.equal(field(root, 'Titel').value, 'Onderdeel opening');
    assert.match(text(root), /Verwijderen geweigerd/);
});

test('sponsor editing sends the selected tier, organization type and website', async (t) => {
    browser(t, () => response(0));
    const requests = contentApi(t, {
        program: [], challenges: [], sponsors: [{ id: 3, companyName: 'Sponsor A', sponsorshipType: 'gold', companyType: '', websiteUrl: 'https://sponsor.example/oud', logoUrl: '/storage/sponsors/logo.png' }],
    });
    const { root } = mount(t, ContentManagement, { endpoints: managementEndpoints, canManageChallengeLadder: false });
    await flushUpdates();
    await clickButton(root, 'Sponsoren');
    await clickButton(root, 'Aanpassen');
    assert.equal(field(root, 'Website (optioneel)').value, 'https://sponsor.example/oud');
    assert.equal(descendants(root, element => element.type === 'img' && element.props.src === '/storage/sponsors/logo.png').length, 2);
    field(root, 'Sponsorniveau').props['onUpdate:modelValue']('silver');
    field(root, 'Type organisatie').props['onUpdate:modelValue']('Horeca');
    field(root, 'Website (optioneel)').props['onUpdate:modelValue']('https://sponsor.example/nieuw');
    await nextTick();

    await submit(root);

    assert.equal(requests[0].method, 'post');
    assert.equal(requests[0].url, '/account/content/sponsors/3');
    assert.deepEqual(Object.fromEntries(requests[0].payload), {
        companyName: 'Sponsor A', sponsorshipType: 'silver', companyType: 'Horeca',
        websiteUrl: 'https://sponsor.example/nieuw', _method: 'PATCH',
    });
    assert.equal(descendants(root, element => element.type === 'img' && element.props.src === '/storage/sponsors/logo.png').length, 1);
});

test('sponsor creation sends a website and clearing a saved website sends an empty value', async (t) => {
    browser(t, () => response(0));
    const requests = contentApi(t, {
        program: [], challenges: [], sponsors: [{ id: 3, companyName: 'Sponsor A', sponsorshipType: 'gold', companyType: '', websiteUrl: 'https://sponsor.example' }],
    });
    const { root } = mount(t, ContentManagement, { endpoints: managementEndpoints, canManageChallengeLadder: false });
    await flushUpdates();
    await clickButton(root, 'Sponsoren');
    field(root, 'Bedrijfsnaam').props['onUpdate:modelValue']('Nieuwe sponsor');
    field(root, 'Website (optioneel)').props['onUpdate:modelValue']('https://nieuw.example');
    await nextTick();
    await submit(root);

    assert.equal(requests[0].url, '/account/content/sponsors');
    assert.equal(requests[0].payload.get('websiteUrl'), 'https://nieuw.example');
    assert.equal(requests[0].payload.has('_method'), false);

    await clickButton(root, 'Aanpassen');
    field(root, 'Website (optioneel)').props['onUpdate:modelValue']('');
    await nextTick();
    await submit(root);

    assert.equal(requests[1].payload.get('websiteUrl'), '');
    assert.equal(requests[1].payload.get('_method'), 'PATCH');
});

test('sponsors with a website have clear safe external links with or without a logo and others remain unlinked', (t) => {
    const { root } = mount(t, SponsorTier, { tier: {
        id: 'gold', name: 'Goud', price: 'Meer dan € 100', sponsors: [
            { name: 'Met logo', url: 'https://logo.example', logo: '/logo.png' },
            { name: 'Zonder logo', url: 'http://naam.example', logo: null },
            { name: 'Zonder website', url: null, logo: null },
        ],
    } });
    const links = descendants(root, element => element.type === 'a');

    assert.deepEqual(links.map(link => link.props.href), ['https://logo.example', 'http://naam.example']);
    for (const link of links) {
        assert.equal(link.props.target, '_blank');
        assert.equal(link.props.rel, 'noopener noreferrer');
        assert.match(link.props['aria-label'], /opent in nieuw tabblad/);
    }
    assert.equal(descendants(links[0], element => element.type === 'img')[0].props.src, '/logo.png');
    assert.equal(text(links[0]), '');
    assert.match(text(links[1]), /Zonder logo/);
    assert.match(text(root), /Zonder website/);
    assert.equal(descendants(root, element => element.type === 'span' && text(element) === 'Zonder website').some(element => element.props.href), false);
});

test('adding or removing a sponsor website keeps the logo instead of replacing it with link text', async (t) => {
    const tier = reactive({
        id: 'gold', name: 'Goud', price: 'Meer dan € 100',
        sponsors: [{ name: 'Sponsor A', logo: '/storage/sponsors/logo.png', url: null }],
    });
    const { root } = mount(t, SponsorTier, { tier });
    assert.equal(descendants(root, element => element.type === 'a').length, 0);

    tier.sponsors[0].url = 'https://sponsor.example';
    await nextTick();

    const link = descendants(root, element => element.type === 'a')[0];
    assert.equal(link.props.href, 'https://sponsor.example');
    const images = descendants(link, element => element.type === 'img');
    assert.equal(images.length, 1);
    assert.equal(images[0].props.src, '/storage/sponsors/logo.png');
    assert.equal(images[0].props.alt, 'Sponsor A');
    assert.equal(text(link), '');

    tier.sponsors[0].url = null;
    await nextTick();

    assert.equal(descendants(root, element => element.type === 'a').length, 0);
    assert.equal(descendants(root, element => element.type === 'img')[0].props.src, '/storage/sponsors/logo.png');
});

test('public share QR cards have downloads and the correct safe navigation links', (t) => {
    const { root } = mount(t, QrCards, { codes: {
        website: { url: '/home', image: 'data:image/svg+xml;base64,website' },
        foundationDonation: { url: 'https://example.com/doneren', image: 'data:image/svg+xml;base64,donation' },
    } });

    assert.equal(descendants(root, element => element.type === 'img').length, 2);
    assert.equal(descendants(root, element => element.type === 'a' && element.props.download).length, 2);
    assert.match(text(root), /Bezoek onze website|Doneer aan Wensstichting Drenthe/);
    const donationLink = descendants(root, element => element.type === 'a' && text(element) === 'Open de donatiepagina')[0];
    assert.equal(donationLink.props.href, 'https://example.com/doneren');
    assert.equal(donationLink.props.rel, 'noopener noreferrer');
    assert.equal(withClass(root, 'xl:grid-cols-3').length, 0);
    assert.doesNotMatch(text(root), /Inloggen — privé/);
});

function accountData(overrides = {}) {
    return {
        account: { name: 'Sam', email: 'sam@example.com', role: 'student', isPresent: false },
        canManage: false, canManageContent: false, canManageChallengeLadder: false, canScan: false,
        flyer: null, personalFundraising: null, codes: {}, shareableCodes: {}, history: [],
        endpoints: { ...managementEndpoints, requests: '/account/aanvragen', inviteSelected: '/account/studenten-uitnodigen', passkeys: '/account/passkeys', logout: '/uitloggen', personalDonationTotal: '/account/donations/total' },
        ...overrides,
    };
}

test('a participant sees only the general account tab and no simulated personal donation amount', (t) => {
    const { root } = mount(t, AccountDashboard, { qr: accountData() });

    assert.deepEqual(descendants(root, element => element.props.role === 'tab').map(text), ['Algemeen']);
    assert.match(text(root), /Nog geen bevestigde bedragen beschikbaar/);
    assert.doesNotMatch(text(root), /€\s*0|Registraties|Website-inhoud beheren/);
    assert.equal(descendants(root, element => element.type === 'a' && element.props.href === '/account/passkeys').length, 1);
});

test('a student account uses the shared counter style and refreshes only its personal donation total', async (t) => {
    const flow = browser(t, () => response(65000));
    const { root } = mount(t, AccountDashboard, { qr: accountData({ personalFundraising: { goalCents: 50000, raisedCents: 12345 } }) });

    assert.match(text(withClass(root, 'counter-total')[0]), /123,45/);
    await flushUpdates();

    assert.deepEqual(descendants(root, element => element.props.role === 'tab').map(text), ['Algemeen']);
    assert.equal(withClass(root, 'donation-counter').length, 1);
    assert.match(text(withClass(root, 'counter-total')[0]), /650/);
    assert.match(text(root), /Persoonlijke donatieteller/);
    assert.match(text(root), /130% opgehaald/);
    assert.match(text(root), /niet automatisch/);
    assert.doesNotMatch(text(root), /Nog geen bevestigde bedragen beschikbaar/);
    assert.deepEqual(flow.requests.map(request => request.url), ['/account/donations/total']);
});

test('public account names are rendered as text rather than executable HTML', async () => {
    const qr = accountData({ account: { name: '<script>alert(1)</script>', email: 'sam@example.com', role: 'student', isPresent: false } });

    const html = await renderToString(createSSRApp({ render: () => h(AccountDashboard, { qr }) }));

    assert.match(html, /&lt;script&gt;alert\(1\)&lt;\/script&gt;/);
    assert.doesNotMatch(html, /<script>alert\(1\)<\/script>/);
});

test('an organization account receives website management but not registration management', (t) => {
    const { root } = mount(t, AccountDashboard, { qr: accountData({ canManageContent: true }) });

    assert.deepEqual(descendants(root, element => element.props.role === 'tab').map(text), ['Algemeen', 'Websitebeheer']);
    assert.equal(descendants(root, element => element.props.id === 'account-panel-website')[0].props.hidden, true);
});

test('account navigation loads registration management once and preserves edited roles when switching tabs', async (t) => {
    browser(t, () => response(0));
    const originalGet = axios.get;
    const originalPatch = axios.patch;
    const requests = [];
    const saved = [];
    axios.get = async url => {
        requests.push(url);
        return { data: { data: [{ id: 1, name: 'Nieuwe deelnemer', email: 'new@example.com', role: 'gast', registration_status: 'pending', approveUrl: '/account/aanvragen/1' }] } };
    };
    axios.patch = async (url, payload) => { saved.push({ url, payload }); return { data: { message: 'Goedgekeurd.' } }; };
    after(t, () => { axios.get = originalGet; axios.patch = originalPatch; });
    const { root } = mount(t, AccountDashboard, { qr: accountData({ canManage: true }) });
    assert.equal(requests.length, 0);

    await clickButton(root, 'Registratie');
    await flushUpdates();
    field(root, 'Accountrol').props['onUpdate:modelValue']('student');
    await nextTick();
    await clickButton(root, 'Algemeen');
    await clickButton(root, 'Registratie');

    assert.deepEqual(requests, ['/account/aanvragen']);
    assert.equal(descendants(root, element => element.props.id === 'account-panel-general')[0].props.hidden, true);
    assert.equal(descendants(root, element => element.props.id === 'account-panel-registrations')[0].props.hidden, false);
    await clickButton(root, 'Goedkeuren en uitnodigen');
    assert.deepEqual(saved, [{ url: '/account/aanvragen/1', payload: { role: 'student', status: 'approved' } }]);
    assert.match(text(root), /Goedgekeurd\./);
});

function registrationPage(overrides = {}) {
    return {
        data: [{
            id: 7, name: 'Lisa Jansen', email: 'lisa@example.com', studentNumber: 'P0012345',
            role: 'student', registration_status: 'approved',
            approveUrl: '/account/aanvragen/7', inviteUrl: '/account/aanvragen/7/uitnodigen',
        }],
        total: 1, current_page: 1, prev_page_url: null, next_page_url: null,
        ...overrides,
    };
}

function registrationManager(t, respond = () => registrationPage()) {
    browser(t, () => response(0));
    const originalGet = axios.get;
    const requests = [];
    axios.get = async (url, config) => {
        requests.push({ url, params: config.params });
        return { data: structuredClone(await respond(url, config.params)) };
    };
    after(t, () => { axios.get = originalGet; });
    const { root } = mount(t, AccountRegistrations, { endpoints: accountData().endpoints });

    return { root, requests };
}

test('admin registration search submits names and student numbers to the server and clears old invitation selections', async (t) => {
    const { root, requests } = registrationManager(t);
    await flushUpdates();
    assert.match(text(root), /Studentnummer: P0012345/);
    field(root, 'Selecteren voor uitnodiging').props['onUpdate:modelValue']([7]);
    await nextTick();
    assert.match(text(root), /Geselecteerde studenten uitnodigen \(1\)/);
    field(root, 'Zoek op naam of studentnummer').props['onUpdate:modelValue']('  Lisa  ');
    await nextTick();
    await submit(root);

    assert.deepEqual(requests[1], { url: '/account/aanvragen', params: { search: 'Lisa' } });
    assert.equal(field(root, 'Zoek op naam of studentnummer').value, 'Lisa');
    assert.match(text(root), /1 registratie gevonden voor ‘Lisa’/);
    assert.match(text(root), /Geselecteerde studenten uitnodigen \(0\)/);

    field(root, 'Zoek op naam of studentnummer').props['onUpdate:modelValue']('P0012345');
    await nextTick();
    await submit(root);

    assert.deepEqual(requests[2], { url: '/account/aanvragen', params: { search: 'P0012345' } });
    assert.match(text(root), /gevonden voor ‘P0012345’/);
});

test('registration pagination keeps the search without duplicate parameters and approval reloads the same filter', async (t) => {
    const nextUrl = '/account/aanvragen?search=Lisa&page=2';
    const { root, requests } = registrationManager(t, (url, params) => {
        if (url === nextUrl) {
            return registrationPage({
                current_page: 2, total: 26, prev_page_url: '/account/aanvragen?search=Lisa&page=1',
                data: [{ ...registrationPage().data[0], id: 8, approveUrl: '/account/aanvragen/8' }],
            });
        }
        return registrationPage(params.search ? { total: 26, next_page_url: nextUrl } : {});
    });
    const originalPatch = axios.patch;
    const approvals = [];
    axios.patch = async (url, payload) => {
        approvals.push({ url, payload });
        return { data: { message: 'Goedgekeurd.' } };
    };
    after(t, () => { axios.patch = originalPatch; });
    await flushUpdates();
    field(root, 'Zoek op naam of studentnummer').props['onUpdate:modelValue']('Lisa');
    await nextTick();
    await submit(root);
    await clickButton(root, 'Volgende');

    assert.deepEqual(requests[2], { url: nextUrl, params: {} });
    assert.equal(field(root, 'Zoek op naam of studentnummer').value, 'Lisa');
    await clickButton(root, 'Goedkeuren en uitnodigen');

    assert.deepEqual(approvals, [{ url: '/account/aanvragen/8', payload: { role: 'student', status: 'approved' } }]);
    assert.deepEqual(requests[3], { url: '/account/aanvragen', params: { search: 'Lisa' } });
    assert.equal(field(root, 'Zoek op naam of studentnummer').value, 'Lisa');
    assert.match(text(root), /Goedgekeurd\./);
});

test('clearing a registration search with no results returns to the first unfiltered page', async (t) => {
    const { root, requests } = registrationManager(t, (url, params) => registrationPage(
        params.search ? { data: [], total: 0 } : {},
    ));
    await flushUpdates();
    field(root, 'Zoek op naam of studentnummer').props['onUpdate:modelValue']('Onbekend');
    await nextTick();
    await submit(root);

    assert.match(text(root), /geen registraties gevonden voor ‘Onbekend’/);
    await clickButton(root, 'Wis zoeken');

    assert.deepEqual(requests.at(-1), { url: '/account/aanvragen', params: {} });
    assert.equal(field(root, 'Zoek op naam of studentnummer').value, '');
    assert.match(text(root), /Lisa Jansen/);
    assert.doesNotMatch(text(root), /gevonden voor|Wis zoeken/);
});

test('a failed registration search preserves the draft and previous results and can be retried', async (t) => {
    let offline = true;
    const { root } = registrationManager(t, (url, params) => {
        if (params.search && offline) throw new Error('Offline');
        return registrationPage(params.search ? { data: [], total: 0 } : {});
    });
    await flushUpdates();
    field(root, 'Zoek op naam of studentnummer').props['onUpdate:modelValue']('Niet kwijt');
    await nextTick();
    await submit(root);

    assert.equal(field(root, 'Zoek op naam of studentnummer').value, 'Niet kwijt');
    assert.match(text(root), /De aanvraag kon niet worden verwerkt/);
    assert.match(text(root), /Lisa Jansen/);
    offline = false;
    await submit(root);

    assert.match(text(root), /0 registraties gevonden voor ‘Niet kwijt’/);
    assert.doesNotMatch(text(root), /De aanvraag kon niet worden verwerkt/);
});

test('registration searches cannot overlap while a result is loading', async (t) => {
    let finish;
    const { root, requests } = registrationManager(t, (url, params) => params.search
        ? new Promise(resolve => { finish = resolve; }) : registrationPage());
    await flushUpdates();
    field(root, 'Zoek op naam of studentnummer').props['onUpdate:modelValue']('Lisa');
    await nextTick();
    const pending = submit(root);
    await nextTick();
    await submit(root);

    assert.equal(requests.length, 2);
    assert.equal(field(root, 'Zoek op naam of studentnummer').props.disabled, true);
    finish(registrationPage());
    await pending;

    assert.equal(field(root, 'Zoek op naam of studentnummer').props.disabled, false);
    assert.match(text(root), /1 registratie gevonden voor ‘Lisa’/);
});

test('the donations tab is admin-only and lists donations with totals and a status filter', async (t) => {
    const originalGet = axios.get;
    const requests = [];
    axios.get = async (url, config) => {
        requests.push({ url, params: config.params });
        return { data: {
            data: [{ id: 7, amountCents: 1250, transactionFeeCents: 25, totalAmountCents: 1275, status: 'completed', paymentMethod: 'ideal', anonymous: true, donorName: 'Dana Donateur', donorEmail: 'dana@example.com', message: 'Bericht voor de organisatie', studentName: 'Sam Student', createdAt: '2026-11-20T12:00:00+00:00' }],
            totals: { completedCents: 1250, completedFeeCents: 25, completedPaymentCents: 1275, completedCount: 1 }, prev_page_url: null, next_page_url: '/account/donaties?page=2',
        } };
    };
    after(t, () => { axios.get = originalGet; });
    const hidden = mount(t, AccountDashboard, { qr: accountData({ canManage: true }) });
    assert.equal(descendants(hidden.root, element => element.type === 'button' && text(element) === 'Donaties').length, 0);
    const endpoints = { ...accountData().endpoints, donations: '/account/donaties' };
    const { root } = mount(t, AccountDashboard, { qr: accountData({ canViewDonations: true, endpoints }) });
    assert.equal(requests.length, 0);

    await clickButton(root, 'Donaties');
    await flushUpdates();

    assert.deepEqual(requests, [{ url: '/account/donaties', params: {} }]);
    assert.match(text(root), /Totaal donaties€\s*12,50/);
    assert.match(text(root), /Kostenbijdragen€\s*0,25/);
    assert.match(text(root), /Totaal betaald€\s*12,75/);
    assert.match(text(root), /Betaalbedrag€\s*12,75/);
    assert.match(text(root), /Kostenbijdrage€\s*0,25/);
    assert.match(text(root), /Dana Donateur \(anoniem op de site\)/);
    assert.match(text(root), /dana@example\.com/);
    assert.match(text(root), /Sam Student/);
    assert.match(text(root), /Bericht voor de organisatie/);
    assert.match(text(root), /Betaald/);

    field(root, 'Status').props.onChange({ target: { value: 'failed' } });
    await flushUpdates();
    await clickButton(root, 'Volgende');
    await flushUpdates();

    assert.deepEqual(requests.slice(1), [
        { url: '/account/donaties', params: { status: 'failed' } },
        { url: '/account/donaties?page=2', params: {} },
    ]);
});

test('the full ranking tab loads all students only when an authorized organizer opens it', async (t) => {
    const students = Array.from({ length: 7 }, (_, index) => ({
        id: index + 1, name: `Deelnemer ${index + 1}`, rank: index + 1, raisedCents: index === 6 ? 0 : 10000 - index * 1000,
    }));
    const flow = browser(t, () => rankingResponse(students));
    const endpoints = { ...accountData().endpoints, studentRanking: '/account/studenten/ranglijst' };
    const { root } = mount(t, AccountDashboard, { qr: accountData({ canViewStudentRanking: true, endpoints }) });

    assert.deepEqual(descendants(root, element => element.props.role === 'tab').map(text), ['Algemeen', 'Ranglijst']);
    assert.equal(flow.requests.length, 0);
    await clickButton(root, 'Ranglijst');
    await flushUpdates();

    assert.match(text(root), /Ranglijst studenten/);
    assert.match(text(root), /Deelnemer 7/);
    assert.equal(descendants(withClass(root, 'student-ranking')[0], element => element.type === 'li').length, 7);
    assert.deepEqual(flow.requests.map(request => request.url), ['/account/studenten/ranglijst']);
    await clickButton(root, 'Algemeen');
    await clickButton(root, 'Ranglijst');
    assert.equal(flow.requests.length, 1);
});

test('the actual account page renders the student dashboard with its personal total and Discord details', async (t) => {
    const flow = browser(t, () => response(1250));
    window.location = { hash: '', pathname: '/account', search: '' };
    const qr = accountData({
        mode: 'account', authenticated: true, personalFundraising: { goalCents: 50000, raisedCents: 1250 },
        account: { name: 'Lisa Jansen', email: 'lisa@example.com', role: 'student', discordCode: 'ABCD2345', discordLinked: true },
    });
    const { root } = mount(t, QrPage, { qr, page: { name: 'qr' }, event: donationPageData().event, links: {} });
    await flushUpdates();

    assert.match(text(root), /Persoonlijke donatieteller/);
    assert.match(text(root), /€\s*12,50/);
    assert.match(text(root), /ABCD2345/);
    assert.match(text(root), /Gekoppeld aan Discord/);
    assert.deepEqual(flow.requests.map(request => request.url), ['/account/donations/total']);
    assert.equal(withClass(root, 'student-ranking').length, 0);
});

test('the actual organization account page exposes the protected ranking through its dashboard tab', async (t) => {
    browser(t, () => rankingResponse(initialRanking));
    window.location = { hash: '', pathname: '/account', search: '' };
    const qr = accountData({
        mode: 'account', authenticated: true, canViewStudentRanking: true,
        account: { name: 'Organisatie', email: 'organisatie@example.com', role: 'organisatie' },
        endpoints: { ...accountData().endpoints, studentRanking: '/account/studenten/ranglijst' },
    });
    const { root } = mount(t, QrPage, { qr, page: { name: 'qr' }, event: donationPageData().event, links: {} });

    await clickButton(root, 'Ranglijst');
    await flushUpdates();

    assert.match(text(root), /Ranglijst studenten/);
    assert.match(text(root), /Lisa Jansen/);
});

test('QR selection shows only one code and labels the attendance QR as private', async (t) => {
    const { root } = mount(t, AccountQrCodes, { codes: {
        donation: { url: '/studenten/doneren/public', image: 'data:image/svg+xml;base64,personal' },
        website: { url: '/', image: 'data:image/svg+xml;base64,website' },
        attendance: { url: '/aanwezigheid#token=private', image: 'data:image/svg+xml;base64,private' },
    } });

    assert.equal(descendants(root, element => element.type === 'img')[0].props.src, 'data:image/svg+xml;base64,personal');
    assert.equal(descendants(root, element => element.type === 'img').length, 1);
    await clickButton(root, 'Aanwezigheid');

    assert.equal(descendants(root, element => element.type === 'img').length, 1);
    assert.equal(descendants(root, element => element.type === 'img')[0].props.src, 'data:image/svg+xml;base64,private');
    assert.match(text(root), /aanwezigheids-QR is privé/);
    assert.doesNotMatch(text(root), /Bekijk mijn pagina/);
});

for (const [key, index, target] of [
    ['ArrowRight', 0, 1], ['ArrowRight', 1, 0], ['ArrowLeft', 0, 1], ['Home', 1, 0], ['End', 0, 1],
]) test(`section navigation handles ${key} from tab ${index} and moves focus to tab ${target}`, (t) => {
    const selected = [];
    const { root } = mount(t, SectionTabs, {
        id: 'test', label: 'Onderdeel kiezen', modelValue: 'general',
        items: [{ id: 'general', label: 'Algemeen' }, { id: 'website', label: 'Websitebeheer' }],
        'onUpdate:modelValue': id => selected.push(id),
    });
    const tabs = descendants(root, element => element.props.role === 'tab');
    let focused = false;
    let prevented = false;
    tabs[target].focus = () => { focused = true; };

    tabs[index].props.onKeydown({ key, preventDefault: () => { prevented = true; }, currentTarget: { parentElement: { querySelectorAll: () => tabs } } });

    assert.deepEqual(selected, [target === 0 ? 'general' : 'website']);
    assert.equal(focused, true);
    assert.equal(prevented, true);
});

const studentThemes = {
    rose: { label: 'Framboos', accent: '#e11d48', tint: '#fff1f2' },
    red: { label: 'Rood', accent: '#ef4444', tint: '#fef2f2' },
    orange: { label: 'Oranje', accent: '#f97316', tint: '#fff7ed' },
    amber: { label: 'Amber', accent: '#f59e0b', tint: '#fffbeb' },
    yellow: { label: 'Geel', accent: '#facc15', tint: '#fefce8' },
    lime: { label: 'Limoen', accent: '#84cc16', tint: '#f7fee7' },
    green: { label: 'Groen', accent: '#22c55e', tint: '#f0fdf4' },
    emerald: { label: 'Smaragd', accent: '#10b981', tint: '#ecfdf5' },
    teal: { label: 'Turquoise', accent: '#14b8a6', tint: '#f0fdfa' },
    cyan: { label: 'Cyaan', accent: '#06b6d4', tint: '#ecfeff' },
    sky: { label: 'Hemelsblauw', accent: '#38bdf8', tint: '#f0f9ff' },
    blue: { label: 'Blauw', accent: '#3b82f6', tint: '#eff6ff' },
    indigo: { label: 'Indigo', accent: '#4f46e5', tint: '#eef2ff' },
    violet: { label: 'Lavendel', accent: '#a78bfa', tint: '#f5f3ff' },
    purple: { label: 'Paars', accent: '#a855f7', tint: '#faf5ff' },
    fuchsia: { label: 'Fuchsia', accent: '#d946ef', tint: '#fdf4ff' },
    pink: { label: 'Roze', accent: '#f472b6', tint: '#fdf2f8' },
    slate: { label: 'Leigrijs', accent: '#64748b', tint: '#f1f5f9' },
    white: { label: 'Wit', accent: '#ffffff', tint: '#f8fafc' },
    black: { label: 'Zwart', accent: '#000000', tint: '#f1f5f9' },
};
const studentPage = { id: 7, name: 'Lisa Jansen', bio: 'Ik doe mee om wensen waar te maken.', theme: 'rose', customColor: null, goalCents: 50000, url: '/studenten/7' };

function participantsData() {
    return {
        students: [
            { ...studentPage, raisedCents: 2500 },
            { id: 8, name: 'Zoë de Vries', bio: '', theme: 'blue', url: '/studenten/8', raisedCents: 0 },
            { id: 9, name: 'Anna Bakker', bio: 'Samen maken we het verschil.', theme: 'green', url: '/studenten/9', raisedCents: 55000 },
        ],
        ranking: [{ id: 9, name: 'Anna Bakker', rank: 1, raisedCents: 55000 }, ...initialRanking.map(student => ({ ...student, rank: 2 }))],
        themes: studentThemes, goalCents: 50000, endpoint: '/donations/students', rankingEndpoint: '/donations/students/top',
    };
}

function publicStudentData() {
    return {
        event: { ...donationPageData().event, studentPageThemes: studentThemes },
        qr: {
            mode: 'donation', authenticated: false, studentPage, studentId: 7, studentToken: null,
            personalFundraising: { goalCents: 50000, raisedCents: 2500 },
            personalDonationTotalUrl: '/studenten/7/totaal', donateUrl: 'https://wensstichtingdrenthe.nl/doneren',
        },
        links: { donationStore: '/doneren', participants: '/deelnemers' },
    };
}

test('a public student page without a QR token locks the donation to that student account', async (t) => {
    const sent = [];
    const { root, submit: donate } = donationForm(t, async (url, payload) => {
        sent.push(payload);
        return { data: { checkoutUrl: 'https://www.mollie.com/checkout/student' } };
    }, { fixedStudentId: 7, studentName: 'Lisa Jansen' });

    await donate();

    assert.equal(descendants(root, element => element.props.id === 'donation-student').length, 0);
    assert.equal(sent[0].studentId, 7);
    assert.equal('student' in sent[0], false);
    assert.match(text(root), /Steun de actie van Lisa Jansen/);
});

test('the separate participants page renders the existing top five and all students, not the homepage', async () => {
    const data = participantsData();
    const event = {
        ...donationPageData().event, title: ['24 uur samen.', '1 goed doel.'], introduction: 'Samen voor het goede doel.',
        images: { ...donationPageData().event.images, livestream: '/livestream.png' },
        startsAt: '2026-12-16T10:00:00+01:00', endsAt: '2026-12-17T10:00:00+01:00',
        location: { name: 'DCTerra', city: 'Emmen', street: 'Van Schaikweg 98', postcode: '7811 KL' },
        stream: { live: false }, schedule: [], highlights: [], sponsorTiers: [], sponsorBenefits: [],
        studentPageThemes: studentThemes, studentFundraising: { goalCents: 50000 },
    };
    const props = {
        event, page: { name: 'participants', heading: 'Ontmoet onze deelnemers.', students: data.students, studentRanking: data.ranking },
        links: {
            ...donationPageData().links, students: data.endpoint, studentRanking: data.rankingEndpoint,
            donations: '/doneren', challenges: '/challenges', program: '/programma', sponsors: '/sponsoren', livestream: '/livestream',
        },
    };
    const html = await renderToString(createSSRApp({ render: () => h(ParticipantsPage, props) }));
    const home = await renderToString(createSSRApp({ render: () => h(HomePage, props) }));
    const participants = html.slice(html.indexOf('id="deelnemers"'));

    assert.match(participants, /Top 5 studenten/);
    assert.match(participants, /Alle studenten/);
    assert.equal((participants.match(/class="student-card /g) || []).length, 3);
    assert.match(participants, /href="\/studenten\/8"/);
    assert.match(participants, /€\s*0/);
    assert.ok(participants.indexOf('student-ranking') < participants.indexOf('students-grid'));
    assert.match(html, /Ontmoet onze deelnemers/);
    assert.doesNotMatch(home, /id="deelnemers"|student-card|student-ranking/);
});

test('the participants list supports accent-insensitive name search, clearing and amount sorting', async (t) => {
    const data = participantsData();
    data.students[0].raisedCents = 75000;
    data.ranking = [{ ...initialRanking[0], raisedCents: 75000 }, { ...data.ranking[0], rank: 2 }];
    browser(t, url => rankingResponse(url.endsWith('/top') ? data.ranking : data.students));
    const { root } = mount(t, StudentsSection, data);
    await flushUpdates();
    const names = () => withClass(root, 'student-card').map(card => text(descendants(card, element => element.type === 'h3')[0]));

    assert.deepEqual(names(), ['Anna Bakker', 'Lisa Jansen', 'Zoë de Vries']);
    field(root, 'Zoek een student').props['onUpdate:modelValue']('zoe');
    await nextTick();
    assert.deepEqual(names(), ['Zoë de Vries']);
    assert.match(text(root), /1 van 3 studenten/);

    field(root, 'Zoek een student').props['onUpdate:modelValue']('bestaat niet');
    await nextTick();
    assert.match(text(root), /Geen studenten gevonden/);
    await clickButton(root, 'Zoekopdracht wissen');
    field(root, 'Sorteren op').props['onUpdate:modelValue']('raised');
    await nextTick();

    assert.deepEqual(names(), ['Lisa Jansen', 'Anna Bakker', 'Zoë de Vries']);
    assert.equal(withClass(root, 'student-progress-track')[0].children[0].props.style.width, '100%');
    assert.equal(withClass(root, 'student-progress-track')[2].children[0].props.style.width, '0%');
});

test('an empty participants list does not invent students and explains when they will appear', async (t) => {
    browser(t, () => rankingResponse([]));
    const { root } = mount(t, StudentsSection, { ...participantsData(), students: [], ranking: [] });
    await flushUpdates();

    assert.match(text(root), /zodra hun deelname is goedgekeurd/);
    assert.equal(withClass(root, 'student-card').length, 0);
    assert.match(text(root), /0 van 0 studenten/);
});

test('participants refresh their story, colour and amount while retaining the search and recovering offline', async (t) => {
    const data = participantsData();
    let updated = data.students;
    let offline = false;
    const flow = browser(t, url => {
        if (url.endsWith('/top')) return rankingResponse(data.ranking);
        if (offline) throw new Error('Offline');
        return rankingResponse(updated);
    });
    const { root } = mount(t, StudentsSection, data);
    const refresh = async () => {
        await Promise.all([...flow.timers.values()].map(timer => timer.callback()));
        await flushUpdates();
    };
    await flushUpdates();
    field(root, 'Zoek een student').props['onUpdate:modelValue']('lisa');
    await nextTick();
    updated = [{ ...studentPage, bio: 'Mijn nieuwe verhaal.', theme: 'blue', raisedCents: 4000 }];
    offline = true;
    await refresh();
    assert.match(text(root), /laatst bekende gegevens/);
    assert.match(text(withClass(root, 'student-card')[0]), /€\s*25/);

    offline = false;
    await refresh();

    assert.equal(field(root, 'Zoek een student').value, 'lisa');
    assert.match(text(withClass(root, 'student-card')[0]), /Mijn nieuwe verhaal/);
    assert.match(text(withClass(root, 'student-card')[0]), /€\s*40/);
    assert.equal(withClass(root, 'student-card')[0].props.style['--student-accent'], '#3b82f6');
    assert.doesNotMatch(text(root), /laatst bekende gegevens/);
    assert.ok([...flow.timers.values()].every(timer => timer.delay === 10000));
});

test('participants never overlap refreshes and dispose their polling when leaving the participants page', async (t) => {
    let finish;
    const data = participantsData();
    const flow = browser(t, url => url.endsWith('/top')
        ? rankingResponse(data.ranking) : new Promise(resolve => { finish = resolve; }));
    const { root, unmount } = mount(t, StudentsSection, data);
    await Promise.all([...flow.timers.values()].map(timer => timer.callback()));

    assert.equal(flow.requests.filter(request => request.url === data.endpoint).length, 1);
    const refresh = [...flow.timers.values()].at(-1).callback;
    unmount();
    finish(rankingResponse([]));
    await flushUpdates();
    await refresh();

    assert.equal(flow.timers.size, 0);
    assert.equal(flow.requests.filter(request => request.url === data.endpoint).length, 1);
    assert.equal(withClass(root, 'student-card').length, 0);
});

test('students get a page editing tab beside General and keep their draft when switching tabs', async (t) => {
    browser(t, () => response(2500));
    const { root } = mount(t, AccountDashboard, { qr: accountData({
        studentPage, studentPageThemes: studentThemes, personalFundraising: { goalCents: 50000, raisedCents: 2500 },
        endpoints: { ...accountData().endpoints, studentPageUpdate: '/account/pagina' },
    }) });

    assert.deepEqual(descendants(root, element => element.props.role === 'tab').map(text), ['Algemeen', 'Pagina aanpassen']);
    await clickButton(root, 'Pagina aanpassen');
    field(root, 'Over mij en mijn actie').props['onUpdate:modelValue']('Mijn conceptverhaal.');
    field(root, 'Blauw').props['onUpdate:modelValue']('blue');
    await nextTick();
    assert.match(text(withClass(root, 'student-card')[0]), /Mijn conceptverhaal/);
    assert.equal(withClass(root, 'student-card')[0].props.style['--student-accent'], '#3b82f6');
    await clickButton(root, 'Algemeen');
    await clickButton(root, 'Pagina aanpassen');

    assert.equal(field(root, 'Over mij en mijn actie').value, 'Mijn conceptverhaal.');
    assert.equal(descendants(root, element => element.props.id === 'account-panel-student-page')[0].props.hidden, false);
});

test('a non-student account never sees the page editing tab even if page data is supplied', (t) => {
    const { root } = mount(t, AccountDashboard, { qr: accountData({
        studentPage, account: { name: 'Organisatie', role: 'organisatie' },
    }) });

    assert.deepEqual(descendants(root, element => element.props.role === 'tab').map(text), ['Algemeen']);
    assert.equal(withClass(root, 'student-page-editor').length, 0);
});

function pageEditor(t, patch) {
    browser(t, () => response(0));
    const originalPatch = axios.patch;
    axios.patch = patch;
    after(t, () => { axios.patch = originalPatch; });
    const saved = [];
    const { root } = mount(t, AccountStudentPage, {
        studentPage, themes: studentThemes, fundraising: { goalCents: 50000, raisedCents: 2500 },
        endpoint: '/account/pagina', onSaved: page => saved.push(page),
    });

    return { root, saved };
}

test('the editor saves the chosen theme, bio and goal and announces the saved public page', async (t) => {
    const sent = [];
    const updated = { ...studentPage, bio: 'Mijn opgeslagen verhaal.', theme: 'green' };
    const { root, saved } = pageEditor(t, async (url, payload) => {
        sent.push({ url, payload });
        return { data: { message: 'Je pagina is aangepast.', studentPage: updated } };
    });
    field(root, 'Over mij en mijn actie').props['onUpdate:modelValue'](updated.bio);
    field(root, 'Groen').props['onUpdate:modelValue']('green');
    await nextTick();

    await submit(root);

    assert.deepEqual(sent, [{ url: '/account/pagina', payload: { bio: updated.bio, theme: 'green', customColor: null, goalCents: 50000 } }]);
    assert.deepEqual(saved, [updated]);
    assert.match(text(root), /Je pagina is aangepast/);
    assert.equal(descendants(root, element => element.type === 'a' && text(element) === 'Bekijk mijn pagina')[0].props.href, '/studenten/7');
});

test('named colour tiles show the exact HEX value and keep that same colour in the card, progress and donation button', async (t) => {
    const { root } = pageEditor(t, async () => {});

    assert.equal(withClass(root, 'student-color-option').length, Object.keys(studentThemes).length);
    assert.match(text(root), /20 standaardkleuren/);
    assert.doesNotMatch(text(root), /Jouw gekozen kleur/);
    for (const [key, option] of Object.entries(studentThemes)) {
        field(root, option.label).props['onUpdate:modelValue'](key);
        await nextTick();

        const selected = withClass(root, 'student-color-option--selected');
        assert.equal(selected.length, 1);
        assert.match(text(selected[0]), new RegExp(option.label));
        assert.match(text(selected[0]), new RegExp(option.accent.toUpperCase()));
        assert.equal(selected[0].props.style['--student-accent'], option.accent);
        assert.equal(field(root, option.label).props['aria-label'], `${option.label}, ${option.accent.toUpperCase()}`);
        assert.equal(withClass(root, 'student-card')[0].props.style['--student-accent'], option.accent);
        assert.equal(withClass(root, 'student-card')[0].props.style['--student-progress'], option.accent);
        assert.equal(withClass(root, 'student-button-preview')[0].props.style['--student-accent'], option.accent);
        assert.equal(field(root, 'HEX-kleurcode').value, option.accent);
    }
});

test('the colour picker previews any custom colour and saves the exact goal in cents', async (t) => {
    const sent = [];
    const updated = { ...studentPage, customColor: '#f3a219', goalCents: 75025 };
    const { root, saved } = pageEditor(t, async (url, payload) => {
        sent.push(payload);
        return { data: { message: 'Je pagina is aangepast.', studentPage: updated } };
    });
    field(root, 'Kleurenkiezer').props.onInput({ target: { value: '#f3a219' } });
    field(root, 'Mijn streefbedrag in euro').props['onUpdate:modelValue']('750.25');
    await nextTick();

    const card = withClass(root, 'student-card')[0];
    assert.equal(card.props.style['--student-accent'], '#f3a219');
    assert.equal(card.props.style['--student-progress'], '#f3a219');
    assert.equal(withClass(root, 'student-color-option--selected').length, 0);
    assert.equal(withClass(root, 'student-button-preview')[0].props.style['--student-accent'], '#f3a219');
    assert.match(text(card), /750,25/);
    assert.equal(field(root, 'HEX-kleurcode').value, '#f3a219');
    await submit(root);

    assert.deepEqual(sent, [{ theme: 'rose', bio: studentPage.bio, customColor: '#f3a219', goalCents: 75025 }]);
    assert.deepEqual(saved, [updated]);
});

test('the editor accepts a typed HEX colour and returning to a preset clears the custom colour', async (t) => {
    const sent = [];
    const { root } = pageEditor(t, async (url, payload) => {
        sent.push(payload);
        return { data: { message: 'Opgeslagen.', studentPage: { ...studentPage, ...payload } } };
    });
    field(root, 'Eigen kleur').props['onUpdate:modelValue']('custom');
    field(root, 'HEX-kleurcode').props['onUpdate:modelValue']('#ffffff');
    await nextTick();
    assert.equal(withClass(root, 'student-card')[0].props.style['--student-accent'], '#ffffff');
    await submit(root);

    field(root, 'Blauw').props['onUpdate:modelValue']('blue');
    await nextTick();
    assert.equal(withClass(root, 'student-card')[0].props.style['--student-accent'], '#3b82f6');
    assert.equal(field(root, 'HEX-kleurcode').value, '#3b82f6');
    await submit(root);

    assert.equal(sent[0].customColor, '#ffffff');
    assert.equal(sent[1].customColor, null);
    assert.equal(sent[1].theme, 'blue');
});

for (const value of ['', '0', '0.01', '499.99', '-25', '1.005', '42949672.96']) test(`invalid goal ${JSON.stringify(value)} is not rounded or submitted`, async (t) => {
    let calls = 0;
    const { root } = pageEditor(t, async () => { calls++; });
    field(root, 'Mijn streefbedrag in euro').props['onUpdate:modelValue'](value);
    await nextTick();
    await submit(root);

    assert.equal(calls, 0);
    assert.match(text(root), /Vul een streefbedrag in/);
    assert.equal(field(root, 'Mijn streefbedrag in euro').value, value);
});

test('invalid custom colour input stays visible with an error and is never submitted or applied as CSS', async (t) => {
    let calls = 0;
    const { root } = pageEditor(t, async () => { calls++; });
    field(root, 'Eigen kleur').props['onUpdate:modelValue']('custom');
    field(root, 'HEX-kleurcode').props['onUpdate:modelValue']('red; background:url(javascript:alert(1))');
    await nextTick();
    await submit(root);

    assert.equal(calls, 0);
    assert.match(text(root), /Vul een geldige kleurcode in/);
    assert.equal(withClass(root, 'student-card')[0].props.style['--student-accent'], '#e11d48');
});

test('lowering and raising a goal immediately updates the existing account counter without reloading or changing raised donations', async (t) => {
    browser(t, () => response(60000));
    const originalPatch = axios.patch;
    axios.patch = async (url, payload) => ({ data: { message: 'Je pagina is aangepast.', studentPage: { ...studentPage, ...payload } } });
    after(t, () => { axios.patch = originalPatch; });
    const { root } = mount(t, AccountDashboard, { qr: accountData({
        studentPage, studentPageThemes: studentThemes, personalFundraising: { goalCents: 75000, raisedCents: 60000 },
        endpoints: { ...accountData().endpoints, studentPageUpdate: '/account/pagina' },
    }) });
    await flushUpdates();
    await clickButton(root, 'Pagina aanpassen');
    field(root, 'Mijn streefbedrag in euro').props['onUpdate:modelValue']('500');
    await nextTick();
    await submit(root);
    await clickButton(root, 'Algemeen');

    const counter = withClass(root, 'donation-counter')[0];
    assert.match(text(counter), /van €\s*500/);
    assert.match(text(withClass(counter, 'counter-total')[0]), /€\s*600/);
    assert.match(text(counter), /Doel behaald/);
    assert.equal(descendants(counter, element => element.props.role === 'progressbar')[0].props['aria-valuenow'], 100);

    await clickButton(root, 'Pagina aanpassen');
    field(root, 'Mijn streefbedrag in euro').props['onUpdate:modelValue']('1500');
    await nextTick();
    await submit(root);
    await clickButton(root, 'Algemeen');

    assert.match(text(counter), /van €\s*1\.500/);
    assert.match(text(withClass(counter, 'counter-total')[0]), /€\s*600/);
    assert.doesNotMatch(text(counter), /Doel behaald/);
    assert.equal(descendants(counter, element => element.props.role === 'progressbar')[0].props['aria-valuenow'], 40);
});

test('public participant cards use each students own goal and saved custom colour rather than the shared default', (t) => {
    const { root } = mount(t, StudentCard, {
        student: { ...studentPage, customColor: '#abcdef', goalCents: 25000, raisedCents: 12500 },
        themes: studentThemes, goalCents: 50000,
    });

    assert.equal(withClass(root, 'student-card')[0].props.style['--student-accent'], '#abcdef');
    assert.match(text(root), /van €\s*250/);
    assert.equal(descendants(root, element => element.props.role === 'progressbar')[0].props['aria-valuenow'], 50);
});

test('a failed page save retains the draft and validation messages and can be retried', async (t) => {
    let rejected = true;
    const { root, saved } = pageEditor(t, async () => {
        if (rejected) throw { response: { status: 422, data: { errors: { bio: ['Schrijf een bio van maximaal 1.000 tekens.'] } } } };
        return { data: { message: 'Je pagina is aangepast.', studentPage: { ...studentPage, bio: 'Mijn concept.' } } };
    });
    field(root, 'Over mij en mijn actie').props['onUpdate:modelValue']('Mijn concept.');
    await nextTick();
    await submit(root);

    assert.match(text(root), /Schrijf een bio van maximaal 1.000 tekens/);
    assert.equal(field(root, 'Over mij en mijn actie').value, 'Mijn concept.');
    assert.deepEqual(saved, []);
    rejected = false;
    await submit(root);

    assert.equal(saved.length, 1);
    assert.doesNotMatch(text(root), /Schrijf een bio van maximaal 1.000 tekens/);
});

test('the editor does not submit twice while a save is pending and preserves a draft after a network error', async (t) => {
    let finish;
    let calls = 0;
    const { root, saved } = pageEditor(t, () => {
        calls++;
        return new Promise((resolve, reject) => { finish = reject; });
    });
    const pending = submit(root);
    await submit(root);
    assert.equal(calls, 1);
    finish(new Error('Offline'));
    await pending;

    assert.match(text(root), /Je pagina kon niet worden opgeslagen/);
    assert.equal(field(root, 'Over mij en mijn actie').value, studentPage.bio);
    assert.deepEqual(saved, []);
});

test('the actual public student page shows its story, locks the recipient and polls the public personal meter', async (t) => {
    const data = publicStudentData();
    data.qr.studentPage = { ...studentPage, customColor: '#ffffff', goalCents: 25000 };
    data.qr.personalFundraising.goalCents = 25000;
    const flow = browser(t, () => response(3500));
    window.location = { hash: '', pathname: '/studenten/7', search: '' };
    const { root } = mount(t, QrPage, { ...data, page: { name: 'qr' } });
    await flushUpdates();

    assert.match(text(root), /Ik doe mee om wensen waar te maken/);
    assert.match(text(root), /Opgehaald door Lisa Jansen/);
    assert.match(text(withClass(root, 'counter-total')[0]), /€\s*35/);
    assert.equal(descendants(root, element => element.props.id === 'donation-student').length, 0);
    assert.deepEqual(flow.requests.map(request => request.url), ['/studenten/7/totaal']);
    assert.equal(withClass(root, 'student-ranking').length, 0);
    assert.equal(descendants(root, element => element.type === 'a' && element.props.href === '/deelnemers').length, 1);
    assert.equal(withClass(root, 'student-donation-page')[0].props.style['--student-accent'], '#ffffff');
    assert.match(text(withClass(root, 'donation-counter')[0]), /van €\s*250/);
});

test('without online payments the personal page clearly explains that foundation donations are not counted automatically', async (t) => {
    browser(t, () => response(0));
    const data = publicStudentData();
    delete data.links.donationStore;
    const { root } = mount(t, StudentDonationPage, data);
    await flushUpdates();

    assert.equal(descendants(root, element => element.type === 'form').length, 0);
    assert.match(text(root), /niet automatisch aan de persoonlijke of algemene teller toegevoegd/);
    assert.equal(descendants(root, element => element.type === 'a' && text(element) === 'Doneer via het goede doel')[0].props.href, data.qr.donateUrl);
});

test('student stories and names are escaped in both public cards and personal pages and unknown themes use the safe default', async () => {
    const student = { ...studentPage, name: '<script>alert("name")</script>', bio: '<img src=x onerror=alert("bio")>', theme: 'red; background:url(javascript:alert(1))' };
    const data = publicStudentData();
    const card = await renderToString(createSSRApp({ render: () => h(StudentCard, { student, themes: studentThemes, goalCents: 50000 }) }));
    const page = await renderToString(createSSRApp({ render: () => h(StudentDonationPage, { ...data, qr: { ...data.qr, studentPage: student } }) }));

    for (const html of [card, page]) {
        assert.match(html, /&lt;script&gt;/);
        assert.match(html, /&lt;img src=x/);
        assert.doesNotMatch(html, /<script>|<img src=x|javascript:/);
        assert.match(html, /--student-accent:#e11d48/);
    }
});

function flyerBrowser(t, fails = false) {
    const previousImage = globalThis.Image;
    const previousDocument = globalThis.document;
    const originalCreate = URL.createObjectURL;
    const originalRevoke = URL.revokeObjectURL;
    const released = [];
    const state = { fails };
    globalThis.Image = class {
        naturalWidth = 1024;
        naturalHeight = 1536;
        set src(source) { queueMicrotask(() => state.fails ? this.onerror() : this.onload()); }
    };
    globalThis.document = {
        createElement: () => ({
            getContext: () => ({ drawImage() {}, fillRect() {} }),
            toBlob: callback => callback(new Blob(['flyer'], { type: 'image/png' })),
        }),
    };
    URL.createObjectURL = () => 'blob:personal-flyer';
    URL.revokeObjectURL = value => released.push(value);
    after(t, () => {
        globalThis.Image = previousImage;
        globalThis.document = previousDocument;
        URL.createObjectURL = originalCreate;
        URL.revokeObjectURL = originalRevoke;
    });
    return { state, released };
}

const personalFlyer = { templateUrl: '/flyer.png', donationCode: { url: '/studenten/doneren/public', image: 'data:image/svg+xml;base64,personal' } };

test('the flyer preview and download use the generated personal PNG and release it after leaving', async (t) => {
    const flow = flyerBrowser(t);
    const { root, unmount } = mount(t, PersonalFlyer, { flyer: personalFlyer });
    await flushUpdates();
    await flushUpdates();

    assert.equal(descendants(root, element => element.type === 'img')[0].props.src, 'blob:personal-flyer');
    const download = descendants(root, element => element.props.download)[0];
    assert.equal(download.props.href, 'blob:personal-flyer');
    assert.equal(download.props.download, '24uur-live-persoonlijke-flyer.png');
    assert.equal(descendants(root, element => element.type === 'a' && element.props.href === personalFlyer.donationCode.url).length, 1);
    unmount();
    assert.deepEqual(flow.released, ['blob:personal-flyer']);
});

test('a failed flyer generation shows an error and offers no original QR download, then allows retry', async (t) => {
    const flow = flyerBrowser(t, true);
    const { root } = mount(t, PersonalFlyer, { flyer: personalFlyer });
    await flushUpdates();
    await flushUpdates();

    assert.match(text(root), /kon niet worden geladen/);
    assert.equal(descendants(root, element => element.props.download).length, 0);
    assert.equal(descendants(root, element => element.type === 'img').length, 0);
    flow.state.fails = false;
    await clickButton(root, 'Opnieuw proberen');

    assert.equal(descendants(root, element => element.props.download)[0].props.href, 'blob:personal-flyer');
    assert.doesNotMatch(text(root), /kon niet worden geladen/);
});
