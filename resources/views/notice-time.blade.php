// Keep the native datetime field as the submitted value and no-script fallback.
// A native datetime-local picker may display every minute even with step=900.
function noticeTime(field) {
    const id = field.id;
    const label = field.labels[0];
    label.id = id + '-label';
    const group = $('<div role="group">').attr('aria-labelledby', id + '-label')
        .css({display: 'flex', flexWrap: 'wrap', gap: '5px'}).insertAfter(field);
    const date = $('<input type="date" class="form-control">').attr('id', id + '-date')
        .css({flex: '1 1 145px', minWidth: 0}).appendTo(group)[0];
    date.required = field.required;
    label.htmlFor = date.id;

    function choices(label, values) {
        const select = $('<select required class="form-control">').attr('aria-label', label)
            .css('width', 'auto').appendTo(group)[0];
        values.forEach(value => select.add(new Option(value, value)));
        return select;
    }

    const hour = choices(@js(__('Hour')), ['12','1','2','3','4','5','6','7','8','9','10','11']);
    const minute = choices(@js(__('Minute')), ['00', '15', '30', '45']);
    const period = choices(@js(__('AM or PM')), ['AM', 'PM']);

    function display(value) {
        field.value = value;
        if (!value) return;
        date.value = value.slice(0, 10);
        const hours = Number(value.slice(11, 13));
        hour.value = String(hours % 12 || 12);
        period.value = hours >= 12 ? 'PM' : 'AM';
        // Preserve exact existing schedules and non-quarter-hour template durations.
        minute.querySelector('option[data-exact]')?.remove();
        const minutes = value.slice(14, 16);
        if (Number(minutes) % 15) {
            const exact = new Option(minutes, minutes);
            exact.dataset.exact = 'true';
            minute.add(exact);
        }
        minute.value = minutes;
    }

    display(field.value);
    field.type = 'hidden';
    group.on('change', function () {
        const hours = Number(hour.value) % 12 + (period.value === 'PM' ? 12 : 0);
        field.value = date.value ? date.value + 'T' + String(hours).padStart(2, '0') + ':' + minute.value : '';
        $(field).trigger('change');
    });
    field.addEventListener('maint:set-time', event => display(event.detail));
}

panel.querySelectorAll('input[type="datetime-local"]:not([readonly])').forEach(noticeTime);
