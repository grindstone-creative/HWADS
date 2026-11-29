(() => {
    'use strict';
    const form = document.getElementById('hpads-usb-form');
    if (!form) return;
    const download = document.getElementById('hpads-usb-download');
    const send = document.getElementById('hpads-usb-send');
    const preview = form.querySelector('[type=submit]');
    const status = document.getElementById('hpads-usb-status');
    const summary = document.getElementById('hpads-usb-summary');
    const location = document.getElementById('hpads-usb-fill');
    const slots = [...form.querySelectorAll('select[name^="tv["]')];
    let plan;
    let preparedBatch;
    let busy = false;

    function resetPlan() {
        plan = null;
        preparedBatch = null;
        download.disabled = send.disabled = true;
        summary.replaceChildren();
    }
    function fillSlots() {
        const choices = [...slots[0].options]
            .filter(option => option.dataset.location === location.value);
        slots.forEach((slot, i) => { slot.value = choices[i]?.value || ''; });
        resetPlan();
        status.textContent = choices.length > slots.length ? 'Only the first nine TVs fit in an export.' : '';
    }
    form.addEventListener('input', resetPlan);
    location.addEventListener('change', fillSlots);
    if (location.value) fillSlots();
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const body = new URLSearchParams(new FormData(form));
        const seconds = Number(body.get('seconds'));
        for (const [key, value] of [...body]) if (!value) body.delete(key);
        body.set('action', 'hpads_usb_plan');
        body.set('nonce', HPADSUSB.nonce);
        plan = null;
        download.disabled = send.disabled = true;
        summary.replaceChildren();
        const snapshot = JSON.stringify([...new FormData(form)]);
        busy = preview.disabled = true;
        status.textContent = 'Preparing rotation…';
        try {
            const response = await fetch(HPADSUSB.url, {method:'POST', body, signal:AbortSignal.timeout(30000)});
            const result = await response.json();
            if (!result.success) throw Error(result.data?.message || 'Could not prepare export.');
            if (snapshot !== JSON.stringify([...new FormData(form)])) {
                status.textContent = 'Settings changed. Preview again.';
                return;
            }
            plan = result.data;
            for (const [tv, entry] of Object.entries(plan.tvs)) {
                const row = document.createElement('li');
                const mix = entry.mix.map(group => group.title + ' ' + group.slides).join(', ');
                row.textContent = tv + ' — ' + entry.title + ': ' + entry.slides.length + ' JPEGs, ' +
                    entry.slides.length * seconds + ' seconds per loop. ' + mix;
                summary.append(row);
            }
            status.textContent = 'Review the rotation, then download.';
            download.disabled = false;
            send.disabled = !plan.ticket;
        } catch (error) {
            status.textContent = error.message;
        } finally {
            busy = preview.disabled = false;
        }
    });

    async function image(url) {
        const response = await fetch(url, {signal:AbortSignal.timeout(30000)});
        if (!response.ok) throw Error('A published image could not be downloaded (HTTP ' + response.status + ').');
        return createImageBitmap(await response.blob());
    }

    function overlayText(ctx, overlay, x, y, width, canvas) {
        const size = Math.max(1, Math.min(15, Number(overlay.size) || 4)) * canvas.width / 100;
        const font = HWADSOverlays.fontName(overlay);
        ctx.font = (overlay.font_asset?.style||'normal')+' '+HWADSOverlays.fontWeight(overlay)+' '+size + 'px ' + font;
        ctx.textBaseline = 'top';
        const lines = [];
        for (const paragraph of String(overlay.text || '').split('\n')) {
            let line = '';
            for (const word of paragraph.split(/\s+/)) {
                const next = line ? line + ' ' + word : word;
                if (line && ctx.measureText(next).width > width) { lines.push(line); line = word; }
                else line = next;
            }
            lines.push(line);
        }
        y = Math.min(y, Math.max(0, canvas.height - lines.length * size * 1.2));
        if (overlay.background) {
            ctx.fillStyle = overlay.background;
            ctx.fillRect(x, y, width, lines.length * size * 1.2);
        }
        ctx.fillStyle = overlay.color || '#fff';
        const align = ['left','center','right'].includes(overlay.align) ? overlay.align : 'left';
        ctx.textAlign = align;
        const left = align === 'center' ? x + width / 2 : align === 'right' ? x + width : x;
        lines.forEach((line, index) => ctx.fillText(line, left, y + index * size * 1.2, width));
    }

    async function render(item) {
        await Promise.all((item.overlays||[]).filter(o=>o.type==='text').map(HWADSOverlays.loadFont));
        const canvas = document.createElement('canvas');
        const portrait = item.orientation === 'vertical';
        canvas.width = portrait ? 1080 : 1920;
        canvas.height = portrait ? 1920 : 1080;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#000';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        const base = await image(item.url);
        const scale = Math.min(canvas.width / base.width, canvas.height / base.height);
        ctx.drawImage(base, (canvas.width - base.width * scale) / 2,
            (canvas.height - base.height * scale) / 2, base.width * scale, base.height * scale);
        base.close();
        for (const overlay of item.overlays || []) {
            const width = Math.min(canvas.width, canvas.width * (Number(overlay.width) || 30) / 100);
            const x = Math.max(0, Math.min(canvas.width - width, canvas.width * Number(overlay.x || 0) / 100));
            const y = canvas.height * Number(overlay.y || 0) / 100;
            if (overlay.type === 'image') {
                const bitmap = await image(overlay.url);
                const height = width * bitmap.height / bitmap.width;
                ctx.drawImage(bitmap, x, Math.max(0, Math.min(y, canvas.height - height)), width, height);
                bitmap.close();
            } else {
                overlayText(ctx, overlay, x, y, width, canvas);
            }
        }
        if (item.qr_enabled) {
            if (!/^https?:\/\//i.test(item.qr_url || '')) throw Error('A published QR is missing a valid destination URL. Update the playlist and preview again.');
            const layout = item.qr_layout || {};
            const qr = HPADSQRCode.QrCode.encodeText(item.qr_url, HPADSQRCode.QrCode.Ecc.QUARTILE);
            const modules = qr.size + 8;
            // Preserve the editor's full box; rounding the module pitch shrinks dense QR codes.
            const size = canvas.width * (Number(layout.size) || 15) / 100;
            const pitch = size / modules;
            const x = Math.max(0, Math.min(canvas.width - size, canvas.width * (layout.x ?? 82) / 100));
            const y = Math.max(0, Math.min(canvas.height - size, canvas.height * (layout.y ?? 70) / 100));
            ctx.fillStyle = layout.background || '#ffffff';
            ctx.fillRect(x, y, size, size);
            ctx.fillStyle = layout.foreground || '#000000';
            for (let j = 0; j < qr.size; j++) for (let i = 0; i < qr.size; i++) {
                if (qr.getModule(i, j)) {
                    const left = Math.round(x + (i + 4) * pitch);
                    const top = Math.round(y + (j + 4) * pitch);
                    ctx.fillRect(left, top, Math.round(x + (i + 5) * pitch) - left,
                        Math.round(y + (j + 5) * pitch) - top);
                }
            }
        }
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.9));
        if (!blob) throw Error('Could not encode a JPEG.');
        return new Uint8Array(await blob.arrayBuffer());
    }

    const crcTable = Uint32Array.from({length:256}, (_, i) => {
        for (let bit = 0; bit < 8; bit++) i = (i >>> 1) ^ ((i & 1) ? 0xedb88320 : 0);
        return i;
    });
    function crc32(bytes) {
        let crc = 0xffffffff;
        for (const byte of bytes) crc = (crc >>> 8) ^ crcTable[(crc ^ byte) & 255];
        return (crc ^ 0xffffffff) >>> 0;
    }

    // JPEGs are already compressed. Store them directly in the ZIP.
    function archive(entries) {
        const encoder = new TextEncoder();
        const parts = [];
        const directory = [];
        // ZIP uses local DOS time, with two-second precision.
        const now = new Date();
        const year = Math.max(1980, Math.min(2107, now.getFullYear()));
        const modifiedDate = ((year - 1980) << 9) | ((now.getMonth() + 1) << 5) | now.getDate();
        const modifiedTime = (now.getHours() << 11) | (now.getMinutes() << 5) | (now.getSeconds() >> 1);
        let offset = 0, directorySize = 0;
        for (const [path, bytes, crc] of entries) {
            const name = encoder.encode(path);
            const local = new Uint8Array(30 + name.length);
            const header = new DataView(local.buffer);
            header.setUint32(0, 0x04034b50, true);
            header.setUint16(4, 20, true);
            header.setUint16(10, modifiedTime, true);
            header.setUint16(12, modifiedDate, true);
            header.setUint32(14, crc, true);
            header.setUint32(18, bytes.length, true);
            header.setUint32(22, bytes.length, true);
            header.setUint16(26, name.length, true);
            local.set(name, 30);
            const central = new Uint8Array(46 + name.length);
            const record = new DataView(central.buffer);
            record.setUint32(0, 0x02014b50, true);
            record.setUint16(4, 20, true);
            central.set(local.subarray(4, 30), 6);
            record.setUint32(42, offset, true);
            central.set(name, 46);
            directory.push(central);
            directorySize += central.length;
            parts.push(local, bytes);
            offset += local.length + bytes.length;
        }
        const end = new DataView(new ArrayBuffer(22));
        end.setUint32(0, 0x06054b50, true);
        end.setUint16(8, entries.length, true);
        end.setUint16(10, entries.length, true);
        end.setUint32(12, directorySize, true);
        end.setUint32(16, offset, true);
        return new Blob([...parts, ...directory, end.buffer], {type:'application/zip'});
    }

    async function verifyCurrentPlan(selected) {
        const body = new URLSearchParams(new FormData(form));
        for (const [key, value] of [...body]) if (!value) body.delete(key);
        body.set('action', 'hpads_usb_plan');
        body.set('nonce', HPADSUSB.nonce);
        const response = await fetch(HPADSUSB.url, {method:'POST', body, signal:AbortSignal.timeout(30000)});
        const result = await response.json();
        if (!response.ok || !result.success) throw Error(result.data?.message || 'Could not verify the latest published export.');
        if (plan !== selected) throw Error('Settings changed. Preview the export again.');
        if (JSON.stringify(result.data.tvs) !== JSON.stringify(selected.tvs)) {
            resetPlan();
            throw Error('Published content changed since this preview. Preview the export again before downloading or sending.');
        }
        selected.ticket = result.data.ticket;
    }

    async function exportBatch(publish) {
        if (!plan || busy) return;
        const selected = plan;
        busy = preview.disabled = download.disabled = send.disabled = true;
        try {
            status.textContent = 'Checking latest published content…';
            await verifyCurrentPlan(selected);
            // Reuse the exact archive across download, send and transport retries.
            // Tickets authorize sending and are deliberately excluded from the artwork key.
            const key = JSON.stringify(selected.tvs);
            if (!preparedBatch || preparedBatch.key !== key) {
                const entries = [];
                const rendered = new Map();
                let totalBytes = 0;
                for (const [tv, entry] of Object.entries(selected.tvs)) {
                    for (const [i, item] of entry.slides.entries()) {
                        status.textContent = 'Rendering ' + tv + ' · ' + (i + 1) + ' / ' + entry.slides.length;
                        const itemKey = JSON.stringify(item);
                        if (!rendered.has(itemKey)) {
                            const bytes = await render(item);
                            if (plan !== selected) throw Error('Settings changed. Preview the export again.');
                            rendered.set(itemKey, [bytes, crc32(bytes)]);
                        }
                        const result = rendered.get(itemKey);
                        totalBytes += result[0].length;
                        if (totalBytes > 250 * 1024 * 1024) throw Error('Export exceeds 250 MB. Export fewer TVs per batch.');
                        entries.push([tv + '/' + String(i + 1).padStart(3, '0') + '.jpg', ...result]);
                    }
                }
                await verifyCurrentPlan(selected);
                preparedBatch = {key, zip:archive(entries), count:entries.length, totalBytes};
            }
            if (plan !== selected) throw Error('Settings changed. Preview the export again.');
            const {zip, count, totalBytes} = preparedBatch;
            if (publish) {
                status.textContent = 'Sending batch…';
                const body = new FormData();
                body.set('action','hpads_usb_send');
                body.set('nonce',HPADSUSB.nonce);
                body.set('ticket',selected.ticket);
                body.set('batch',zip,'hivertise-usb.zip');
                const response = await fetch(HPADSUSB.url,{method:'POST',body,signal:AbortSignal.timeout(300000)});
                const result = await response.json();
                if (!result.success) throw Error(result.data?.message || 'The batch could not be sent.');
                status.textContent = 'Batch ready for the authorized USB writers at this location.';
                if (result.data.admin_download_url) {
                    const link = document.createElement('a');
                    link.href = result.data.admin_download_url;
                    link.textContent = 'Download latest saved batch';
                    status.append(' ', link);
                }
            } else {
                const url = URL.createObjectURL(zip);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'hivertise-usb.zip';
                link.click();
                setTimeout(() => URL.revokeObjectURL(url), 60000);
                status.textContent = count + ' JPEGs · ' + (totalBytes / 1048576).toFixed(1) + ' MB.';
            }
        } catch (error) {
            status.textContent = 'Export failed. ' + error.message;
        } finally {
            busy = preview.disabled = false;
            download.disabled = !plan;
            send.disabled = !plan?.ticket;
        }
    }
    download.addEventListener('click',()=>exportBatch(false));
    send.addEventListener('click',()=>exportBatch(true));
})();
