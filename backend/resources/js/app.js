import { notify, clearNotice, saveChange, problem } from './messages';
import { initSchedule } from './schedule';
import { initAvatar } from './avatar';
import {clientTools,waitSuggestions} from './crm';
import './bootstrap';
import {workerSettings, calendarOverlap, bookingNotice} from './overlap';

import Alpine from 'alpinejs';
import { Calendar } from '@fullcalendar/core';
import interactionPlugin from '@fullcalendar/interaction';
import timeGridPlugin from '@fullcalendar/timegrid';
import resourceTimeGridPlugin from '@fullcalendar/resource-timegrid';
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.css';
import { Polish } from 'flatpickr/dist/l10n/pl.js';

window.Alpine = Alpine;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    initAvatar();
    const schedule = initSchedule();
    workerSettings();
    const calendarEl = document.getElementById('calendar');
    if (!calendarEl) return;

    const date = calendarEl.dataset.date;
    const apiBase = (calendarEl.dataset.apiBase || window.location.origin).replace(/\/$/, '');
    const buildUrl = (u) => {
        if (!u) return '';
        if (/^https?:\/\//i.test(u)) return u; // already absolute
        return `${apiBase}${u.startsWith('/') ? '' : '/'}${u}`;
    };
    const feedUrl = buildUrl(calendarEl.dataset.feed);
    const resourcesUrl = buildUrl(calendarEl.dataset.resources);
    const moveBase = buildUrl(calendarEl.dataset.move);
    const slotMinTime = calendarEl.dataset.slotMinTime || '09:00:00';
    const slotMaxTime = calendarEl.dataset.slotMaxTime || '17:00:00';
    const weekdaySlotMinTime = calendarEl.dataset.weekdaySlotMinTime || slotMinTime;
    const weekdaySlotMaxTime = calendarEl.dataset.weekdaySlotMaxTime || slotMaxTime;
    const saturdaySlotMinTime = calendarEl.dataset.saturdaySlotMinTime || weekdaySlotMinTime;
    const saturdaySlotMaxTime = calendarEl.dataset.saturdaySlotMaxTime || weekdaySlotMaxTime;
    const sundaySlotMinTime = calendarEl.dataset.sundaySlotMinTime || weekdaySlotMinTime;
    const sundaySlotMaxTime = calendarEl.dataset.sundaySlotMaxTime || weekdaySlotMaxTime;
    const saturdayClosed = calendarEl.dataset.saturdayClosed === '1';
    const sundayClosed = calendarEl.dataset.sundayClosed === '1';
    const modal = document.getElementById('quick-appointment-modal');
    const backdrop = document.getElementById('quick-appointment-backdrop');
    const form = document.getElementById('quick-appointment-form');
    const startInput = document.getElementById('qa-start');
    const durationInput = document.getElementById('qa-duration');
    const workerSelect = document.getElementById('qa-worker');
    const clientIdInput = document.getElementById('qa-client-id');
    const clientSearchInput = document.getElementById('qa-client-search');
    const clientSuggestions = document.getElementById('qa-client-suggestions');
    const serviceSelect = document.getElementById('qa-service');
    const priceInput = document.getElementById('qa-price');
    const closeBtns = [document.getElementById('qa-close'), document.getElementById('qa-cancel')];
    const openBtn = document.getElementById('qa-open');
    const prevDayBtn = document.getElementById('prev-day');
    const nextDayBtn = document.getElementById('next-day');
    const todayBtn = document.getElementById('today');
    const datePickerInput = document.getElementById('date-picker');
    const clientsSearchUrl = buildUrl(calendarEl.dataset.clientsSearch);
    let searchTimeout = null;
    let suggestionItems = [];
    let suggestionIndex = -1;
    const startPicker = flatpickr(startInput, {
        enableTime: true,
        time_24hr: true,
        minuteIncrement: 5,
        altInput: true,
        altFormat: 'd.m.Y, H:i',
        dateFormat: 'Y-m-d H:i',
        defaultDate: `${date} 09:00`,
        locale: Polish,
    });

    // Edit modal refs
    const editModal = document.getElementById('edit-appointment-modal');
    const editBackdrop = document.getElementById('edit-backdrop');
    const editForm = document.getElementById('edit-appointment-form');
    const editAppointmentIdInput = document.getElementById('edit-appointment-id');
    const editStartInput = document.getElementById('edit-start');
    const editDurationInput = document.getElementById('edit-duration');
    const editWorkerSelect = document.getElementById('edit-worker');
    const editServiceSelect = document.getElementById('edit-service');
    const editPriceInput = document.getElementById('edit-price');
    const editClientIdInput = document.getElementById('edit-client-id');
    const editClientSearchInput = document.getElementById('edit-client-search');
    const editClientSuggestions = document.getElementById('edit-client-suggestions');
    const editDeleteBtn = document.getElementById('edit-delete');
    const editCloseBtns = [document.getElementById('edit-close'), document.getElementById('edit-cancel'), editBackdrop];
    let editSuggestionItems = [];
    let editSuggestionIndex = -1;
    const editStartPicker = editStartInput ? flatpickr(editStartInput, {
        enableTime: true,
        time_24hr: true,
        minuteIncrement: 5,
        altInput: true,
        altFormat: 'd.m.Y, H:i',
        dateFormat: 'Y-m-d H:i',
        defaultDate: `${date} 09:00`,
        locale: Polish,
    }) : null;

    const newClient = clientTools('qa',priceInput,serviceSelect);
    const editedClient = clientTools('edit',editPriceInput,editServiceSelect);
    const suggest = waitSuggestions(startPicker);
    document.getElementById('find-waiting')?.addEventListener('click', () =>
        suggest(workerSelect.value,startPicker.selectedDates[0],durationInput.value,true));
    let editing;
    function freed(event) {
        if (event) suggest(event.getResources()[0]?.id,event.start,(event.end-event.start)/60000);
    }
    let calendar;

    const formatYMD = (d) => {
        const yyyy = d.getFullYear();
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd}`;
    };

    const formatCalendarLabel = (d) => {
        const formattedDate = new Intl.DateTimeFormat('pl-PL', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
        }).format(d);
        const weekday = new Intl.DateTimeFormat('pl-PL', {
            weekday: 'long',
        }).format(d);

        return `${formattedDate}, ${weekday}`;
    };

    const resolveSlotRange = (d) => {
        const day = d.getDay();

        if (day === 6) {
            return {
                min: saturdaySlotMinTime,
                max: saturdaySlotMaxTime,
                closed: saturdayClosed,
            };
        }

        if (day === 0) {
            return {
                min: sundaySlotMinTime,
                max: sundaySlotMaxTime,
                closed: sundayClosed,
            };
        }

        return {
            min: weekdaySlotMinTime,
            max: weekdaySlotMaxTime,
            closed: false,
        };
    };

    const allHours = document.getElementById('all-hours');
    const asMinutes = t => Number(t.slice(0, 2)) * 60 + Number(t.slice(3, 5));
    const asTime = n => String(Math.floor(n / 60)).padStart(2, '0') + ':' + String(n % 60).padStart(2, '0') + ':00';
    const applySlotRange = d => {
        const range = resolveSlotRange(d);
        const full = allHours.getAttribute('aria-pressed') === 'true';
        let min = full ? 0 : Math.max(0, asMinutes(range.min) - 60);
        let max = full ? 1440 : Math.min(1440, asMinutes(range.max) + 60);
        if (range.closed) {
            min = Math.min(min, 420);
            max = Math.max(max, 1320);
        }
        for (const event of calendar.getEvents()) {
            if (event.display === 'background' || !event.end || event.start.toDateString() !== d.toDateString()) continue;
            min = Math.min(min, event.start.getHours() * 60);
            max = Math.max(max, event.end.getDate() !== d.getDate() ? 1440 :
                Math.ceil((event.end.getHours() * 60 + event.end.getMinutes()) / 15) * 15);
        }
        calendar.batchRendering(() => {
            if (calendar.getOption('slotMinTime') !== asTime(min)) calendar.setOption('slotMinTime', asTime(min));
            if (calendar.getOption('slotMaxTime') !== asTime(max)) calendar.setOption('slotMaxTime', asTime(max));
        });
    };
    allHours.addEventListener('click', () => {
        const full = allHours.getAttribute('aria-pressed') !== 'true';
        allHours.setAttribute('aria-pressed', String(full));
        allHours.textContent = full ? 'Zwykły widok' : 'Cała doba';
        applySlotRange(calendar.getDate());
    });

    calendar = new Calendar(calendarEl, {
        plugins: [interactionPlugin, timeGridPlugin, resourceTimeGridPlugin],
        initialView: 'resourceTimeGridDay',
        initialDate: date,
        slotMinTime,
        slotMaxTime,
        slotDuration: '00:15:00',
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        headerToolbar: false,
        allDaySlot: false,
        editable: true,
        droppable: false,
        ...calendarOverlap(calendarEl, () => calendar),
        contentHeight: 'auto',
        expandRows: false,
        stickyHeaderDates: false,
        resourceAreaHeaderContent: 'Pracownicy',
        selectable: true,
        resources: {
            url: resourcesUrl,
            method: 'GET',
            extraParams() {
                const current = calendar?.getDate() || new Date(date);
                return { date: formatYMD(current) };
            },
            failure: () => notify('Nie udało się pobrać pracowników. Odśwież stronę.'),
        },
        events: {
            url: feedUrl,
            method: 'GET',
            extraParams() {
                const current = calendar?.getDate() || new Date(date);
                return { date: formatYMD(current) };
            },
            failure: () => notify('Nie udało się pobrać wizyt. Odśwież stronę przed dodaniem rezerwacji.'),
        },
        loading: busy => {
            if (!busy) requestAnimationFrame(() => applySlotRange(calendar.getDate()));
        },
        dateClick: info => openModal(info),
        eventDrop: info => handleChange(info),
        eventResize: info => handleChange(info),
        eventClick: info => {
            if (editModal) {
                openEditModal(info.event);
            } else {
                window.location.href = `${moveBase}/${info.event.id}/edit`;
            }
        },
    });

    async function handleChange(info) {
        const saved = await saveChange(`${moveBase}/${info.event.id}/move`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
            credentials: 'include',
            body: JSON.stringify({
                worker_id: info.newResource ? info.newResource.id : info.event.getResources()[0].id,
                starts_at: startPicker.formatDate(info.event.start, 'Y-m-d H:i'),
                duration_min: (info.event.end - info.event.start) / 60000,
            }),
        });
        if (!saved) return info.revert();
        schedule.moved(info.event);
        freed(info.oldEvent);
        calendar.refetchEvents();
    }

    for (const modalForm of [form, editForm]) {
        modalForm.addEventListener('input', () => clearNotice(modalForm));
    }
    const checkNew = bookingNotice(calendar, form, workerSelect, startPicker, durationInput, feedUrl);
    const checkEdit = editForm && bookingNotice(calendar, editForm, editWorkerSelect, editStartPicker, editDurationInput, feedUrl);
    const warnNew = schedule.bind(form);
    const warnEdit = schedule.bind(editForm);
    calendar.render();
    applySlotRange(calendar.getDate());

    function openModal(info) {
        clearNotice(form);
        const start = info.date || info.start;
        startPicker.setDate(start, true);
        durationInput.value = durationInput.value || 30;
        newClient(null,0);
        priceInput.value = serviceSelect.selectedOptions[0]?.dataset.price || '';
        clientIdInput.value = '';
        clientSearchInput.setCustomValidity('');
        clientSearchInput.value = '';
        clientSuggestions.classList.add('hidden');
        suggestionItems = [];
        suggestionIndex = -1;
        if (info.resource) {
            workerSelect.value = info.resource.id;
        }
        const selectedService = serviceSelect.selectedOptions[0];
        if (selectedService && selectedService.dataset.duration) {
            durationInput.value = selectedService.dataset.duration;
        }
        warnNew();
        checkNew();
        backdrop.classList.remove('hidden');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeModal() {
        backdrop.classList.add('hidden');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function changeDay(offset) {
        const current = calendar.getDate();
        const target = new Date(current);
        target.setDate(current.getDate() + offset);
        calendar.gotoDate(target);
        applySlotRange(target);
        refreshDayInputs();
        calendar.refetchResources();
        calendar.refetchEvents();
    }

    function refreshDayInputs() {
        const current = calendar.getDate();
        const iso = formatYMD(current);
        datePickerInput.value = iso;
        const label = document.getElementById('calendar-day-label');
        if (label) {
            label.textContent = formatCalendarLabel(current);
        }
        startPicker.setDate(`${iso} ${startPicker.selectedDates[0]?.toTimeString().slice(0,5) || '09:00'}`);
        editStartPicker?.setDate(`${iso} ${editStartPicker?.selectedDates[0]?.toTimeString().slice(0,5) || '09:00'}`);
    }

    closeBtns.forEach(btn => btn?.addEventListener('click', closeModal));
    backdrop?.addEventListener('click', closeModal);
    openBtn?.addEventListener('click', () => {
        const defaultStart = new Date(`${formatYMD(calendar.getDate())}T09:00`);
        openModal({ date: defaultStart, resource: null });
    });

    prevDayBtn?.addEventListener('click', () => {
        changeDay(-1);
    });
    nextDayBtn?.addEventListener('click', () => {
        changeDay(1);
    });
    todayBtn?.addEventListener('click', () => {
        const today = new Date();
        calendar.gotoDate(today);
        applySlotRange(today);
        refreshDayInputs();
        calendar.refetchResources();
        calendar.refetchEvents();
    });

    const dateInputPicker = datePickerInput ? flatpickr(datePickerInput, {
        dateFormat: 'Y-m-d',
        defaultDate: date,
        locale: Polish,
        onChange: (selectedDates) => {
            if (selectedDates[0]) {
                calendar.gotoDate(selectedDates[0]);
                applySlotRange(selectedDates[0]);
                refreshDayInputs();
                calendar.refetchResources();
                calendar.refetchEvents();
            }
        },
    }) : null;

    serviceSelect?.addEventListener('change', () => {
        const selected = serviceSelect.selectedOptions[0];
        priceInput.value = selected?.dataset.price || '';
        const dur = selected?.dataset.duration;
        if (dur) {
            durationInput.value = dur;
        }
    });

    const normalizePrice = (value) => {
        if (!value) return null;
        const normalized = value.replace(',', '.').trim();
        const num = Number(normalized);
        return Number.isFinite(num) ? num : null;
    };

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!clientIdInput.value) {
            clientSearchInput.setCustomValidity('Wpisz imię lub telefon i wybierz klienta z listy.');
            clientSearchInput.reportValidity();
            return;
        }
        const payload = {
            worker_id: workerSelect.value,
            client_id: clientIdInput.value,
            service_id: serviceSelect.value,
            starts_at: startInput.value,
            duration_min: durationInput.value,
            price_charged: normalizePrice(priceInput.value),
            status: 'planned',
            earlier: document.getElementById('qa-earlier')?.checked,
        };

        const saved = await saveChange(`${moveBase}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
            credentials: 'include',
            body: JSON.stringify(payload),
        }, form);
        if (!saved) return;

        closeModal();
        calendar.refetchEvents();
    });

    clientSearchInput?.addEventListener('input', () => {
        clientSearchInput.setCustomValidity('');
        if (clientIdInput.value) newClient(null, 0);
        clientIdInput.value = '';
        clientSuggestions.classList.add('hidden');
        suggestionItems = [];
        suggestionIndex = -1;
        if (!clientsSearchUrl) return;
        const term = clientSearchInput.value.trim();
        if (searchTimeout) clearTimeout(searchTimeout);
        if (!term) {
            clientSuggestions.classList.add('hidden');
            return;
        }
        searchTimeout = setTimeout(async () => {
            const response = await fetch(clientsSearchUrl + '?q=' + encodeURIComponent(term), {
                headers: { Accept: 'application/json' },
            }).catch(() => null);
            const data = response?.ok && !response.redirected ? await response.json().catch(() => null) : null;
            if (clientSearchInput.value.trim() !== term || clientIdInput.value) return;
            if (!Array.isArray(data)) {
                notify(await problem(response, 'Nie udało się wyszukać klienta. Wpisz nazwisko ponownie.'), form);
                return;
            }
            clearNotice(form);
            renderSuggestions(data);
        }, 200);
    });

    clientSearchInput?.addEventListener('keydown', (e) => {
        if (clientSuggestions.classList.contains('hidden')) return;
        if (!['ArrowDown', 'ArrowUp', 'Enter', 'Escape'].includes(e.key)) return;
        e.preventDefault();
        if (e.key === 'Escape') {
            clientSuggestions.classList.add('hidden');
            return;
        }
        if (e.key === 'Enter' && suggestionItems.length === 1) {
            selectSuggestion(suggestionItems[0]);
            return;
        }
        if (e.key === 'Enter' && suggestionIndex >= 0 && suggestionItems[suggestionIndex]) {
            selectSuggestion(suggestionItems[suggestionIndex]);
            return;
        }
        if (e.key === 'ArrowDown') {
            if (!suggestionItems.length) return;
            suggestionIndex = (suggestionIndex + 1) % suggestionItems.length;
            highlightSuggestion();
        }
        if (e.key === 'ArrowUp') {
            if (!suggestionItems.length) return;
            suggestionIndex = suggestionIndex <= 0 ? suggestionItems.length - 1 : suggestionIndex - 1;
            highlightSuggestion();
        }
    });

    function renderSuggestions(items) {
        if (!items.length) {
            clientSuggestions.innerHTML = '<li class="px-3 py-2 text-sm text-gray-500">Nie znaleziono klienta. Sprawdź nazwisko lub numer telefonu.</li>';
            clientSuggestions.classList.remove('hidden');
            suggestionItems = [];
            suggestionIndex = -1;
            return;
        }
        clientSuggestions.innerHTML = '';
        items.forEach(item => {
            const li = document.createElement('li');
            li.textContent = item.label;
            li.dataset.id = item.id;
            li.dataset.discount = item.discount;
            li.className = 'cursor-pointer px-3 py-2 text-sm hover:bg-gray-100';
            li.addEventListener('click', () => {
                selectSuggestion(li);
            });
            clientSuggestions.appendChild(li);
        });
        suggestionItems = Array.from(clientSuggestions.querySelectorAll('li[data-id]'));
        suggestionIndex = -1;
        clientSuggestions.classList.remove('hidden');
    }

    function highlightSuggestion() {
        suggestionItems.forEach((li, idx) => {
            li.classList.toggle('bg-indigo-50', idx === suggestionIndex);
            li.classList.toggle('text-indigo-700', idx === suggestionIndex);
        });
    }

    function selectSuggestion(li) {
        clientSearchInput.setCustomValidity('');
        newClient(li.dataset.id,li.dataset.discount);
        clientIdInput.value = li.dataset.id;
        clientSearchInput.value = li.textContent;
        clientSuggestions.classList.add('hidden');
        suggestionIndex = -1;
    }

    // Edit modal helpers
    function openEditModal(event) {
        clearNotice(editForm);
        if (!editModal) return;
        editing = event;
        editedClient(event.extendedProps.client_id,event.extendedProps.discount,event.extendedProps.earlier);
        document.getElementById('edit-status').value = event.extendedProps.status;
        editModal.dataset.id = event.id;
        editModal.dataset.updateUrl = `${window.location.origin}/appointments/${event.id}`;
        if (editAppointmentIdInput) editAppointmentIdInput.value = event.id;
        editWorkerSelect.value = event.getResources()[0]?.id || '';
        editServiceSelect.value = event.extendedProps.service_id || '';
        editDurationInput.value = event.extendedProps.duration_min || (event.end ? (event.end - event.start) / 60000 : 30);
        editPriceInput.value = event.extendedProps.price || '';
        editPriceInput.disabled = event.extendedProps.status === 'completed' && calendarEl.dataset.admin !== '1';
        const discountButton = document.getElementById('edit-discount');
        if (discountButton && editPriceInput.disabled) discountButton.hidden = true;
        editClientIdInput.value = event.extendedProps.client_id || '';
        editClientSearchInput.setCustomValidity('');
        editClientSearchInput.value = event.extendedProps.client_name || event.title;
        editStartPicker?.setDate(event.start, true);
        editBackdrop.classList.remove('hidden');
        warnEdit();
        checkEdit?.(event);
        editModal.classList.remove('hidden');
        editModal.classList.add('flex');
    }

    function closeEditModal() {
        if (!editModal) return;
        editBackdrop.classList.add('hidden');
        editModal.classList.add('hidden');
        editModal.classList.remove('flex');
    }

    editCloseBtns.forEach(btn => btn?.addEventListener('click', closeEditModal));

    if (!editDeleteBtn) {
        console.warn('Brak przycisku usuwania wizyty (#edit-delete)');
    } else {
        editDeleteBtn.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (!editModal) return;
            const appointmentId = editModal.dataset.id;
            if (!appointmentId) {
                console.warn('Brak id wizyty w modalu');
                return;
            }
            if (!confirm('Usunąć wizytę?')) return;
            const saved = await saveChange(`${moveBase}/${appointmentId}`, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    credentials: 'include',
            }, editForm);
            if (!saved) return;
            freed(editing);
            closeEditModal();
            calendar.refetchEvents();
        });
    }

    editServiceSelect?.addEventListener('change', () => {
        const selected = editServiceSelect.selectedOptions[0];
        const dur = selected?.dataset.duration;
        if (dur) editDurationInput.value = dur;
    });

    editForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!editClientIdInput.value) {
            editClientSearchInput.setCustomValidity('Wpisz imię lub telefon i wybierz klienta z listy.');
            editClientSearchInput.reportValidity();
            return;
        }
        const appointmentId = editAppointmentIdInput?.value || editModal?.dataset?.id;
        const updateUrl = appointmentId ? `${moveBase}/${appointmentId}` : moveBase;
        console.debug('Updating appointment', { appointmentId, updateUrl, payloadPreview: editStartInput.value });
        const payload = {
            worker_id: editWorkerSelect.value,
            client_id: editClientIdInput.value,
            service_id: editServiceSelect.value,
            starts_at: editStartInput.value,
            duration_min: editDurationInput.value,
            price_charged: normalizePrice(editPriceInput.value),
            status: document.getElementById('edit-status').value,
            earlier: document.getElementById('edit-earlier')?.checked,
            appointment_id: appointmentId || null,
        };

        const saved = await saveChange(updateUrl, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
            },
            credentials: 'include',
            body: JSON.stringify(payload),
        }, editForm);
        if (!saved) return;

        if (payload.status === 'cancelled' || payload.worker_id !== editing.getResources()[0]?.id ||
            payload.starts_at !== editStartPicker.formatDate(editing.start,'Y-m-d H:i') ||
            Number(payload.duration_min) < editing.extendedProps.duration_min) freed(editing);
        closeEditModal();
        calendar.refetchEvents();
    });

    editClientSearchInput?.addEventListener('input', () => {
        editClientSearchInput.setCustomValidity('');
        if (editClientIdInput.value) editedClient(null, 0);
        editClientIdInput.value = '';
        editClientSuggestions.classList.add('hidden');
        editSuggestionItems = [];
        editSuggestionIndex = -1;
        if (!clientsSearchUrl) return;
        const term = editClientSearchInput.value.trim();
        if (searchTimeout) clearTimeout(searchTimeout);
        if (!term) {
            editClientSuggestions.classList.add('hidden');
            return;
        }
        searchTimeout = setTimeout(async () => {
            const response = await fetch(clientsSearchUrl + '?q=' + encodeURIComponent(term), {
                headers: { Accept: 'application/json' },
            }).catch(() => null);
            const data = response?.ok && !response.redirected ? await response.json().catch(() => null) : null;
            if (editClientSearchInput.value.trim() !== term || editClientIdInput.value) return;
            if (!Array.isArray(data)) {
                notify(await problem(response, 'Nie udało się wyszukać klienta. Wpisz nazwisko ponownie.'), editForm);
                return;
            }
            clearNotice(editForm);
            renderEditSuggestions(data);
        }, 200);
    });

    function renderEditSuggestions(items) {
        if (!items.length) {
            editClientSuggestions.innerHTML = '<li class="px-3 py-2 text-sm text-gray-500">Nie znaleziono klienta. Sprawdź nazwisko lub numer telefonu.</li>';
            editClientSuggestions.classList.remove('hidden');
            editSuggestionItems = [];
            editSuggestionIndex = -1;
            return;
        }
        editClientSuggestions.innerHTML = '';
        items.forEach(item => {
            const li = document.createElement('li');
            li.textContent = item.label;
            li.dataset.id = item.id;
            li.dataset.discount = item.discount;
            li.className = 'cursor-pointer px-3 py-2 text-sm hover:bg-gray-100';
            li.addEventListener('click', () => selectEditSuggestion(li));
            editClientSuggestions.appendChild(li);
        });
        editSuggestionItems = Array.from(editClientSuggestions.querySelectorAll('li[data-id]'));
        editSuggestionIndex = -1;
        editClientSuggestions.classList.remove('hidden');
    }

    editClientSearchInput?.addEventListener('keydown', (e) => {
        if (editClientSuggestions.classList.contains('hidden')) return;
        if (!['ArrowDown', 'ArrowUp', 'Enter', 'Escape'].includes(e.key)) return;
        e.preventDefault();
        if (e.key === 'Escape') {
            editClientSuggestions.classList.add('hidden');
            return;
        }
        if (e.key === 'Enter' && editSuggestionItems.length === 1) {
            selectEditSuggestion(editSuggestionItems[0]);
            return;
        }
        if (e.key === 'Enter' && editSuggestionIndex >= 0 && editSuggestionItems[editSuggestionIndex]) {
            selectEditSuggestion(editSuggestionItems[editSuggestionIndex]);
            return;
        }
        if (e.key === 'ArrowDown') {
            if (!editSuggestionItems.length) return;
            editSuggestionIndex = (editSuggestionIndex + 1) % editSuggestionItems.length;
            highlightEditSuggestion();
        }
        if (e.key === 'ArrowUp') {
            if (!editSuggestionItems.length) return;
            editSuggestionIndex = editSuggestionIndex <= 0 ? editSuggestionItems.length - 1 : editSuggestionIndex - 1;
            highlightEditSuggestion();
        }
    });

    function highlightEditSuggestion() {
        editSuggestionItems.forEach((li, idx) => {
            li.classList.toggle('bg-indigo-50', idx === editSuggestionIndex);
            li.classList.toggle('text-indigo-700', idx === editSuggestionIndex);
        });
    }

    function selectEditSuggestion(li) {
        editClientSearchInput.setCustomValidity('');
        editedClient(li.dataset.id,li.dataset.discount);
        editClientIdInput.value = li.dataset.id;
        editClientSearchInput.value = li.textContent;
        editClientSuggestions.classList.add('hidden');
        editSuggestionIndex = -1;
    }
});
