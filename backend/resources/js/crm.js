import { notify, problem } from './messages';
export function clientTools(prefix, price, service) {
    const card = document.getElementById(prefix + '-card');
    const apply = document.getElementById(prefix + '-discount');
    const earlier = document.getElementById(prefix + '-earlier');
    return (id, discount, waiting = false) => {
        if (earlier) earlier.checked = waiting;
        card.hidden = !id;
        if (id) card.href = '/clients/' + id + '/card';
        if (!apply) return;
        apply.hidden = !id || !(Number(discount) > 0);
        apply.textContent = 'Zastosuj rabat ' + Number(discount) + '% od ceny usługi';
        apply.onclick = () => {
            const amount = service.selectedOptions[0]?.dataset.price;
            if (!amount) return notify('Ta usługa nie ma ceny w cenniku. Wpisz cenę ręcznie.', price.form);
            price.value = (Number(amount) * (1 - Number(discount) / 100)).toFixed(2);
        };
    };
}

export function waitSuggestions(picker) {
    const dialog = document.getElementById('wait-dialog');
    return async (worker, start, minutes, manual = false) => {
        if (!dialog || !worker || !start || !(minutes > 0)) return;
        const url = new URL(dialog.dataset.url);
        url.search = new URLSearchParams({worker, start:picker.formatDate(start,'Y-m-d H:i'),minutes});
        try {
            const response = await fetch(url,{headers:{Accept:'application/json'}});
            if (!response.ok || response.redirected) {
                if (manual) notify(await problem(response, 'Nie udało się pobrać listy. Spróbuj ponownie.'), document.getElementById('quick-appointment-form'));
                return;
            }
            const html = (await response.text()).trim();
            if (!manual && !html) return;
            document.getElementById('wait-results').innerHTML = html || 'Brak pasujących zgłoszeń.';
            dialog.showModal();
        } catch {
            if (manual) notify('Sprawdź połączenie i spróbuj ponownie.', document.getElementById('quick-appointment-form'));
        }
    };
}
