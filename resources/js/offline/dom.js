// Small helpers to draw the offline page. Text always goes in as text, never as HTML.

/** h('p', { class: 'x', onclick: fn }, 'text', otherElement) */
export function h(tag, attributes = {}, ...children) {
    const element = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) {
        if (value === null || value === undefined || value === false) continue;
        if (name.startsWith('on')) element.addEventListener(name.slice(2), value);
        else element.setAttribute(name, value === true ? '' : value);
    }
    element.append(...children.flat().filter(child => child !== null && child !== undefined && child !== false));
    return element;
}

export const look = {
    card:    'bg-white rounded-xl border border-slate-200 p-5 shadow-sm',
    input:   'w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none',
    main:    'px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed',
    plain:   'px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:border-primary hover:text-primary disabled:opacity-40',
    label:   'block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider',
    title:   'text-xl font-black text-slate-900',
    small:   'text-sm text-slate-500',
};

export const field = (label, attributes) => h('label', { class: 'block' }, h('span', { class: look.label }, label), h('input', { class: look.input, ...attributes }));

export const notice = (color, ...text) => h('div', { class: `bg-${color}-50 border border-${color}-200 text-${color}-700 rounded-xl px-4 py-3 text-sm space-y-2`, role: 'status' }, ...text);

export const when = time => new Date(time).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

export const dayName = day => new Date(`${day}T12:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
