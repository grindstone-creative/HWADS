(() => {
    if (window.hiveWebsiteFrameSizing) return;
    window.hiveWebsiteFrameSizing = true;
    const frames = () => document.querySelectorAll('iframe[data-hive-website-playlist]');
    const request = frame => {
        if (frame.contentDocument?.URL === 'about:blank') return;
        frame.contentWindow?.postMessage({type:'hive-website-measure'}, new URL(frame.src).origin);
    };
    window.addEventListener('message', event => {
        const {type, height} = event.data || {};
        if (type !== 'hive-website-height' || !Number.isFinite(height) || height < 1 || height > 3000) return;
        for (const frame of frames()) {
            if (event.source !== frame.contentWindow || event.origin !== new URL(frame.src).origin) continue;
            frame.style.aspectRatio = 'auto';
            frame.style.height = Math.ceil(height) + 'px';
            break;
        }
    });
    document.addEventListener('load', event => {
        if (event.target.matches?.('iframe[data-hive-website-playlist]')) request(event.target);
    }, true);
    frames().forEach(request);
})();
