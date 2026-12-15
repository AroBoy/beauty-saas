export function scheduleWarning(hours, worker, start, duration) {
    if (!start || !(duration > 0)) return '';
    const day = hours[worker]?.[start.getDay() || 7];
    if (!day) return '';
    const warning = 'Wizyta poza planowanym grafikiem pracy.';
    if (!day.is_working) return warning + ' To dzień wolny pracownika lub salonu.';
    const minutes = value => Number(value.slice(0, 2)) * 60 + Number(value.slice(3, 5));
    const from = start.getHours() * 60 + start.getMinutes();
    if (from >= minutes(day.start_time) && from + Number(duration) <= minutes(day.end_time)) return '';
    return warning + ' Planowane godziny: ' + day.start_time + '–' + day.end_time + '.';
}

export function initSchedule() {
    const hours = JSON.parse(document.getElementById('weekly-hours')?.dataset.hours || '{}');
    const toast = document.getElementById('schedule-toast');
    let timer;
    function bind(form) {
        const fields = form.elements;
        const note = document.createElement('p');
        note.className = 'booking-notice';
        note.setAttribute('role', 'status');
        form.querySelector('[type=submit]').parentElement.before(note);
        function update() {
            const start = new Date(fields.starts_at.value.replace(' ', 'T'));
            note.textContent = fields.status?.value === 'cancelled' || form.querySelector('#edit-status')?.value === 'cancelled'
                ? '' : scheduleWarning(hours, fields.worker_id.value, start, fields.duration_min.value);
            note.hidden = !note.textContent;
        }
        form.addEventListener('change', update);
        form.addEventListener('input', update);
        update();
        return update;
    }
    const standalone = document.getElementById('visit-form');
    if (standalone) bind(standalone);
    return {
        bind,
        moved(event) {
            clearTimeout(timer);
            toast.textContent = scheduleWarning(hours, event.getResources()[0]?.id, event.start, (event.end-event.start)/60000);
            toast.hidden = !toast.textContent;
            timer = setTimeout(() => toast.hidden = true, 6000);
        },
    };
}
