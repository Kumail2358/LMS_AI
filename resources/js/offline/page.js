// The "Offline Work" page. It reads and writes only what the device keeps; sync.js does the sending.

import { allEntries, answer, forget, get, step } from './store.js';
import { call, Refused, root, setUp, sync, Trouble, user } from './sync.js';
import { cents, dayIn, daysBetween, money, nextBookNumber, owed, receiptNumber } from './fees.js';
import { dayName, field, h, look, notice, when } from './dom.js';
import { setStatus } from '../status-button.js';

const place = document.getElementById('offline');
const campuses = JSON.parse(place.dataset.campuses);
// Written in the saved copy of this page, so it only says how the page itself was opened.
let state = document.documentElement.dataset.savedAt || !navigator.onLine ? 'away' : 'back';
let ready, pack, owner, entries, isKept, message;

const go = where => { location.hash = where; };
const people = id => entries.filter(entry => entry.user_id === owner?.id && entry.type === id);
const payments = () => entries.filter(entry => entry.type === 'payment' && entry.counter_id === pack.counter?.id)
    .map(entry => ({ ...entry.data, day: entry.day, made_at: entry.made_at }));
const today = () => dayIn(pack.timezone);

/** The days since the copy was made. A register for a day before that has to wait for the internet. */
const days = (from, to) => {
    const list = [];
    for (let back = 0; back <= Math.min(daysBetween(pack.today, today()), pack.days); back++) {
        const day = new Date(Date.parse(today()) - back * 86400000).toISOString().slice(0, 10);
        if (day >= from && (!to || day <= to)) list.push(day);
    }
    return list;
};

// ── Saving ────────────────────────────────────────────────────────────────────

/** Work on one class and day is one entry, so saving again changes it until it is sent. */
async function save(type, key, name, day, data, seen) {
    const id = [type, key.section_id, key.course_id, key.paper_id, day].join(':');
    await step(async (keep, store) => {
        const old = (await answer(store.getAll())).find(entry => entry.id === id && entry.user_id === owner.id && !entry.sent);
        store.put({
            uuid: old?.uuid ?? crypto.randomUUID(), id, type, ...key, name, day, user_id: owner.id, user_name: owner.name,
            made_at: new Date().toISOString(), version: (old?.version ?? 0) + 1,
            // What the site held when this device last looked, also if the person has saved here since.
            data: { ...data, seen: old ? old.data.seen : seen, replace: old?.data.replace ?? false },
        });
    });
    message = 'Saved on this device.';
    go('waiting');
    await refresh();
    send();
}

const change = (uuid, work) => step(async (keep, store) => {
    const entry = await answer(store.get(uuid));
    if (entry) work(entry, store);
});

async function send(options) {
    try {
        await sync(options);
        state = 'back';
    } catch (error) {
        if (!(error instanceof Trouble || error instanceof Refused)) throw error;
        state = error instanceof Refused ? 'back' : error.message;
    }
    await refresh();
}

// ── Attendance, diary and marks ───────────────────────────────────────────────

// In the order the button goes through them, as in DailyAttendance::STATUSES.
const statuses = { present: ['Present', 'emerald'], late: ['Late', 'amber'], absent: ['Absent', 'red'], excused: ['On leave', 'blue'] };

function statusButton(name, person, current) {
    const button = h('button', { type: 'button', class: 'status-button', 'data-person': person, 'data-cycle': JSON.stringify(Object.keys(statuses)), 'data-statuses': JSON.stringify(statuses) });
    const both = h('div', {}, h('input', { type: 'hidden', name, autocomplete: 'off' }), button);
    setStatus(button, current);
    return both;
}

const dayPicker = (list, day, open) => h('select', { class: `${look.input} pr-9 sm:w-56`, 'aria-label': 'Day', onchange: event => open(event.target.value) },
    list.map(option => h('option', { value: option, selected: option === day }, dayName(option))));

const back = (where, title, text) => h('div', { class: 'flex items-center gap-3' },
    h('a', { href: `#${where}`, class: look.plain }, 'Back'),
    h('div', {}, h('h2', { class: look.title }, title), text && h('p', { class: look.small }, text)));

const list = (title, text, rows) => h('div', { class: 'space-y-4' }, back('', title, text),
    h('div', { class: 'grid sm:grid-cols-2 xl:grid-cols-3 gap-3' }, rows.map(([href, name, note]) =>
        h('a', { href, class: `${look.card} block hover:border-primary` }, h('span', { class: 'block font-bold text-slate-900' }, name), h('span', { class: look.small }, note)))));

function register(id, day) {
    if (!id) return list('Attendance', 'Choose a class.', pack.sections.map(section => [`#register/${section.id}`, section.name, `${section.students.length} students`]));

    const section = pack.sections.find(section => section.id === Number(id));
    const open = section ? days(section.from, section.to) : [];
    if (!open.length) return notice('amber', 'This class has no day that can be marked offline.');
    day = open.includes(day) ? day : open[0];

    const mine = people('register').find(entry => entry.section_id === section.id && entry.day === day && !entry.sent);
    const fromSite = day === pack.today ? section.marked : {};
    const known = student => mine ? [mine.data.status[student.id] ?? 'present', mine.data.remarks[student.id]] : fromSite[student.id] ?? ['present', null];

    return h('form', { class: 'space-y-4', onsubmit: event => {
        event.preventDefault();
        const form = new FormData(event.target), status = {}, remarks = {};
        section.students.forEach(({ id }) => { status[id] = form.get(`status${id}`); remarks[id] = form.get(`note${id}`).trim() || null; });
        save('register', { section_id: section.id }, section.name, day, { date: day, status, remarks }, day === pack.today ? section.seen : '');
    } },
        back('register', section.name, mine ? 'Saved on this device, not sent yet. You can still change it.' : Object.keys(fromSite).length ? 'Already marked. You can correct it.' : 'Not marked yet.'),
        dayPicker(open, day, day => go(`register/${section.id}/${day}`)),
        h('div', { class: 'bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100' }, section.students.map(student => {
            const [current, note] = known(student);
            return h('div', { class: 'px-5 py-3 flex flex-wrap items-center gap-x-5 gap-y-2' },
                h('div', { class: 'flex-1 min-w-40' }, h('p', { class: 'text-sm font-bold text-slate-900' }, student.name), h('p', { class: 'text-xs text-slate-500' }, student.no)),
                statusButton(`status${student.id}`, student.name, current),
                h('input', { name: `note${student.id}`, maxlength: 255, placeholder: 'Note', 'aria-label': `Note for ${student.name}`, value: note ?? '', class: 'w-full sm:w-52 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm' }));
        })),
        h('div', { class: 'flex items-center justify-between gap-4 flex-wrap' },
            h('p', { class: 'text-xs text-slate-500' }, 'Click the button to change it to late, absent, on leave and back to present. Parents hear about an absence only if this reaches the site on the same day.'),
            h('button', { class: look.main, disabled: !section.students.length }, 'Save Register')));
}

function diary(id, day) {
    if (!id) return list('Class Diary', 'Choose a course.', pack.courses.map(course => [`#diary/${course.id}`, course.name, course.written.length ? 'Written today' : 'Not written today']));

    const course = pack.courses.find(course => course.id === Number(id));
    const open = course ? days(course.from) : [];
    if (!open.length) return notice('amber', 'This course has no day that can be written offline.');
    day = open.includes(day) ? day : open[0];

    const mine = people('diary').find(entry => entry.course_id === course.id && entry.day === day && !entry.sent);
    const [classwork, homework] = mine ? [mine.data.classwork, mine.data.homework] : day === pack.today ? course.written : [];
    const box = (name, label, text) => h('label', { class: 'block' }, h('span', { class: look.label }, label), h('textarea', { name, rows: 5, maxlength: 2000, class: look.input }, text ?? ''));

    return h('form', { class: 'space-y-4', onsubmit: event => {
        event.preventDefault();
        const form = new FormData(event.target);
        save('diary', { course_id: course.id }, course.name, day, { date: day, classwork: form.get('classwork').trim() || null, homework: form.get('homework').trim() || null }, day === pack.today ? course.seen : '');
    } },
        back('diary', course.name, mine ? 'Saved on this device, not sent yet. You can still change it.' : 'Students and their parents can read this once it is sent.'),
        dayPicker(open, day, day => go(`diary/${course.id}/${day}`)),
        h('div', { class: `${look.card} grid md:grid-cols-2 gap-4` }, box('classwork', 'Done in class', classwork), box('homework', 'To do at home', homework)),
        h('button', { class: look.main }, 'Save Diary'));
}

function marks(key) {
    if (!key) return list('Exam Marks', 'Choose a paper.', pack.papers.map(paper => [`#marks/${paper.id}-${paper.section_id}`, paper.name, `${paper.exam}, out of ${paper.total}`]));

    const paper = pack.papers.find(paper => `${paper.id}-${paper.section_id}` === key);
    if (!paper) return notice('amber', 'Marks for this paper cannot be entered offline.');
    const mine = people('marks').find(entry => entry.paper_id === paper.id && entry.section_id === paper.section_id && !entry.sent);
    const known = ({ id }) => mine ? [mine.data.marks[id], Boolean(mine.data.absent[id])] : [paper.entered[id], paper.entered[id] === null];

    return h('form', { class: 'max-w-3xl space-y-4', onsubmit: event => {
        event.preventDefault();
        const form = new FormData(event.target), marks = {}, absent = {};
        paper.students.forEach(({ id }) => {
            if (form.get(`absent${id}`)) absent[id] = 1;
            else if (form.get(`marks${id}`) !== '') marks[id] = Number(form.get(`marks${id}`));
        });
        // The day is left out, because a paper has one set of marks.
        save('marks', { paper_id: paper.id, section_id: paper.section_id }, `${paper.name}, ${paper.exam}`, null, { marks, absent, listed: paper.students.map(({ id }) => id) }, paper.seen);
    } },
        back('marks', paper.name, `${paper.exam}, out of ${paper.total}.${mine ? ' Saved on this device, not sent yet. You can still change it.' : ''}`),
        h('div', { class: 'bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100' }, paper.students.map(student => {
            const [mark, absent] = known(student);
            return h('div', { class: 'px-5 py-3 flex items-center gap-5' },
                h('div', { class: 'flex-1' }, h('p', { class: 'text-sm font-bold text-slate-900' }, student.name), h('p', { class: 'text-xs text-slate-500' }, student.no)),
                h('label', { class: 'flex items-center gap-1.5 text-xs font-semibold text-slate-600' }, h('input', { type: 'checkbox', name: `absent${student.id}`, value: 1, checked: absent, class: 'rounded border-slate-300 text-primary focus:ring-primary' }), 'Absent'),
                h('input', { type: 'number', name: `marks${student.id}`, min: 0, max: paper.total, step: 0.01, value: mark ?? '', 'aria-label': `Marks for ${student.name}`, class: 'w-28 text-center bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm' }));
        })),
        h('div', { class: 'flex items-center justify-between gap-4 flex-wrap' },
            h('p', { class: 'text-xs text-slate-500' }, 'An empty box means not marked yet. Tick Absent for a student who missed the paper.'),
            h('button', { class: look.main }, 'Save Marks')));
}

// ── Fees ──────────────────────────────────────────────────────────────────────

const rupees = amount => money(pack.currency, amount);
const due = student => owed(student, payments(), pack.today, today());
const sum = bills => bills.reduce((total, bill) => total + bill.owed, 0);

function fees(id) {
    const { counter } = pack;
    if (!counter || counter.stopped) return notice('amber', 'This computer does not take fees offline.');
    if (daysBetween(pack.today, today()) < 0) return notice('red', `The clock of this computer is wrong. It says ${dayName(today())}, but this copy was made on ${dayName(pack.today)}. Correct the clock first.`);

    const student = counter.students.find(student => student.id === Number(id));
    if (student) return checkout(student);

    const found = h('div', { class: 'grid sm:grid-cols-2 xl:grid-cols-3 gap-3' });
    const find = text => {
        const words = text.trim().toLowerCase();
        const matches = words ? counter.students.filter(student => [student.name, student.no, student.parents, ...student.bills.map(bill => bill.no)].some(part => part?.toLowerCase().includes(words))) : [];
        found.replaceChildren(...matches.slice(0, 20).map(student => {
            const total = sum(due(student));
            return h('a', { href: `#fees/${student.id}`, class: `${look.card} flex items-center justify-between gap-3 hover:border-primary` },
                h('span', { class: 'min-w-0' }, h('span', { class: 'block font-bold text-slate-900' }, student.name), h('span', { class: 'block text-xs text-slate-500' }, [student.no, student.class].filter(Boolean).join(' • ')), h('span', { class: 'block text-xs text-slate-500' }, student.parents)),
                h('span', { class: `text-sm font-bold whitespace-nowrap ${total ? 'text-red-600' : 'text-emerald-600'}` }, rupees(total)));
        }));
        if (words && !matches.length) found.append(h('p', { class: look.small }, 'No student found.'));
        if (matches.length > 20) found.append(h('p', { class: look.small }, 'Showing the first 20. Type more of the name.'));
    };
    const taken = payments().filter(payment => !payment.cancelled && payment.day === today());
    const cash = taken.filter(payment => payment.method === 'cash').reduce((total, payment) => total + cents(payment.amount), 0);

    return h('div', { class: 'space-y-4' },
        back('', 'Collect Fees Offline', `${counter.name}, ${counter.campus}. Dues are from ${when(pack.made_at)}.`),
        state === 'back' && notice('blue', 'The internet is working, so the ', h('a', { href: `${root}admin/fee-checkout`, class: 'font-bold underline' }, 'normal fee checkout'), ' is better: it always has the latest dues.'),
        h('input', { type: 'search', class: look.input, autofocus: true, 'aria-label': 'Find a student', placeholder: 'Student, admission no, parent name or phone, or challan no', oninput: event => find(event.target.value) }),
        found,
        taken.length > 0 && h('p', { class: look.small }, `Taken today and not on the site yet: ${taken.length} ${taken.length === 1 ? 'payment' : 'payments'}, ${rupees(cash)} of it in cash.`));
}

function checkout(student) {
    const { counter } = pack, bills = due(student);
    const family = counter.students.filter(other => other !== student && other.family.some(id => student.family.includes(id)))
        .map(other => [other, sum(due(other))]).filter(([, total]) => total);
    const others = family.length > 0 && h('p', { class: look.small }, 'Same family: ', family.map(([other, total]) => h('a', { href: `#fees/${other.id}`, class: 'text-primary font-bold hover:underline mr-3' }, `${other.name} (${rupees(total)})`)));
    const head = back('fees', student.name, [student.no, student.class].filter(Boolean).join(' • '));
    if (!bills.length) return h('div', { class: 'space-y-4' }, head, notice('emerald', 'Nothing to pay.'), others);

    const total = h('span', { class: 'text-3xl font-black', 'aria-live': 'polite' });
    const rest  = h('p', { class: 'text-sm font-bold text-amber-700', 'aria-live': 'polite' });
    const wrong = h('p', { class: 'text-sm text-red-600', role: 'alert' });
    const submit = h('button', { class: 'w-full py-4 bg-emerald-600 text-white rounded-xl font-black hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed' }, 'Save Payment');
    const boxes = bills.map((bill, place) => h('input', { type: 'checkbox', class: 'mt-1 rounded border-slate-300 text-primary focus:ring-primary', onchange: event => {
        // Oldest first: a voucher ticks every earlier one.
        boxes.forEach((box, other) => { if (event.target.checked ? other < place : other > place) box.checked = event.target.checked; });
        const picked = sum(bills.filter((_, index) => boxes[index].checked));
        form.elements.amount.value = picked ? (picked / 100).toFixed(2) : '';
        show();
    } }));
    const picked = () => bills.filter((_, index) => boxes[index].checked);
    const show = () => {
        const isCash = form.elements.method.value === 'cash', amount = cents(form.elements.amount.value), given = form.elements.given.value;
        total.textContent = rupees(sum(picked()));
        form.querySelector('[data-cash]').classList.toggle('hidden', !isCash);
        form.querySelector('[data-other]').classList.toggle('hidden', isCash);
        const change = isCash && given !== '' ? cents(given) - amount : 0;
        rest.textContent = change ? `${change < 0 ? 'Short by' : 'Change'} ${rupees(Math.abs(change))}` : '';
        submit.disabled = !picked().length || amount <= 0 || change < 0;
    };
    const book = nextBookNumber(payments(), counter.next_book);
    const form = h('form', { class: 'grid lg:grid-cols-5 gap-5 items-start', oninput: () => show(), onsubmit: async event => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(form)), chosen = picked();
        if (cents(values.amount) > sum(chosen)) { wrong.textContent = `The amount is more than the ${rupees(sum(chosen))} due on these vouchers.`; return; }
        // A second click must not take the money twice.
        submit.disabled = true;
        try {
            const entry = await takePayment(student, chosen, values);
            await refresh();
            go(`receipt/${entry.uuid}`);
            send();
        } catch (error) {
            console.error(error);
            wrong.textContent = 'NOT SAVED. This computer could not store the payment. Write a paper receipt and enter it on the site later.';
            submit.disabled = false;
        }
    } },
        h('div', { class: 'lg:col-span-3 grid sm:grid-cols-2 gap-3' }, bills.map((bill, index) => h('label', { class: 'flex items-start gap-3 bg-white rounded-xl border-2 border-slate-200 p-4 shadow-sm cursor-pointer has-[:checked]:border-primary has-[:checked]:bg-blue-50' }, boxes[index],
            h('span', {}, h('span', { class: 'block text-sm font-bold text-slate-900' }, bill.title), h('span', { class: 'block text-lg font-black text-slate-900' }, rupees(bill.owed)),
                h('span', { class: `block text-xs ${bill.until < today() ? 'text-red-600 font-bold' : 'text-slate-500'}` }, `Due ${dayName(bill.until)}`))))),
        h('div', { class: 'lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden' },
            h('div', { class: 'bg-primary text-white px-5 py-4 flex items-end justify-between gap-3' }, h('span', { class: 'text-sm font-bold' }, 'Total'), total),
            h('div', { class: 'p-5 space-y-4' },
                h('fieldset', {}, h('legend', { class: look.label }, 'Paid by'), h('div', { class: 'grid grid-cols-2 gap-2' }, Object.entries(counter.methods).map(([method, label]) =>
                    h('label', { class: 'border-2 border-slate-200 rounded-xl py-3 text-center text-sm font-bold text-slate-700 cursor-pointer has-[:checked]:border-primary has-[:checked]:bg-primary has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary' },
                        h('input', { type: 'radio', name: 'method', value: method, checked: method === 'cash', class: 'sr-only' }), label)))),
                h('div', { class: 'grid grid-cols-2 gap-3' }, field('Paying now', { name: 'amount', type: 'number', step: 0.01, min: 0.01, required: true }),
                    h('div', { 'data-cash': true }, field('Cash given', { name: 'given', type: 'number', step: 0.01, min: 0 })),
                    h('div', { 'data-other': true, class: 'hidden' }, field('Reference no', { name: 'reference', maxlength: 80, placeholder: 'Bank or wallet' }))),
                field('Book receipt no', { name: 'book_number', type: 'number', min: 1, max: 999999999, value: book ?? '' }),
                h('p', { class: 'text-xs text-slate-500' }, 'The number on the paper receipt. Leave it empty if you did not write one.'),
                rest, wrong, submit)));
    show();
    return h('div', { class: 'space-y-4' }, head, others, form);
}

/** The payment and its number are stored in one step, so no number is ever used twice or lost. */
const takePayment = (student, bills, values) => step(async (keep, store) => {
    const { counter } = pack, numbers = await answer(keep.get('numbers')) ?? {};
    const number = Math.max(numbers[counter.id] ?? 0, counter.last_number) + 1;
    const isCash = values.method === 'cash';
    const entry = {
        uuid: crypto.randomUUID(), type: 'payment', counter_id: counter.id, name: student.name, day: today(), user_id: owner.id, user_name: owner.name,
        made_at: new Date().toISOString(), version: 1,
        given: isCash && values.given !== '' ? cents(values.given) : null,
        lines: bills.map(bill => ({ title: bill.title, no: bill.no, owed: bill.owed })),
        student: { no: student.no, class: student.class },
        data: {
            counter_id: counter.id, number, student_id: student.id, student: `${student.name} (${student.no})`, invoice_ids: bills.map(bill => bill.id), bills: bills.map(bill => bill.title),
            amount: cents(values.amount) / 100, method: values.method, reference: !isCash && values.reference.trim() || null,
            // The day at the school, which is what late fines go by.
            book_number: values.book_number ? Number(values.book_number) : null, taken_at: today(), cancelled: null,
        },
    };
    keep.put({ ...numbers, [counter.id]: number }, 'numbers');
    store.add(entry);
    return entry;
});

let lastReceipt;
function receipt(uuid) {
    // Kept in memory, because the entry leaves the device as soon as the site has it.
    lastReceipt = entries.find(entry => entry.uuid === uuid) ?? (lastReceipt?.uuid === uuid ? lastReceipt : null);
    if (!lastReceipt) return notice('emerald', 'This payment is on the site now. Print its receipt from the fee pages.');
    const { data, lines, student, given, day, user_name, name } = lastReceipt;
    const left = lines.reduce((total, line) => total + line.owed, 0) - cents(data.amount);
    const row = (label, value, strong) => h('tr', { class: strong && 'font-bold' }, h('td', { class: 'border border-slate-400 px-3 py-2 w-2/5' }, label), h('td', { class: 'border border-slate-400 px-3 py-2' }, value));

    return h('div', { class: 'max-w-lg mx-auto space-y-4' },
        h('div', { class: 'flex gap-3 print:hidden' }, h('button', { class: look.main, onclick: () => print() }, 'Print Receipt'), h('a', { href: '#fees', class: look.plain }, 'Next Payment')),
        given > cents(data.amount) && h('div', { class: 'print:hidden' }, notice('amber', `Change to give back: ${rupees(given - cents(data.amount))}`)),
        h('div', { class: 'bg-white rounded-xl border border-slate-200 p-6 print:border-0 print:p-0' },
            h('h2', { class: 'text-lg font-black text-center' }, pack.school), h('p', { class: 'text-sm text-center mb-4' }, pack.counter?.campus ?? '', h('br'), h('strong', {}, 'Fee Receipt')),
            h('table', { class: 'w-full text-sm' }, h('tbody', {},
                row('Receipt no', receiptNumber(data.counter_id, data.number)), data.book_number && row('Book receipt no', data.book_number), row('Date received', dayName(day)),
                row('Student', `${name} (${student.no})`), row('Class', student.class ?? ''),
                lines.map(line => row('For', `${line.title} (${line.no}), ${rupees(line.owed)}`)),
                row('Paid by', pack.counter?.methods?.[data.method] + (data.reference ? `, ref ${data.reference}` : '')), row('Amount received', rupees(cents(data.amount)), true),
                row('Still to pay on these bills', rupees(Math.max(0, left))))),
            data.cancelled && h('p', { class: 'text-center text-2xl font-black text-red-600 mt-4' }, 'CANCELLED'),
            h('p', { class: 'text-xs mt-4' }, `Received by ${user_name}. Taken without internet, so it shows on the school's site later.`)));
}

// ── Waiting work ──────────────────────────────────────────────────────────────

const kinds = { register: 'Attendance', diary: 'Diary', marks: 'Marks', payment: 'Fee payment' };

function waiting() {
    const open = entries.filter(entry => !entry.sent).reverse();

    return h('div', { class: 'space-y-4' },
        back('', 'Waiting to Be Sent', open.length ? 'These are only on this device until they are sent.' : 'Everything has been sent.'),
        open.map(entry => {
            const mine = entry.user_id === user || (!user && entry.user_id === owner?.id);
            const isPayment = entry.type === 'payment', cancelled = entry.data.cancelled;
            const button = (text, work) => h('button', { class: look.plain, onclick: async () => { await work(); await refresh(); send(); } }, text);
            return h('div', { class: `${look.card} flex items-center gap-4 flex-wrap` },
                h('div', { class: 'flex-1 min-w-56' },
                    h('p', { class: 'font-bold text-slate-900' }, `${kinds[entry.type]}: ${entry.name}`),
                    h('p', { class: 'text-xs text-slate-500' }, [isPayment && receiptNumber(entry.data.counter_id, entry.data.number), isPayment && money(pack?.currency ?? 'Rs.', cents(entry.data.amount)), entry.day && dayName(entry.day), `saved ${when(entry.made_at)}`, !mine && `by ${entry.user_name}, sent when they sign in here`].filter(Boolean).join(' • ')),
                    cancelled && h('p', { class: 'text-sm text-red-600 font-bold' }, `Cancelled: ${cancelled}`),
                    (entry.conflict || entry.problem) && h('p', { class: 'text-sm text-amber-700 font-bold' }, entry.conflict ?? `The site did not accept this: ${entry.problem}`)),
                mine && h('div', { class: 'flex gap-2 flex-wrap' },
                    isPayment && h('a', { href: `#receipt/${entry.uuid}`, class: look.plain }, 'Receipt'),
                    isPayment && !cancelled && !entry.tried && button('Cancel Payment', async () => {
                        const reason = prompt('Why is this payment cancelled? The office will see this.')?.trim().slice(0, 255);
                        if (reason) await change(entry.uuid, (now, store) => { if (!now.tried) store.put({ ...now, version: now.version + 1, data: { ...now.data, cancelled: reason } }); });
                    }),
                    entry.conflict && button('Use Mine', () => change(entry.uuid, (now, store) => store.put({ ...now, conflict: null, version: now.version + 1, data: { ...now.data, replace: true } }))),
                    entry.conflict && button('Keep Theirs', () => change(entry.uuid, (now, store) => store.delete(now.uuid))),
                    entry.problem && button('Try Again', () => change(entry.uuid, (now, store) => store.put({ ...now, problem: null }))),
                    entry.problem && !isPayment && button('Delete', async () => { if (confirm('Delete this from the device? It was never sent.')) await change(entry.uuid, (now, store) => store.delete(now.uuid)); })));
        }));
}

// ── Backup ────────────────────────────────────────────────────────────────────

function saveBackup() {
    const open = entries.filter(entry => !entry.sent);
    const link = h('a', { download: `omniedu-not-sent-${new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-')}.json`,
        href: URL.createObjectURL(new Blob([JSON.stringify({ omniedu: 1, entries: open })], { type: 'application/json' })) });
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
}

async function readBackup(file) {
    let found;
    try {
        found = JSON.parse(await file.text());
    } catch { /* told below */ }
    if (found?.omniedu !== 1 || !Array.isArray(found.entries) || !found.entries.every(entry => entry.uuid && kinds[entry.type] && entry.data && entry.made_at)) {
        message = 'This is not a backup file from this page.';
        return refresh();
    }
    await step(async (keep, store) => {
        const known = new Set(await answer(store.getAllKeys())), numbers = await answer(keep.get('numbers')) ?? {};
        for (const entry of found.entries) {
            // The site knows each entry by its id, so one that it already has is not counted twice.
            if (!known.has(entry.uuid)) store.add(entry);
            if (entry.type === 'payment') numbers[entry.data.counter_id] = Math.max(numbers[entry.data.counter_id] ?? 0, entry.data.number);
        }
        keep.put(numbers, 'numbers');
    });
    message = `${found.entries.length} entries read from the backup.`;
    await refresh();
    send();
}

// ── First page ────────────────────────────────────────────────────────────────

/** Runs work that needs the internet, and says what went wrong. */
const online = (text, work, className = look.plain) => h('button', { class: className, onclick: async event => {
    event.target.disabled = true;
    event.target.textContent = 'Please wait…';
    try {
        await work();
        state = 'back';
    } catch (error) {
        if (error instanceof Refused) message = error.message;
        else if (error instanceof Trouble) state = error.message;
        else { console.error(error); message = 'This device could not store it. Check that it has free space and that the browser is not in private mode.'; }
    }
    await refresh();
} }, text);

function chooseCounter() {
    const { counter } = pack, active = counter && !counter.stopped;
    const name = field('Name of this computer', { value: counter?.name ?? '', maxlength: 60, placeholder: 'Front desk' });
    const campus = h('select', { class: `${look.input} pr-9`, 'aria-label': 'Campus' }, campuses.map(({ id, name }) => h('option', { value: id, selected: name === counter?.campus }, name)));
    const choose = async replace => {
        const body = { device: await get('device'), campus_id: Number(campus.value), name: name.querySelector('input').value.trim(), replace };
        await sync();
        try {
            await call('offline/counter', body);
        } catch (error) {
            if (replace || !(error instanceof Refused) || !error.message.includes('already takes fees')) throw error;
            if (!confirm(`${error.message}\n\nUse this computer instead? First make sure the other one has sent all its payments.`)) return;
            return choose(true);
        }
        await sync({ renew: true });
        message = 'This computer can now take fees offline.';
    };

    return h('div', { class: `${look.card} space-y-3` },
        h('h3', { class: 'font-bold text-slate-900' }, 'Offline fee computer'),
        h('p', { class: look.small }, active ? `This is the offline fee computer of ${counter.campus}. Its receipts start with OFF${counter.id}.`
            : 'One computer in each campus can take fees offline, so that no fee is taken twice.'),
        state === 'back' && !active && h('div', { class: 'grid sm:grid-cols-2 gap-3 items-end' }, name, campuses.length > 1 && campus, online('Use This Computer', () => choose(false), look.main)),
        counter?.look > 0 && h('a', { href: place.dataset.look, class: 'block text-sm text-amber-700 font-bold hover:underline' }, `${counter.look} offline ${counter.look === 1 ? 'payment needs' : 'payments need'} a look`));
}

function home() {
    if (!ready || !pack) {
        return h('div', { class: `${look.card} max-w-2xl space-y-4` },
            h('h2', { class: look.title }, ready ? 'This device has no copy yet' : 'Set up this device'),
            h('p', { class: look.small }, 'After this, the device opens your timetable, classes and other pages without internet. Teachers can also mark attendance, write the diary and enter marks, and the office can take fees on one computer. Everything is sent when the internet returns.'),
            h('p', { class: look.small }, 'Do this only on a device you trust, because it keeps school information. Lock the screen when you leave it. Signing out removes the information.'),
            user && state === 'back' ? online(ready ? 'Get the Copy' : 'Set Up This Device', setUp, look.main) : notice('amber', 'This needs internet, and you must be signed in.'));
    }
    const age = daysBetween(pack.today, today()), open = entries.filter(entry => !entry.sent).length;
    const tile = (href, title, text) => h('a', { href, class: `${look.card} block hover:border-primary` }, h('span', { class: 'block font-bold text-slate-900' }, title), h('span', { class: look.small }, text));

    return h('div', { class: 'space-y-6' },
        h('div', { class: 'flex items-center justify-between gap-4 flex-wrap' },
            h('div', {}, h('h2', { class: look.title }, state === 'back' ? 'Ready to work offline' : 'Working offline'),
                h('p', { class: look.small }, `${owner.name}. Copy from ${when(pack.made_at)}, good for ${Math.max(0, pack.days - age)} more ${pack.days - age === 1 ? 'day' : 'days'}.`)),
            state === 'signed-out' ? h('a', { href: `${root}login`, class: look.main }, 'Sign In to Send') : online(state === 'back' ? 'Renew Now' : 'Try to Connect', () => sync({ renew: true }))),
        h('div', { class: 'grid sm:grid-cols-2 xl:grid-cols-3 gap-3' },
            pack.sections.length > 0 && tile('#register', 'Attendance', `${pack.sections.length} ${pack.sections.length === 1 ? 'class' : 'classes'}`),
            pack.courses.length > 0 && tile('#diary', 'Class Diary', `${pack.courses.length} ${pack.courses.length === 1 ? 'course' : 'courses'}`),
            pack.papers.length > 0 && tile('#marks', 'Exam Marks', `${pack.papers.length} ${pack.papers.length === 1 ? 'paper' : 'papers'}`),
            pack.counter && !pack.counter.stopped && tile('#fees', 'Collect Fees', pack.counter.name),
            tile('#waiting', 'Waiting to Be Sent', open ? `${open} on this device` : 'Nothing')),
        h('div', { class: look.card }, h('h3', { class: 'font-bold text-slate-900 mb-3' }, 'Pages you can read offline'),
            h('div', { class: 'flex flex-wrap gap-x-5 gap-y-2 text-sm' }, pack.pages.map(page => h('a', { href: page.url, class: 'text-primary font-bold hover:underline' }, page.name)))),
        pack.may_choose_counter && chooseCounter(),
        h('div', { class: `${look.card} space-y-3` }, h('h3', { class: 'font-bold text-slate-900' }, 'This device'),
            !isKept && h('p', { class: 'text-sm text-amber-700' }, 'This browser may clear the copy when the disk is full. Install the app from "Get the App" and press "Renew Now" there to make it safer.'),
            h('p', { class: look.small }, 'Clearing the browser’s data also deletes work that was not sent. In a long outage, save a backup file to a USB stick each day.'),
            h('div', { class: 'flex flex-wrap gap-3' },
                h('button', { class: look.plain, disabled: !open, onclick: saveBackup }, 'Save Backup File'),
                h('label', { class: `${look.plain} cursor-pointer` }, 'Read Backup File', h('input', { type: 'file', accept: '.json,application/json', class: 'sr-only', onchange: event => event.target.files[0] && readBackup(event.target.files[0]) })),
                h('button', { class: look.plain, onclick: async () => {
                    if (!confirm('Remove the school’s information from this device? It will not work offline until you set it up again. Work that was not sent stays.')) return;
                    await step(keep => { keep.put(false, 'ready'); });
                    await forget();
                    await refresh();
                } }, 'Stop Offline Use'))));
}

// ── Drawing ───────────────────────────────────────────────────────────────────

const screens = { register, diary, marks, fees, receipt, waiting };

function draw() {
    const [name, ...rest] = location.hash.slice(1).split('/');
    const missing = new URLSearchParams(location.search).has('missing') && !name;
    // Without a copy only the waiting list can be shown.
    const screen = screens[name] && (pack && owner || name === 'waiting') ? screens[name](...rest) : home();
    const top = h('div', { class: 'space-y-3 print:hidden' },
        missing && notice('amber', 'There is no internet, and this device has no copy of the page you opened. You can use what is below.'),
        state === 'signed-out' && notice('amber', 'The internet is back, but you were signed out. ', h('a', { href: `${root}login`, class: 'font-bold underline' }, 'Sign in to send your work.')),
        message && notice('blue', message));
    message = null;
    place.replaceChildren(h('div', { class: 'space-y-5' }, top, screen));
}

async function read() {
    [ready, pack, owner, entries, isKept] = await Promise.all([get('ready'), get('pack'), get('owner'), allEntries(), navigator.storage?.persisted?.() ?? false]);
}

async function refresh() {
    await read();
    draw();
}

addEventListener('hashchange', refresh);
// The background check in shell.js finished. Not while someone is typing, because drawing again would clear the form.
addEventListener('offline-synced', async event => {
    state = event.detail;
    const screen = location.hash.slice(1).split('/');
    if (screen.length < 2 && screen[0] !== 'fees') await refresh();
    else await read();
});

refresh().catch(error => {
    console.error(error);
    place.replaceChildren(notice('red', 'This browser cannot keep information for offline use. Private windows and very old browsers do not allow it.'));
});
