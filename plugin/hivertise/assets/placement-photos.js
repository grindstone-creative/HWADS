(() => {
    'use strict';
    const panel = document.querySelector('#hwads-photos');
    if (!panel) return;
    const sizing = panel.querySelector('#hwads-image-sizing');
    const mode = panel.querySelector('#hwads-photo-mode');
    const list = panel.querySelector('ol');
    const help = panel.querySelector('.hwads-photo-help');
    const status = panel.querySelector('[role="status"]');
    const input = panel.querySelector('input');
    const attachment = document.querySelector('#hwads-attachment');
    const orientation = document.querySelector('[name="hwads[orientation]"]');
    let photos = JSON.parse(panel.dataset.photos);
    let albumChange = false;

    function updatePreview(photo) {
        const id = photo ? photo.id : 0;
        attachment.value = id;
        albumChange = true;
        document.dispatchEvent(new CustomEvent('hwads:media-selected', {detail: photo || {}}));
        albumChange = false;
    }

    function action(label, index, handler, disabled = false) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button-small';
        button.textContent = label;
        button.setAttribute('aria-label', label + ' photo ' + (index + 1));
        button.disabled = disabled;
        button.addEventListener('click', handler);
        return button;
    }

    function move(index, offset) {
        const destination = index + offset;
        [photos[index], photos[destination]] = [photos[destination], photos[index]];
        updatePreview(photos[0]);
        draw();
        const buttons = list.children[destination].querySelectorAll('button');
        (buttons[offset < 0 ? 0 : 1].disabled ? buttons[offset < 0 ? 1 : 0] : buttons[offset < 0 ? 0 : 1]).focus();
    }

    function draw() {
        input.value = JSON.stringify(photos.map(photo => photo.id));
        sizing.disabled = photos.length === 0;
        list.hidden = help.hidden = mode.closest('p').hidden = photos.length < 2;
        mode.disabled = photos.length < 2;
        help.textContent = mode.value === 'rotation'
            ? 'Creatives take turns in this placement. Each creative has its own tracking.'
            : 'Photos play in this order, one per turn. The first photo is the cover. A QR on any photo opens the full album.';
        list.replaceChildren();
        photos.forEach((photo, index) => {
            const item = document.createElement('li');
            const image = document.createElement('img');
            image.src = photo.thumb || photo.url;
            image.alt = '';
            const name = document.createElement('span');
            name.textContent = (index === 0 ? 'Cover · ' : '') + (photo.title || 'Photo ' + (index + 1));
            const buttons = document.createElement('div');
            buttons.append(
                action('Earlier', index, () => move(index, -1), index === 0),
                action('Later', index, () => move(index, 1), index === photos.length - 1),
                action('Remove', index, () => {
                    photos.splice(index, 1);
                    updatePreview(photos[0]);
                    draw();
                    (list.children[Math.min(index, photos.length - 1)]?.querySelector('button:last-child') ||
                        panel.querySelector('#hwads-add-photos')).focus();
                })
            );
            item.append(image, name, buttons);
            list.append(item);
        });
        status.textContent = photos.length > 1 ? photos.length + ' photos in this placement.' : '';
    }

    panel.querySelector('#hwads-add-photos').addEventListener('click', () => {
        const frame = wp.media({
            title: 'Choose placement photos', button: {text:'Add photos'},
            multiple: 'add', library: {type:'image'}
        });
        frame.on('select', () => {
            const chosen = frame.state().get('selection').toJSON()
                .filter(photo => ['image/jpeg','image/png','image/webp'].includes(photo.mime));
            if (!chosen.length) {
                status.classList.remove('screen-reader-text');
                status.textContent = 'Choose JPG, PNG or WebP photos.';
                return;
            }
            status.classList.add('screen-reader-text');
            if (!sizing.value) sizing.value = 'fit';
            const ids = new Set(photos.map(photo => photo.id));
            photos.push(...chosen.filter(photo => !ids.has(photo.id)).map(photo => ({
                ...photo, thumb:photo.sizes?.thumbnail?.url
            })));
            updatePreview(photos[0]);
            draw();
        });
        frame.open();
    });

    document.addEventListener('hwads:media-selected', event => {
        if (albumChange) return;
        const photo = event.detail;
        photos = photo.type === 'image' ? [photo] : [];
        if (photos.length && !sizing.value) sizing.value = 'fit';
        draw();
        if (photos.length) updatePreview(photos[0]);
    });
    const refresh = () => { if (photos.length) updatePreview(photos[0]); };
    mode.addEventListener('change', draw);
    sizing.addEventListener('change', refresh);
    orientation?.addEventListener('change', refresh);
    draw();
    if (photos.length && (sizing.value || Number(attachment.value)!==photos[0].id)) refresh();
})();
