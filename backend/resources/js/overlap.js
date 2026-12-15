export function shade(hex, layer) {
    let value = /^#([a-f0-9]{3}|[a-f0-9]{6})$/i.test(hex) ? hex.slice(1) : '3788d8';
    if (value.length === 3) value = value.replace(/./g, c => c + c);
    const white = Math.min(layer, 4) * .15;
    const rgb = value.match(/../g).map(c => Math.round(parseInt(c, 16) * (1 - white) + 255 * white));
    const linear = rgb.map(n => n <= 10 ? n / 3294.6 : ((n / 255 + .055) / 1.055) ** 2.4);
    const luminance = .2126 * linear[0] + .7152 * linear[1] + .0722 * linear[2];
    return { background: 'rgb(' + rgb.join(',') + ')', color: luminance > .179 ? '#000' : '#fff' };
}

// The candidate counts as one. Endpoints shared by consecutive visits are free.
export function occupancy(events, start, end, ignore) {
    const matches = events.filter(e => e.id !== ignore && e.start < end && e.end > start);
    const changes = matches.flatMap(e => [[+e.start, 1], [+e.end, -1]]);
    let active = 1, peak = 1;
    for (const [, delta] of changes.sort((a,b) => a[0] - b[0] || a[1] - b[1])) {
        active += delta;
        peak = Math.max(peak, active);
    }
    return { peak, matches };
}

export function layers(events) {
    const ends = [];
    const result = new Map();
    for (const e of [...events].sort((a,b) => a.start - b.start || b.end - a.end || a.id - b.id)) {
        const free = ends.findIndex(end => end <= e.start);
        const layer = free < 0 ? ends.length : free;
        ends[layer] = e.end;
        result.set(e.id, layer);
    }
    return result;
}

export function workerSettings() {
    const toggle = document.querySelector('#overlap-enabled');
    if (!toggle) return;
    const options = document.querySelector('#overlap-options');
    const limit = options.querySelector('select');
    const color = document.querySelector('[name=color_hex]');
    const sample = options.querySelector('[data-palette]');
    function render() {
        options.hidden = options.disabled = !toggle.checked;
        document.querySelector('#single-visit').disabled = toggle.checked;
        sample.replaceChildren();
        for (let i = 0; i < (Number(limit.value) || 5); i++) {
            const chip = document.createElement('span');
            chip.className = 'rounded-lg px-3 py-2 text-sm font-semibold';
            chip.textContent = 'Wizyta ' + (i + 1);
            Object.assign(chip.style, shade(color.value, i));
            sample.append(chip);
        }
    }
    for (const input of [toggle, limit, color]) input.addEventListener('input', render);
    render();
}

const visits = resource => resource.getEvents().filter(e => e.display !== 'background');
const time = date => date.toTimeString().slice(0, 5);

export function calendarOverlap(root, getCalendar) {
    const marker = document.createElement('span');
    marker.className = 'slot-marker';
    marker.hidden = true;
    document.body.append(marker);
    root.addEventListener('pointerleave', () => marker.hidden = true);
    root.addEventListener('pointermove', e => {
        marker.hidden = true;
        const column = e.target.closest('.booking-column');
        if (!column || e.buttons) return;
        const box = column.getBoundingClientRect();
        const width = Math.max(24, box.width * .1);
        if (e.clientX < box.right - width) return;
        const row = [...root.querySelectorAll('.fc-timegrid-slot-lane')].find(el => {
            const rect = el.getBoundingClientRect();
            return rect.top <= e.clientY && rect.bottom > e.clientY;
        });
        if (!row) return;
        const rect = row.getBoundingClientRect();
        marker.textContent = '+';
        Object.assign(marker.style, { top: rect.top + 'px', left: (box.right-width) + 'px',
            width: width + 'px', height: rect.height + 'px' });
        marker.hidden = false;
    });
    window.addEventListener('scroll', () => marker.hidden = true, true);
    root.addEventListener('pointerdown', () => marker.hidden = true);

    let frame;
    function refresh() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            const cards = new Map([...root.querySelectorAll('[data-visit]')].map(el => [el.dataset.visit, el]));
            for (const resource of getCalendar().getResources()) {
                for (const [id, layer] of layers(visits(resource))) {
                    const el = cards.get(id);
                    if (!el) continue;
                    const colors = shade(resource.extendedProps.baseColor, layer);
                    el.style.setProperty('--card-bg', colors.background);
                    el.style.setProperty('--card-ink', colors.color);
                    el.classList.toggle('extra-layer', layer > 4);
                }
            }
        });
    }
    return {
        slotEventOverlap: true,
        eventOverlap: true,
        eventOrder: 'start,-duration,id',
        eventOrderStrict: true,
        dayCellClassNames: ({resource}) => resource && resource.extendedProps.limit !== 1 ? ['booking-column'] : [],
        resourceLabelContent: ({resource}) => {
            const limit = resource.extendedProps.limit;
            const label = document.createElement('span');
            label.textContent = resource.title;
            if (limit !== 1) {
                const badge = document.createElement('small');
                badge.textContent = ' ⧉ ' + (limit || '∞');
                badge.title = 'Wizyty na zakładkę';
                label.append(badge);
            }
            return { domNodes: [label] };
        },
        eventClassNames: ({event}) => ['visit-' + event.extendedProps.status],
        eventDidMount({event, el, isMirror}) {
            if (event.display === 'background' || isMirror) return;
            el.dataset.visit = event.id;
            el.title = time(event.start) + '–' + time(event.end) + ' · ' + event.title;
            refresh();
        },
        eventsSet: refresh,
        resourcesSet: refresh,
        eventAllow({resource, start, end}, event) {
            if (!resource) return false;
            const limit = resource.extendedProps.limit;
            return !limit || occupancy(visits(resource), start, end, event.id).peak <= limit;
        },
    };
}

export function bookingNotice(calendar, form, worker, picker, duration, feedUrl) {
    const button = form.querySelector('[type=submit]');
    const note = document.createElement('div');
    note.className = 'booking-notice';
    note.setAttribute('role', 'status');
    button.parentElement.before(note);
    let original, version = 0;
    async function update() {
        const current = ++version;
        const resource = calendar.getResourceById(worker.value);
        const start = picker.selectedDates[0];
        const minutes = Number(duration.value);
        note.hidden = true;
        button.disabled = false;
        if (!resource || !start || minutes <= 0) return;
        const end = new Date(+start + minutes * 60000);
        let events = visits(resource);
        if (start.toDateString() !== calendar.getDate().toDateString()) {
            const url = new URL(feedUrl);
            url.searchParams.set('date', picker.formatDate(start, 'Y-m-d'));
            try {
                const response = await fetch(url);
                if (current !== version) return;
                events = (await response.json()).filter(e => e.resourceId === resource.id && e.display !== 'background')
                    .map(e => ({...e, start: new Date(e.start), end: new Date(e.end)}));
            } catch {
                return;
            }
        }
        if (current !== version) return;
        const {peak, matches} = occupancy(events, start, end, original?.id);
        if (!matches.length) return;
        const limit = resource.extendedProps.limit;
        const unchanged = original && original.getResources()[0]?.id === resource.id &&
            +original.start === +start && +original.end === +end;
        const cancelled = form.querySelector('#edit-status')?.value === 'cancelled';
        const blocked = !cancelled && limit > 0 && peak > limit && !unchanged;
        button.disabled = blocked;
        note.classList.toggle('blocked', blocked);
        note.hidden = false;
        const title = blocked ? 'Osiągnięto limit wizyt (' + limit + '/' + limit + '). Wybierz inny termin.'
            : 'Wizyty na zakładkę · ' + peak + '/' + (limit || '∞');
        note.textContent = [title, ...matches.map(e => time(e.start) + '–' + time(e.end) + ' · ' + e.title)].join('\n');
    }
    const inputs = [form.querySelector("#edit-status"),worker, picker.input, duration, form.querySelector('[name=service_id]')];
    const onFieldChange = e => {
        if (inputs.includes(e.target)) update();
    };
    form.addEventListener('input', onFieldChange);
    form.addEventListener('change', onFieldChange);
    return event => { original = event; update(); };
}
