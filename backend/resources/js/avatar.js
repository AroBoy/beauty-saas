const limit = 2 * 1024 * 1024;
const edge = 800;

export async function prepareAvatar(file) {
    const source = URL.createObjectURL(file);
    try {
        const image = new Image();
        image.src = source;
        await image.decode();
        const scale = Math.min(1, edge / Math.max(image.naturalWidth, image.naturalHeight));
        if (scale === 1 && file.size <= limit && ['image/jpeg','image/webp','image/png'].includes(file.type)) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.86));
        if (!blob || blob.size > limit) throw new Error('Nie udało się zmniejszyć zdjęcia.');
        return new File([blob], 'avatar.jpg', {type: 'image/jpeg'});
    } finally {
        URL.revokeObjectURL(source);
    }
}

export function initAvatar() {
    const input = document.getElementById('client-avatar-file');
    if (!input) return;
    const preview = document.getElementById('client-avatar-preview');
    const message = document.getElementById('client-avatar-message');
    const previous = preview.getAttribute('src');
    const submit = input.form.querySelector('[type=submit]');
    const size = file => Math.max(1, Math.round(file.size / 1024)) + ' KB';
    let url, revision = 0;
    input.form.addEventListener('submit', event => {
        if (submit.disabled) event.preventDefault();
    });
    input.addEventListener('change', async () => {
        const current = ++revision;
        const file = input.files[0];
        if (url) URL.revokeObjectURL(url);
        preview.hidden = !previous;
        if (previous) preview.src = previous;
        else preview.removeAttribute('src');
        message.textContent = '';
        message.classList.remove('text-red-600');
        submit.disabled = Boolean(file);
        if (!file) return;
        message.textContent = 'Przygotowuję zdjęcie…';
        try {
            const avatar = await prepareAvatar(file);
            if (current !== revision) return;
            if (avatar !== file) {
                const transfer = new DataTransfer();
                transfer.items.add(avatar);
                input.files = transfer.files;
            }
            url = URL.createObjectURL(avatar);
            preview.src = url;
            preview.hidden = false;
            message.textContent = avatar === file ? 'Gotowe · ' + size(file)
                : 'Zmniejszono zdjęcie z ' + size(file) + ' do ' + size(avatar) + '.';
        } catch {
            if (current !== revision) return;
            input.value = '';
            message.classList.add('text-red-600');
            message.textContent = 'Nie udało się przygotować zdjęcia. Wybierz plik JPG, PNG lub WebP.';
        } finally {
            if (current === revision) submit.disabled = false;
        }
    });
}
