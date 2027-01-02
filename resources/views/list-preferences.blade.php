// Only keep client-side choices in this tab, separate from the server's GET filters.
const preferenceKey = 'maint:' + @js($kind) + ':' + location.pathname + ':' + @js(request()->user()?->getAuthIdentifier()) + ':' + @js($mine);
let preferences = {};
try {
    const saved = JSON.parse(sessionStorage.getItem(preferenceKey));
    if (saved && typeof saved === 'object') preferences = saved;
} catch { /* Storage may be blocked. */ }
function remember(values) {
    Object.assign(preferences, values);
    try { sessionStorage.setItem(preferenceKey, JSON.stringify(preferences)); } catch {}
}
const filtersBox = document.querySelector('.maint-filter-box');
if (filtersBox && filtersBox.parentElement.clientWidth > 1020) filtersBox.open = true;
function restoreSort(columns, sort) {
    columns.forEach((column, index) => {
        column.querySelector('button').addEventListener('click', () => sort(column, index));
    });
    if (Number.isInteger(preferences.column) && columns[preferences.column]) {
        sort(columns[preferences.column], preferences.column, preferences.ascending);
    }
}
