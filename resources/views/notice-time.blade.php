// Keep the native datetime field as the submitted value and no-script fallback.
// A native datetime-local picker may display every minute even with step=900.
function noticeTime(id) {
    const field = document.getElementById(id);
    const group = $('<div role="group">').attr('aria-labelledby', id + '-label')
        .css({display: 'flex', flexWrap: 'wrap', gap: '5px'}).insertAfter(field);
    const date = $('<input type="date" required class="form-control">').attr('id', id + '-date')
        .css({flex: '1 1 145px', minWidth: 0}).appendTo(group)[0];
    document.getElementById(id + '-label').htmlFor = date.id;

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
    return display;
}

noticeTime('starts_at');
const showStop = noticeTime('ends_at');
@isset($template)
    $('#starts_at').on('change', function () {
        if (this.value) {
            const stop = new Date(this.value + 'Z');
            stop.setUTCMinutes(stop.getUTCMinutes() + {{ (int) $template->minutes }});
            showStop(stop.toISOString().slice(0, 16));
        }
    });
@endisset
