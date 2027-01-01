// Keep draft protection active when a preview opens in another tab or dialog.
const baseline = new Map();
const dirty = new Set();
const snapshot = form => JSON.stringify(Array.from(new FormData(form), ([key, value]) =>
    [key, value instanceof File ? [value.name, value.size, value.lastModified] : value]));
for (const form of panel.querySelectorAll('form[method="post"]')) {
    if (form.closest('dialog')) continue;
    baseline.set(form, snapshot(form));
}
function refresh(form) {
    if (!baseline.has(form)) return;
    if (snapshot(form) === baseline.get(form)) dirty.delete(form);
    else dirty.add(form);
}
$(panel).on('input change', 'input, textarea, select', function () { refresh(this.form); });
panel.addEventListener('submit', event => {
    if (event.defaultPrevented || event.submitter?.formTarget === '_blank') return;
    dirty.delete(event.target);
});
window.addEventListener('beforeunload', event => {
    if (!dirty.size) return;
    event.preventDefault();
    event.returnValue = '';
});
