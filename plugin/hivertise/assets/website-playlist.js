(() => {
    'use strict';
    const stage = document.getElementById('hive-carousel');
    const row = document.getElementById('hive-cards');
    const prev = document.getElementById('hive-prev');
    const next = document.getElementById('hive-next');
    const dots = document.getElementById('hive-dots');
    let data = JSON.parse(document.getElementById('hive-carousel-data').textContent);
    let cards = new Map();
    const photoTurns = new Map();
    let anchor = 0, timer, paused = false, hovered = false, interactionTimer, pointer, swiped = 0;
    const startingPoint = !data.preview && data.display.autoplay ? Math.random() : 0;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');

    function scheduled(item) {
        const now = Date.now();
        return (!item.start || Date.parse(item.start) <= now) && (!item.end || Date.parse(item.end) > now);
    }

    // Move through one active placement from each source in turn.
    function rotation() {
        const weighted = HIVEWebsiteRotation(data.groups,data.now||Date.now(),data.fallback||[]);
        const offset = Math.floor(startingPoint * weighted.length);
        return offset ? weighted.slice(offset).concat(weighted.slice(0, offset)) : weighted;
    }

    async function imageWithQr(item) {
        const source = new Image();
        source.decoding = 'async';
        source.src = item.url;
        if (source.decode) await source.decode();
        else await new Promise((resolve,reject)=>{source.onload=resolve;source.onerror=reject;});
        const ratioWidth = Math.max(1,Number(item.width)||16);
        const ratioHeight = Math.max(1,Number(item.height)||9);
        const scale = Math.min(1280/ratioWidth,1280/ratioHeight);
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1,Math.round(ratioWidth*scale));
        canvas.height = Math.max(1,Math.round(ratioHeight*scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#171717';
        ctx.fillRect(0,0,canvas.width,canvas.height);
        const fit = Math.min(canvas.width/source.naturalWidth,canvas.height/source.naturalHeight);
        const imageWidth = source.naturalWidth*fit, imageHeight = source.naturalHeight*fit;
        ctx.drawImage(source,(canvas.width-imageWidth)/2,(canvas.height-imageHeight)/2,imageWidth,imageHeight);

        const layout = item.qr_layout||{};
        const qr = HPADSQRCode.QrCode.encodeText(item.qr_url,HPADSQRCode.QrCode.Ecc.QUARTILE);
        const size = canvas.width*Math.max(1,Math.min(35,Number(layout.size)||15))/100;
        const modules = qr.size+8, pitch = size/modules;
        const x = Math.max(0,Math.min(canvas.width-size,canvas.width*Number(layout.x??82)/100));
        const y = Math.max(0,Math.min(canvas.height-size,canvas.height*Number(layout.y??70)/100));
        ctx.fillStyle = /^#[a-f\d]{6}$/i.test(layout.background||'')?layout.background:'#ffffff';
        ctx.fillRect(x,y,size,size);
        ctx.fillStyle = /^#[a-f\d]{6}$/i.test(layout.foreground||'')?layout.foreground:'#000000';
        for(let row=0;row<qr.size;row++)for(let column=0;column<qr.size;column++)if(qr.getModule(column,row)){
            const left=Math.round(x+(column+4)*pitch),top=Math.round(y+(row+4)*pitch);
            ctx.fillRect(left,top,Math.round(x+(column+5)*pitch)-left,Math.round(y+(row+5)*pitch)-top);
        }
        const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',0.86));
        if(!blob)throw Error('Could not combine the published QR with its image.');
        return URL.createObjectURL(blob);
    }

    function impression(card, item, media, metrics) {
        if (data.preview || !metrics) return () => {};
        let timeout, done = false, visible = false;
        const stop = () => {
            clearTimeout(timeout);
            observer.disconnect();
            document.removeEventListener('visibilitychange', check);
            media.removeEventListener('load', check);
            media.removeEventListener('playing', check);
            media.removeEventListener('pause', check);
        };
        function check() {
            clearTimeout(timeout);
            const ready = item.video ? media.readyState >= 2 && !media.paused : media.naturalWidth > 0;
            if (done || !visible || !ready || document.visibilityState !== 'visible') return;
            timeout = setTimeout(() => {
                if (!card.isConnected || document.visibilityState !== 'visible' || !scheduled(item) ||
                    (item.video && media.paused)) return;
                done = true;
                stop();
                const {endpoint, host, ...event} = metrics;
                Object.assign(event, {placement_id:item.id, revision:item.revision, variant_id:item.variant_id||0, event_id:crypto.randomUUID(),
                    source:metrics.embed_source || 'unknown'});
                fetch(endpoint, {method:'POST', credentials:'omit', headers:{'Content-Type':'application/json'},
                    body:JSON.stringify(event), keepalive:true}).catch(() => {});
            }, 1000);
        }
        const observer = new IntersectionObserver(entries => {
            visible = entries[0].intersectionRatio >= 0.5;
            check();
        }, {threshold:[0, 0.5]});
        document.addEventListener('visibilitychange', check);
        media.addEventListener('load', check);
        media.addEventListener('playing', check);
        media.addEventListener('pause', check);
        observer.observe(card);
        return stop;
    }

    function cardFor({item, metrics}) {
        const card = document.createElement('a');
        card.className = 'hive-card';
        card.setAttribute('aria-label', item.title || 'Ad');
        card.href = item.href;
        card.target = '_blank';
        card.rel = 'noopener noreferrer';
        card.addEventListener('click', event => {
            if (data.preview || !scheduled(item) || Date.now() < swiped) event.preventDefault();
        });
        const art = document.createElement('div');
        art.className = 'hive-art';
        const ratio = Number(item.width || 16) / Number(item.height || 9);
        art.style.width = Math.min(100, ratio / (16 / 9) * 100) + '%';
        art.style.height = Math.min(100, (16 / 9) / ratio * 100) + '%';
        const media = document.createElement(item.video ? 'video' : 'img');
        if (item.video) {
            media.muted = true;
            media.playsInline = true;
            media.loop = true;
            media.preload = 'metadata';
        } else {
            media.alt = item.title || '';
            media.decoding = 'async';
            media.loading = 'eager';
            media.fetchPriority = 'high';
        }
        const bakeQr = !item.video && item.qr_enabled && /^https?:\/\//i.test(item.qr_url||'');
        let compositeUrl = '', cancelled = false;
        if(bakeQr){
            media.style.visibility='hidden';
            HWADSOverlays.render(art,{...item,qr_enabled:false});
            imageWithQr(item).then(url=>{
                compositeUrl=url;
                if(cancelled){URL.revokeObjectURL(url);return;}
                media.src=url;
                media.style.visibility='';
            }).catch(()=>{
                if(cancelled)return;
                media.src=item.url;
                media.style.visibility='';
                HWADSOverlays.render(art,item);
            });
        }else{
            media.src = item.url;
            HWADSOverlays.render(art,item);
        }
        art.append(media);
        card.append(art);
        const stopImpression=impression(card,item,media,metrics);
        return {card,media,cleanup:()=>{cancelled=true;stopImpression();if(compositeUrl)URL.revokeObjectURL(compositeUrl);}};
    }

    function reportHeight() {
        if (parent !== window) {
            parent.postMessage({type:'hive-website-height', height:Math.max(1, stage.getBoundingClientRect().height)}, '*');
        }
    }

    function render(step=0) {
        clearTimeout(timer);
        const {display} = data;
        const width = stage.clientWidth;
        const list = rotation();
        const count = Math.min(list.length, display.mode === 'single' ? 1 :
            width < 768 ? display.mobile : width < 1024 ? display.tablet : display.desktop);
        const previousAnchor=anchor;
        const previousLead=cards.keys().next().value;
        if (list.length) {
            anchor += step;
            anchor = display.loop ? (anchor % list.length + list.length) % list.length :
                Math.max(0, Math.min(anchor, list.length - count));
        } else anchor = 0;
        stage.style.setProperty('--visible', Math.max(1, count));
        stage.style.setProperty('--gap', display.gap + 'px');
        stage.style.setProperty('--padding', display.padding + 'px');
        const fresh = new Map();
        const canMove = list.length > count;
        const hasAlbums = list.some(selection => selection.item.photos?.length > 1);
        const turnInPlace = !!step && !canMove;
        for (let index = 0; index < count; index++) {
            const selection = list[(anchor + index) % list.length];
            const key = selection.item.id + ':' + selection.item.revision + ':' + (selection.metrics?.version || 0);
            const album = selection.item.photos;
            const retained = cards.get(key);
            const repeatedTurn=index===0 && anchor!==previousAnchor && key===previousLead;
            if (retained && !((turnInPlace || repeatedTurn) && album?.length > 1)) {
                fresh.set(key, retained);
            } else if (album?.length > 1) {
                const previous = photoTurns.get(key);
                const photo = previous === undefined ? 0 : (previous + (step < 0 ? -1 : 1) + album.length) % album.length;
                photoTurns.set(key, photo);
                fresh.set(key, cardFor({...selection, item:{...selection.item, ...album[photo]}}));
            } else {
                fresh.set(key, cardFor(selection));
            }
        }
        for (const [key, {card, media, cleanup}] of cards) {
            if (fresh.get(key)?.card === card) continue;
            if (media.tagName === 'VIDEO') media.pause();
            cleanup();
            card.remove();
        }
        let slot = row.firstElementChild;
        for (const {card, media} of fresh.values()) {
            if (card !== slot) {
                row.insertBefore(card, slot);
                if (step && !reduced.matches && display.transition) {
                    card.animate([{opacity:0.75,transform:'translateX('+(step > 0 ? '3%' : '-3%')+')'},
                        {opacity:1,transform:'translateX(0)'}], {duration:display.transition,easing:'ease-out'});
                }
            } else slot = slot.nextElementSibling;
            if (media.tagName === 'VIDEO') {
                if (!display.autoplay || paused || document.visibilityState !== 'visible') media.pause();
                else media.play().catch(() => {});
            }
        }
        cards = fresh;
        prev.hidden = next.hidden = !display.arrows || (!canMove && !hasAlbums);
        prev.disabled = canMove && !display.loop && anchor === 0;
        next.disabled = canMove && !display.loop && anchor >= list.length - count;
        prev.setAttribute('aria-label',canMove?'Previous ad':'Previous photo');
        next.setAttribute('aria-label',canMove?'Next ad':'Next photo');
        if (display.autoplay && !paused && (canMove || hasAlbums) && !row.contains(document.activeElement) && document.visibilityState === 'visible' &&
            (!canMove || display.loop || !next.disabled)) {
            timer = setTimeout(() => render(1), (width < 768 ? display.mobile_seconds : display.seconds) * 1000);
        }
        if (dots) {
            dots.hidden = !display.dots || !canMove;
            const total=display.loop?list.length:Math.max(1,list.length-count+1);
            while(dots.children.length>total)dots.lastElementChild.remove();
            while(dots.children.length<total){
                const dot=document.createElement('button');dot.type='button';dot.className='hive-dot';
                dot.onclick=()=>{anchor=Number(dot.dataset.index);render();};dots.append(dot);
            }
            [...dots.children].forEach((dot,index)=>{dot.dataset.index=index;dot.setAttribute('aria-label','Show ad '+(index+1));dot.setAttribute('aria-current',index===anchor?'true':'false');});
        }
        reportHeight();
    }

    prev.onclick = () => render(-1);
    next.onclick = () => render(1);
    paused = reduced.matches;
    stage.addEventListener('pointerenter',event=>{if(event.pointerType==='touch')return;hovered=true;paused=true;render();});
    stage.addEventListener('pointerleave',event=>{if(event.pointerType==='touch')return;hovered=false;paused=reduced.matches;render();});
    stage.addEventListener('click',()=>{clearTimeout(interactionTimer);paused=true;render();interactionTimer=setTimeout(()=>{paused=hovered||reduced.matches;render();},(stage.clientWidth<768?data.display.mobile_seconds:data.display.seconds)*1000);});
    document.addEventListener('visibilitychange', () => render());
    row.addEventListener('focusin', () => clearTimeout(timer));
    row.addEventListener('focusout', () => setTimeout(() => render(), 0));
    stage.addEventListener('keydown', event => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        render(event.key === 'ArrowLeft' ? -1 : 1);
    });
    stage.addEventListener('pointerdown', event => {
        if (data.display.swipe && event.isPrimary && event.button === 0 && !event.target.closest('button')) {
            pointer = {id:event.pointerId, x:event.clientX, y:event.clientY};
        }
    });
    stage.addEventListener('pointerup', event => {
        if (pointer?.id !== event.pointerId) return;
        const dx = event.clientX - pointer.x;
        const dy = event.clientY - pointer.y;
        pointer = null;
        if (Math.abs(dx) > 36 && Math.abs(dx) > Math.abs(dy)) {
            swiped = Date.now() + 300;
            render(dx < 0 ? 1 : -1);
        }
    });
    stage.addEventListener('pointercancel', () => { pointer = null; });
    window.addEventListener('message', event => {
        if (event.source === parent && event.data?.type === 'hive-website-measure') reportHeight();
        if (data.preview && event.source === parent && event.origin === location.origin) {
            if (event.data?.type === 'hive-website-preview' && event.data.data?.preview === true && Array.isArray(event.data.data.groups)) {
                for (const {card,media,cleanup} of cards.values()) { cleanup();if(media.tagName==='VIDEO')media.pause();card.remove(); }
                cards=new Map();photoTurns.clear();data={...event.data.data,display:{...data.display,...event.data.data.display}};anchor=0;render();
            } else if (event.data?.type === 'hive-website-select' && Number.isInteger(event.data.index)) { anchor=event.data.index;render(); }
        }
    });
    let previousWidth = 0;
    new ResizeObserver(() => {
        if (previousWidth === stage.clientWidth) return;
        previousWidth = stage.clientWidth;
        render();
    }).observe(stage);
    const url = new URL(location.href);
    url.searchParams.set('format','json');
    let tag = '';
    setInterval(async () => {
        if (data.preview || document.visibilityState !== 'visible') return;
        try {
            const response = await fetch(url, {cache:'no-store', headers:tag ? {'If-None-Match':tag} : {}});
            tag = response.headers.get('ETag') || '';
            if (response.status === 404 && data.groups.length) {
                data.groups = [];
                render();
            } else if (response.ok) {
                const updated = await response.json();
                if (JSON.stringify(updated) !== JSON.stringify(data)) {
                    data = updated;
                    render();
                }
            }
        } catch {}
    }, 60000);
    // Scheduling boundaries work even between publication refreshes.
    let lastRotation = '';
    setInterval(() => {
        const signature = rotation().map(record => record.item.id).join(',');
        if (signature !== lastRotation) {
            lastRotation = signature;
            render();
        }
    }, 1000);
    render();
})();
