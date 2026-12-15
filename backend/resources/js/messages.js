const uncertain = 'Nie wiadomo, czy zmiana została zapisana. Sprawdź kalendarz przed ponowną próbą.';

export async function problem(response, fallback = uncertain) {
    if (!response) return 'Sprawdź połączenie z internetem. ' + fallback;
    if (response.redirected || [401, 419].includes(response.status)) return 'Sesja wygasła. Zaloguj się ponownie.';
    if (response.status === 403) return 'Nie masz uprawnień do tej czynności. Skontaktuj się z administratorem salonu.';
    if (response.status === 404) return 'Nie znaleziono wpisu. Odśwież kalendarz i sprawdź, czy nadal jest na liście.';
    if (response.status === 429) return 'Poczekaj chwilę i spróbuj ponownie.';
    if (response.status === 422) {
        const data = await response.json().catch(() => null);
        const errors = Object.values(data?.errors ?? {}).flat();
        const messages = errors.filter(value => typeof value === 'string' &&
            !/^(The |validation\.)|[a-z]_[a-z]|SQLSTATE|<html/i.test(value));
        return [...new Set(messages)].join('\n') || 'Sprawdź klienta, usługę i termin wizyty.';
    }
    return fallback;
}

export function notify(message, form = null) {
    const parent = form || document.body;
    let box = parent.querySelector(':scope > .visit-error');
    if (!box) {
        box = document.createElement('div');
        box.className = 'visit-error';
        box.setAttribute('role', 'alert');
        if (form) form.querySelector('[type=submit]').parentElement.before(box);
        else parent.append(box);
    }
    box.textContent = message;
    box.hidden = false;
    if (form) {
        box.scrollIntoView({block:'nearest'});
    } else {
        const close = document.createElement('button');
        close.type = 'button';
        close.textContent = 'Zamknij';
        close.onclick = () => box.hidden = true;
        box.append(close);
    }
}

export function clearNotice(form) {
    const box = form.querySelector('.visit-error');
    if (box) box.hidden = true;
}

export async function saveChange(url, options, form) {
    if (form) clearNotice(form);
    const response = await fetch(url, options).catch(() => null);
    if (response?.ok && !response.redirected) return true;
    notify(await problem(response), form);
    return false;
}
