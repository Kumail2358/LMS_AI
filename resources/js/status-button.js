// One button for each person that goes to the next attendance status on every click.
// The status itself is in the hidden field just before the button.

/** Show a status and put it in the form. */
export function setStatus(button, status) {
    const [label, color] = JSON.parse(button.dataset.statuses)[status];
    const old = button.dataset.color;

    if (old) button.classList.remove(`bg-${old}-50`, `border-${old}-200`, `text-${old}-700`);
    button.classList.add(`bg-${color}-50`, `border-${color}-200`, `text-${color}-700`);
    button.dataset.color = color;
    button.textContent = label;
    button.setAttribute('aria-label', `${button.dataset.person}: ${label}. Click to change.`);
    button.previousElementSibling.value = status;

    // Fields that belong to one status only, such as the kind of leave.
    button.closest('[data-person-row]')?.querySelectorAll('[data-only-for]').forEach(field => {
        field.hidden = field.disabled = field.dataset.onlyFor !== status;
    });
}

function next(button) {
    const cycle = JSON.parse(button.dataset.cycle);
    // A status outside the cycle, such as half day, goes back to the first one.
    setStatus(button, cycle[(cycle.indexOf(button.previousElementSibling.value) + 1) % cycle.length]);
}

document.addEventListener('click', event => {
    const button = event.target.closest('[data-cycle], [data-set-status]');
    if (!button) return;
    if (button.dataset.cycle) return next(button);

    // Sets one person when it is in their row, and everyone when it is above the list.
    button.closest('[data-person-row], form').querySelectorAll('[data-cycle]').forEach(each => setStatus(each, button.dataset.setStatus));
});
