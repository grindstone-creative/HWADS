(() => {
    'use strict';

    const app = document.getElementById('hpm-app');
    const config = globalThis.hpmConfig;
    const renderer = globalThis.hpmRender;
    const formatNames = { print: 'Print PDF', tv: 'Landscape TV PNG', portrait: 'Portrait TV PNG' };
    let publicationNote = '';
    let state, logo, menuId, tab = 'editor', format = 'print', filter = '';
    let revisionPage = '';
    let compareTo = '', busy = false, dirty = false;
    const paneWidths = {};
    let refreshEditor = null;
    let sectionId = '', inspectorTab = 'section', fitPage = false;

    function el(tag, attrs = {}, ...children) {
        const node = document.createElement(tag);
        for (const [key, value] of Object.entries(attrs)) {
            if (key === 'class') node.className = value;
            else if (key in node && !key.startsWith('aria-')) node[key] = value;
            else node.setAttribute(key, value);
        }
        node.append(...children.flat());
        return node;
    }

    function button(label, run, primary = false) {
        return el('button', { type: 'button', class: primary ? 'button button-primary' : 'button', onclick: run }, label);
    }

    function input(label, value, onchange, attrs = {}) {
        const node = el('input', { type: 'text', value, 'aria-label': label, ...attrs });
        node.addEventListener('change', () => {
            try {
                onchange(node.type === 'checkbox' ? node.checked : node.value);
            } catch (error) {
                status(error.message, true);
                node.value = value;
            }
        });
        return node;
    }

    function select(label, options, value, onchange) {
        const node = el('select', { 'aria-label': label, onchange: () => onchange(node.value) },
            options.map(([key, name]) => el('option', { value: key }, name)));
        node.value = String(value);
        return node;
    }

    const field = (label, control) => el('label', {}, label, control);
    const menu = () => state.menus.find(entry => entry.id === menuId);
    function ensureDefaultPages(entry){
        entry.pages ||= [];let changed=false;
        for(const [id,name,key] of [['original-landscape','Landscape','tv'],['original-portrait','Portrait','portrait']]){
            if(entry.pages.some(page=>page.id===id))continue;
            const template=entry.templates[key],spec=renderer.formats[key],scale=spec.scale;
            const rendered=renderer.render(renderer.snapshot(entry),key,logo,undefined,'',backgroundFor(template));
            const blocks=rendered.regions.filter(region=>region.height>0).map(region=>{const source=template.blocks.find(block=>block.category===region.category)||{},text=source.fonts?.text||template.fonts.text,heading=source.fonts?.heading||template.fonts.heading,description=source.fonts?.description||template.fonts.description,styles={heading:{family:heading.family,size:heading.size*scale,color:heading.color||template.header,weight:700},name:{family:text.family,size:text.size*scale,color:text.color||template.ink,weight:600},description:{family:description.family,size:description.size*scale,color:description.color||template.ink,weight:400},price:{family:text.family,size:text.size*scale,color:text.color||template.ink,weight:600},detail:{family:text.family,size:text.size*scale,color:text.color||template.ink,weight:400}};return{id:'block-'+region.category,section:region.category,end:null,x:Math.max(0,Math.round(region.x*scale)),y:Math.max(0,Math.round(region.y*scale)),width:Math.max(1,Math.round(region.width*scale)),height:Math.max(1,Math.round(region.height*scale)),fontSize:Math.max(1,Math.round(text.size*scale)),heading:true,styles};});
            const page={id,name,kind:key==='tv'?'tv-landscape':'tv-portrait',width:key==='tv'?1920:1080,height:key==='tv'?1080:1920,background:template.background,image:structuredClone(template.image),blocks};
            const inset=Math.max(24,Math.round(page.width*.025)),gap=Math.max(20,Math.round(page.width*.018)),columnWidth=Math.floor((page.width-inset*2-gap*2)/3),columns=[[],[],[]];
            const order=template.blocks.map((block,index)=>[block.category,index,Math.max(0,Math.min(2,(block.column||1)-1))]);
            for(let pass=0;pass<5;pass++){
                const report=new Map(hpmPages.render(entry,page).reports.map(item=>[item.id,item.requiredHeight]));
                for(const block of page.blocks){const col=order.find(item=>item[0]===block.section)?.[2]||0;columns[col].push(block);block.x=inset+col*(columnWidth+gap);block.width=columnWidth;block.height=Math.max(40,Math.ceil((report.get(block.id)||60)+10));}
                let fits=true;for(let col=0;col<3;col++){let y=inset;for(const block of columns[col]){block.y=y;y+=block.height+12;}if(y>page.height-inset)fits=false;columns[col]=[];}
                if(fits&&pass>0)break;for(const block of page.blocks){for(const style of Object.values(block.styles))style.size=Math.max(8,Math.round(style.size*.84));block.fontSize=Math.max(8,Math.round(block.fontSize*.84));}
            }
            entry.pages.push(page);changed=true;
        }if(changed){const order={'original-landscape':0,'original-portrait':1};entry.pages.sort((a,b)=>(order[a.id]??2)-(order[b.id]??2));}return changed;
    }
    const categoryOptions = () => menu().categories.map(category => [category.id, category.name]);
    const revisionHistory = () => state.history[menuId] || [];
    const newId = prefix => prefix + '-' + crypto.getRandomValues(new Uint32Array(2)).join('-');

    function status(value, error = false) {
        const target = document.getElementById('hpm-status');
        target.className = 'hpm-status' + (error ? ' hpm-error' : '');
        target.textContent = value;
    }

    function markDirty() {
        dirty = true;
        status('Unsaved draft changes.');
    }

    function price(value) {
        const clean = value.trim().replace(/^\$/, '');
        if (clean === '') return '';
        if (!/^(?:[0-9]{1,4}(?:\.[0-9]{0,2})?|\.[0-9]{1,2})$/.test(clean)) {
            throw new Error('Enter a price from 0.00 to 9999.99 with up to two decimal places.');
        }
        return Number(clean).toFixed(2);
    }

    function output(ext, revision) {
        const url = new URL(config.output);
        url.searchParams.set('hpm_menu', menuId);
        url.searchParams.set('hpm_format', ext);
        if (revision) url.searchParams.set('hpm_revision', revision.id);
        return url.href;
    }

    function grid(headings, rows) {
        return el('div', { class: 'hpm-scroll' }, el('table', { class: 'widefat striped hpm-grid' },
            el('thead', {}, el('tr', {}, headings.map(label => el('th', { scope: 'col' }, label)))),
            el('tbody', {}, rows)));
    }

    function row(...columns) {
        return el('tr', {}, columns.map(column => el('td', {}, column)));
    }

    const backgrounds = new Map();
    function loadBackground(url) {
        if (!url) return Promise.resolve(null);
        if (!backgrounds.has(url)) {
            const image = new Image();
            image.crossOrigin = 'anonymous';
            image.src = url;
            const entry = { image: null };
            entry.ready = image.decode().then(() => (entry.image = image), () => null);
            backgrounds.set(url, entry);
        }
        return backgrounds.get(url).ready;
    }

    function backgroundFor(template) {
        return backgrounds.get(template.image.url)?.image || null;
    }

    function visualEditor() {
        const current = menu();
        const template = current.templates[format];
        const names = new Map(categoryOptions());
        const stage = el('div', { class: 'hpm-stage' });
        const viewport = el('div', { class: 'hpm-viewport' }, stage);
        const split = el('div', { class: 'hpm-visual-editor' });
        const divider = el('div', { class:'hpm-divider', role:'separator', tabIndex:0,
            'aria-orientation':'vertical','aria-label':'Resize menu settings' });
        let regionBounds, regions = [], dragged = '', dragOffset = null, dragGroup = [], marqueeStart = null;
        const selectedSections = new Set();
        const marquee = el('div', {class:'hpm-marquee', hidden:true, 'aria-hidden':'true'});
        const selectionActions = el('div', {class:'hpm-controls hpm-selection-actions', hidden:true});
        const isFreeform = () => template.mode === 'freeform';
        const previewBox = el('div', {class:'hpm-placement-preview', hidden:true, 'aria-hidden':'true'});
        const guides = ['vertical','horizontal'].map(axis => el('div', {class:'hpm-guide hpm-guide-' + axis, hidden:true, 'aria-hidden':'true'}));
        const indicator = el('div', { class:'hpm-drop-line', hidden:true, 'aria-hidden':'true' });
        const center = () => {
            const spec = renderer.formats[format];
            if (!viewport.clientWidth) return;
            const padding = getComputedStyle(viewport);
            const availableWidth = Math.max(1, viewport.clientWidth - parseFloat(padding.paddingLeft) - parseFloat(padding.paddingRight));
            const availableHeight = Math.max(1, viewport.clientHeight - parseFloat(padding.paddingTop) - parseFloat(padding.paddingBottom));
            const region = inspectorTab === 'section' && !fitPage && selectedSections.size < 2 ? regionBounds : null;
            const pageWidth = fitPage ? Math.min(availableWidth, availableHeight * spec.width / spec.height)
                : region ? Math.max(availableWidth, Math.min(spec.width * 1.4, (availableWidth - 36) * spec.width / region.width,
                    (availableHeight - 28) * spec.width / region.height)) : availableWidth;
            stage.style.width = pageWidth + 'px';
            viewport.scrollLeft = region ? stage.offsetLeft + (region.x + region.width / 2) * pageWidth / spec.width - viewport.clientWidth / 2 : 0;
            viewport.scrollTop = region ? stage.offsetTop + region.y * pageWidth / spec.width - 12 : 0;
        };
        function resize(width) {
            if (!split.clientWidth) return;
            const min = inspectorTab === 'section' ? 540 : 265;
            const max = split.clientWidth - 288;
            const value = Math.max(min, Math.min(width, max));
            paneWidths[inspectorTab] = value;
            split.style.setProperty('--sidebar-width', value + 'px');
            divider.setAttribute('aria-valuemin', min);
            divider.setAttribute('aria-valuemax', Math.max(min, max));
            divider.setAttribute('aria-valuenow', value);
            center();
        }
        divider.addEventListener('pointerdown', event => {
            divider.setPointerCapture(event.pointerId);
        });
        divider.addEventListener('pointermove', event => {
            if (divider.hasPointerCapture(event.pointerId)) resize(split.getBoundingClientRect().right - event.clientX);
        });
        divider.addEventListener('keydown', event => {
            if (!['ArrowLeft','ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            resize((paneWidths[inspectorTab] || 320) + (event.key === 'ArrowLeft' ? 24 : -24));
        });
        const warnings = el('div', { 'aria-live': 'polite' });
        const inspector = el('aside', { class: 'hpm-inspector', 'aria-label': 'Menu settings' });
        const blockById = () => template.blocks.find(block => block.category === sectionId);
        if (!blockById()) sectionId = template.blocks.find(block => block.category === 'starters')?.category || template.blocks[0]?.category || '';

        if (sectionId) selectedSections.add(sectionId);

        function selectSection(id, focus = false, multiple = false) {
            if (!multiple) selectedSections.clear();
            if (multiple && selectedSections.has(id)) selectedSections.delete(id);
            else selectedSections.add(id);
            sectionId = selectedSections.has(id) ? id : [...selectedSections].at(-1) || id;
            inspectorTab = 'section';
            refresh();
            inspectorContent();
            if (focus) inspector.querySelector('h3')?.focus({preventScroll:true});
        }

        function placeSection(block, column, before) {
            if (!block || block === before) return;
            const siblings = template.blocks.filter(entry => entry.column === block.column);
            if (column === block.column && (siblings[siblings.indexOf(block) + 1] || null) === before) return;
            template.blocks.splice(template.blocks.indexOf(block), 1);
            block.column = column;
            template.blocks.splice(before ? template.blocks.indexOf(before) : template.blocks.length, 0, block);
            sectionId = block.category;
            selectedSections.clear();
            selectedSections.add(sectionId);
            update(true);
        }

        function pageCoordinates(event) {
            const spec = renderer.formats[format];
            const rect = stage.querySelector('canvas').getBoundingClientRect();
            return {x:(event.clientX - rect.left) * spec.width / rect.width,
                y:(event.clientY - rect.top) * spec.height / rect.height};
        }

        function selectRectangle(event) {
            const point = pageCoordinates(event);
            return {x:Math.min(marqueeStart.x,point.x), y:Math.min(marqueeStart.y,point.y),
                width:Math.abs(point.x-marqueeStart.x), height:Math.abs(point.y-marqueeStart.y)};
        }

        stage.addEventListener('pointerdown', event => {
            if (event.button !== 0 || !event.target.matches('canvas, .hpm-overflow-tail')) return;
            marqueeStart = {...pageCoordinates(event), id:event.pointerId, extend:event.shiftKey};
            stage.setPointerCapture(event.pointerId);
        });
        stage.addEventListener('pointermove', event => {
            if (marqueeStart?.id !== event.pointerId) return;
            const box = selectRectangle(event), spec = renderer.formats[format];
            Object.assign(marquee.style, {left:box.x/spec.width*100+'%',top:box.y/spec.height*100+'%',
                width:box.width/spec.width*100+'%',height:box.height/spec.height*100+'%'});
            marquee.hidden = false;
        });
        stage.addEventListener('pointerup', event => {
            if (marqueeStart?.id !== event.pointerId) return;
            const box = selectRectangle(event);
            if (!marqueeStart.extend) selectedSections.clear();
            marqueeStart = null;
            marquee.hidden = true;
            if (box.width >= 3 && box.height >= 3) {
                for (const region of regions) {
                    if (region.height && region.x < box.x + box.width && region.x + region.width > box.x &&
                        region.y < box.y + box.height && region.y + region.height > box.y) {
                        selectedSections.add(region.category);
                    }
                }
            }
            sectionId = [...selectedSections].at(-1) || sectionId;
            inspectorTab = 'section';
            refresh();
            inspectorContent();
        });
        stage.addEventListener('pointercancel', () => { marqueeStart = null; marquee.hidden = true; });

        function regionPosition(region, key = format) {
            const factor = renderer.formats[key].scale;
            return {x:Math.round(region.x * factor), y:Math.round(region.y * factor), width:Math.round(region.width * factor)};
        }

        function seedPositions(key) {
            const design = current.templates[key];
            const column = {...design, mode:'column'};
            const draft = renderer.snapshot(current);
            draft.templates = {...draft.templates, [key]:column};
            const page = renderer.render(draft, key, logo, undefined, '', backgroundFor(design));
            const positions = new Map(page.regions.map(region => [region.category, regionPosition(region,key)]));
            for (const block of design.blocks) {
                if (!block.position && positions.has(block.category)) {
                    const spec = renderer.formats[key];
                    const position = positions.get(block.category);
                    block.position = {x:Math.min(position.x, Math.round(spec.width * spec.scale)),
                        y:Math.min(position.y, Math.round(spec.height * spec.scale)), width:position.width};
                }
            }
        }

        function showPlacement(box, alignment = []) {
            const spec = renderer.formats[format];
            Object.assign(previewBox.style, {left:box.x/spec.width*100+'%',top:box.y/spec.height*100+'%',
                width:box.width/spec.width*100+'%',height:box.height/spec.height*100+'%'});
            previewBox.hidden = false;
            guides.forEach((guide,index) => {
                const coordinate = alignment[index];
                guide.hidden = coordinate == null;
                if (coordinate != null) guide.style[index ? 'top' : 'left'] = coordinate / (index ? spec.height : spec.width) * 100 + '%';
            });
        }

        function hidePlacement() {
            previewBox.hidden = true;
            guides.forEach(guide => { guide.hidden = true; });
        }

        function freeDestination(event) {
            const {x, y} = pageCoordinates(event);
            const spec = renderer.formats[format];
            const bounds = renderer.geometry(format, template);
            const moving = new Set(dragGroup.map(region => region.category));
            const others = regions.filter(region => !moving.has(region.category) && region.height);
            const closest = (value, stops, size) => {
                let delta = 9;
                let match = null;
                let adjusted = value;
                if (template.snap !== false) {
                    for (const stop of stops) {
                        for (const offset of [0,size]) {
                            const distance = Math.abs(stop - value - offset);
                            if (distance < delta) {
                                delta = distance;
                                match = stop;
                                adjusted = stop - offset;
                            }
                        }
                    }
                }
                return [adjusted, match];
            };
            const [left, vertical] = closest(x - dragOffset.x, [bounds.left,bounds.right,...others.flatMap(r=>[r.x,r.x+r.width])], dragOffset.width);
            const [top, horizontal] = closest(y - dragOffset.y, [bounds.top,bounds.end,...others.flatMap(r=>[r.y,r.y+r.height])], dragOffset.height);
            const box = {x:Math.max(0, Math.min(spec.width - dragOffset.rightInset, left)),
                y:Math.max(0, Math.min(spec.height - dragOffset.bottomInset, top)),
                width:dragOffset.width, height:dragOffset.height};
            showPlacement(box, [vertical,horizontal]);
            return regionPosition(box);
        }

        function destination(event) {
            const spec = renderer.formats[format];
            const {x,y} = pageCoordinates(event);
            const {left, width, top} = renderer.geometry(format, template);
            const step = width + spec.gap;
            const column = Math.min(3, Math.max(1, Math.floor((x - left + spec.gap / 2) / step) + 1));
            const targets = regions.filter(region => region.category !== dragged &&
                template.blocks.find(block => block.category === region.category)?.column === column);
            const before = targets.find(region => y < region.y + region.height / 2);
            const last = targets.at(-1);
            const line = before?.y ?? (last ? last.y + last.height : top);
            Object.assign(indicator.style, {
                left: (left + (column - 1) * step) / spec.width * 100 + '%',
                width: width / spec.width * 100 + '%', top: line / spec.height * 100 + '%',
            });
            return {column, before: before ? template.blocks.find(block => block.category === before.category) : null};
        }

        function endDrag() {
            dragged = '';
            dragOffset = null;
            dragGroup = [];
            hidePlacement();
            indicator.hidden = true;
            stage.classList.remove('hpm-dragging');
        }

        stage.addEventListener('dragover', event => {
            if (!dragged) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            if (isFreeform()) freeDestination(event);
            else { destination(event); indicator.hidden = false; }
        });
        stage.addEventListener('dragleave', event => {
            if (!stage.contains(event.relatedTarget)) { indicator.hidden = true; hidePlacement(); }
        });
        stage.addEventListener('drop', event => {
            if (!dragged) return;
            event.preventDefault();
            const block = template.blocks.find(entry => entry.category === dragged);
            if (isFreeform()) {
                const destination = freeDestination(event);
                const origin = regionPosition(dragOffset.origin);
                selectedSections.clear();
                for (const region of dragGroup) {
                    const moving = template.blocks.find(entry => entry.category === region.category);
                    const currentPosition = regionPosition(region);
                    moving.position = {...currentPosition, x:currentPosition.x + destination.x - origin.x,
                        y:currentPosition.y + destination.y - origin.y};
                    selectedSections.add(region.category);
                }
                endDrag();
                sectionId = block.category;
                update(true);
            } else {
                const {column, before} = destination(event);
                endDrag();
                placeSection(block, column, before);
            }
        });

        function widthHandle(region) {
            const block = template.blocks.find(candidate => candidate.category === region.category);
            const spec = renderer.formats[format];
            const handle = el('button', {type:'button', class:'hpm-width-handle', 'aria-label':'Resize ' + names.get(region.category),
                title:'Drag to resize. Arrow keys also adjust width.'}, '↔');
            const left = (region.x + region.width) / spec.width * 100;
            Object.assign(handle.style,{left:left+'%',top:(region.y + Math.min(region.height / 2,24))/spec.height*100+'%'});
            const limit = width => Math.max(40, Math.min(Math.round(spec.width * spec.scale), width));
            let active = null;
            const nextWidth = event => {
                let value = pageCoordinates(event).x - active.offset;
                const edges = [renderer.geometry(format, template).right, ...regions.filter(r=>r !== region && r.height).flatMap(r=>[r.x,r.x+r.width])];
                const match = template.snap === false ? undefined : edges.reduce((best, edge) =>
                    Math.abs(edge - value) < Math.abs(best - value) ? edge : best, value + 8);
                const snapped = match !== undefined && Math.abs(match - value) < 8;
                if (snapped) value = match;
                const width = limit(Math.round((value - region.x) * spec.scale));
                showPlacement({...region,width:width/spec.scale}, [snapped ? value : null, null]);
                return width;
            };
            function apply(width) {
                block.position = {...(block.position || regionPosition(region)), width};
                update(true);
                stage.querySelector('.hpm-width-handle')?.focus({preventScroll:true});
            }
            handle.addEventListener('pointerdown', event => {
                if (event.button !== 0) return;
                active = {id:event.pointerId, offset:pageCoordinates(event).x - region.x - region.width};
                handle.setPointerCapture(event.pointerId);
            });
            handle.addEventListener('pointermove', event => { if (active?.id === event.pointerId) nextWidth(event); });
            handle.addEventListener('pointerup', event => {
                if (active?.id !== event.pointerId) return;
                const width = nextWidth(event);
                active = null;
                hidePlacement();
                apply(width);
            });
            handle.addEventListener('pointercancel', () => { active = null; hidePlacement(); });
            handle.addEventListener('keydown', event => {
                if (!['ArrowLeft','ArrowRight'].includes(event.key)) return;
                event.preventDefault();
                apply(limit(Math.round(region.width*spec.scale) + (event.key === 'ArrowRight' ? 10 : -10)));
            });
            return handle;
        }

        function refresh() {
            const spec = renderer.formats[format];
            const result = renderer.render(renderer.snapshot(current), format, logo, undefined, state.nextRevision || '', backgroundFor(template));
            result.canvas.setAttribute('aria-label', formatNames[format] + ' menu preview');
            const overlay = el('div', { class: 'hpm-regions' });
            overlay.style.aspectRatio = `${spec.width} / ${spec.height}`;
            regions = result.regions;
            if (result.overflow.length) {
                const bottom = el('div', {class:'hpm-margin-line', 'aria-hidden':'true'}, 'Bottom margin');
                bottom.style.top = renderer.geometry(format, template).end / spec.height * 100 + '%';
                overlay.append(bottom);
            }
            for (const region of regions.filter(region => region.height)) {
                const control = el('button', {
                    type: 'button', class: 'hpm-region' + (region.pastMargin || region.conflict ? ' hpm-region-overflow' : '') + (region.spacer ? ' hpm-region-spacer' : ''), 'aria-label': 'Edit ' + names.get(region.category),
                    'aria-pressed': String(selectedSections.has(region.category)),
                    draggable: true,
                    title: 'Click to edit or drag to move',
                    ondragstart: event => {
                        if (!isFreeform() && selectedSections.size > 1 && selectedSections.has(region.category)) {
                            event.preventDefault();
                            status('Switch to Freeform to move selected sections together.', true);
                            return;
                        }
                        dragged = region.category;
                        dragGroup = isFreeform() && selectedSections.has(dragged)
                            ? regions.filter(entry => entry.height && selectedSections.has(entry.category)) : [region];
                        const point = pageCoordinates(event);
                        const left = Math.min(...dragGroup.map(entry => entry.x));
                        const top = Math.min(...dragGroup.map(entry => entry.y));
                        const width = Math.max(...dragGroup.map(entry => entry.x + entry.width)) - left;
                        const height = Math.max(...dragGroup.map(entry => entry.y + entry.height)) - top;
                        dragOffset = {origin:{x:left,y:top,width}, x:point.x-left, y:point.y-top,width,height,
                            rightInset:Math.max(...dragGroup.map(entry => entry.x))-left,
                            bottomInset:Math.max(...dragGroup.map(entry => entry.y))-top};
                        stage.classList.add('hpm-dragging');
                        event.dataTransfer.effectAllowed = 'move';
                        event.dataTransfer.setData('text/plain', names.get(dragged));
                    },
                    ondragend: endDrag,
                    onclick: event => selectSection(region.category, true, event.shiftKey),
                });
                if (region.spacer && !region.pastMargin && region.height >= 13) {
                    control.textContent = names.get(region.category);
                }
                if (region.pastMargin) {
                    const badge = el('span', {class:'hpm-overflow-badge', 'aria-hidden':'true'}, names.get(region.category));
                    badge.style.top = Math.max(0, Math.min(region.height - 16, spec.height - region.y)) / region.height * 100 + '%';
                    control.append(badge);
                }
                Object.assign(control.style, {
                    left: (region.x / spec.width * 100) + '%', top: (region.y / spec.height * 100) + '%',
                    width: (region.width / spec.width * 100) + '%', height: (region.height / spec.height * 100) + '%',
                });
                overlay.append(control);
                if (isFreeform() && selectedSections.size === 1 && selectedSections.has(region.category)) overlay.append(widthHandle(region));
            }
            regionBounds = result.regions.find(region => region.category === sectionId && region.height);
            const extent = Math.max(spec.height, ...regions.map(region => region.y + region.height));
            const tail = el('div', {class:'hpm-overflow-tail', 'aria-hidden':'true'});
            tail.style.paddingTop = Math.max(0, extent - spec.height) / spec.width * 100 + '%';
            overlay.append(indicator, previewBox, marquee, ...guides);
            stage.replaceChildren(result.canvas, tail, overlay);
            center();
            selectionActions.hidden = selectedSections.size < 2;
            selectionActions.replaceChildren();
            if (selectedSections.size > 1) {
                const remove = button('Remove selected sections', () => removeSections([...selectedSections]));
                remove.disabled = ![...selectedSections].some(canRemove);
                selectionActions.append(el('span', {role:'status'}, `${selectedSections.size} sections selected`), remove,
                    button('Clear selection', () => {
                        selectedSections.clear();
                        refresh();
                        inspectorContent();
                    }),
                    !isFreeform() ? el('span', {}, 'Switch to Freeform to move together.') : '',
                    [...selectedSections].some(id => !canRemove(id)) ? el('span', {}, 'Venue Info and Notice can be moved only.') : '');
            }
            const overflow = new Map(result.overflow.map(issue => [issue.message, issue.category]));
            warnings.replaceChildren(...(result.errors.length ? [el('ul', { class: 'hpm-error' },
                result.errors.map(error => {
                    const id = overflow.get(error);
                    return el('li', {}, id ? el('button', {type:'button', class:'button-link hpm-overflow-link',
                        onclick:() => selectSection(id, true)}, error) : error);
                }))] : []));
        }

        function update(rebuild = false) {
            markDirty();
            refresh();
            if (rebuild) inspectorContent();
        }

        function removeButton(label, remove) {
            const control = button('×', remove);
            control.classList.add('hpm-delete');
            control.setAttribute('aria-label', label);
            control.title = label;
            return control;
        }

        function itemGrid(block, items) {
            const orderButton = (label, title, action) => {
                const control = button(label, action);
                control.setAttribute('aria-label', title);
                return control;
            };
            return el('div', {class:'hpm-item-editor'},
                el('div', {class:'hpm-controls'},
                    button('Add item', () => {
                        const item = {id:newId('item'), category:block.category, name:'', description:'', price:''};
                        current.items.push(item);
                        update(true);
                        inspector.querySelector('#' + item.id)?.focus();
                    })),
                grid(['Item', 'Description', 'Price ($)', 'Order', ''], items.map((item, index) => {
                    function reorder(offset) {
                        const other = items[index + offset];
                        if (!other) return;
                        const from = current.items.indexOf(item), to = current.items.indexOf(other);
                        [current.items[from], current.items[to]] = [current.items[to], current.items[from]];
                        update(true);
                    }
                    return row(
                        input('Name for ' + (item.name || 'New item'), item.name, value => {
                            if (!value.trim()) throw new Error('Enter an item name.');
                            item.name = value.trim(); update();
                        }, {id:item.id, maxLength:75, placeholder:'New item'}),
                        input('Description for ' + item.name, item.description, value => {
                            item.description = value.trim(); update();
                        }, {maxLength:120}),
                        input('Price for ' + item.name, item.price, value => {
                            item.price = price(value); update();
                        }, {inputMode:'decimal'}),
                        el('div', {class:'hpm-order'}, orderButton('↑','Move ' + item.name + ' up', () => reorder(-1)),
                            orderButton('↓','Move ' + item.name + ' down', () => reorder(1))),
                        removeButton('Remove ' + item.name, () => {
                            if (!window.confirm('Remove ' + item.name + ' from this menu?')) return;
                            current.items.splice(current.items.indexOf(item), 1);
                            update(true);
                        }));
                })));
        }

        function informationEditor(block, items) {
            return el('div', {class:'hpm-settings hpm-info-editor'},
                button('Add text line', () => {
                    current.items.push({id:newId('item'), category:block.category, name:'New text', description:'', price:''});
                    update(true);
                }),
                items.map((item, index) => {
                    const value = [item.name, item.description].filter(Boolean).join(' ');
                    const move = offset => {
                        if (!items[index + offset]) return;
                        const from = current.items.indexOf(item), to = current.items.indexOf(items[index + offset]);
                        [current.items[from], current.items[to]] = [current.items[to], current.items[from]];
                        update(true);
                    };
                    return el('div', {class:'hpm-info-line'}, input('Text line ' + (index + 1), value, text => {
                        if (!text.trim()) throw new Error('Enter text or remove the line.');
                        item.name = text.trim();
                        item.description = '';
                        update();
                    }, {maxLength:170}),
                    button('↑', () => move(-1)), button('↓', () => move(1)),
                    removeButton('Remove text line ' + (index + 1), () => {
                        current.items.splice(current.items.indexOf(item), 1);
                        update(true);
                    }));
                }));
        }

        function chooseFont(family, apply) {
            apply(family);
            update();
            renderer.loadFont(family).then(() => refreshEditor?.());
        }

        function typographyNumber(label, value, min, max, apply) {
            return field(label, input(label, String(value), next => {
                const amount = Number(next);
                if (!next.trim() || !Number.isFinite(amount) || amount < min || amount > max) {
                    throw new Error(`Enter a value between ${min} and ${max}.`);
                }
                apply(amount);
                update();
            }, {type:'number', min, max, step:0.1}));
        }

        function unitNumber(label, value, min, max, apply, inherited = null) {
            const control = input(label, String(value ?? ''), next => {
                const amount = next.trim() ? Number(next) : null;
                if ((amount === null && inherited === null) ||
                    (amount !== null && (!Number.isFinite(amount) || amount < min || amount > max))) {
                    throw new Error(`Enter a value between ${min} and ${max}.`);
                }
                apply(amount);
                update();
            }, {type:'number', min, max, step:'any', placeholder:inherited ?? ''});
            function step(amount) {
                const base = Number.isNaN(control.valueAsNumber) ? inherited ?? value : control.valueAsNumber;
                control.value = String(Math.max(min, Math.min(max, Number((base + amount).toFixed(8)))));
                control.dispatchEvent(new Event('change'));
            }
            control.addEventListener('keydown', event => {
                if (!['ArrowUp','ArrowDown'].includes(event.key)) return;
                event.preventDefault();
                step(event.key === 'ArrowUp' ? 1 : -1);
            });
            return el('div', {class:'hpm-unit-number'}, field(label, control),
                [-1, 1].map(amount => {
                    const action = button(amount < 0 ? '−' : '+', () => step(amount));
                    action.setAttribute('aria-label', (amount < 0 ? 'Decrease ' : 'Increase ') + label);
                    return action;
                }));
        }

        function spacingControls(label, style, apply) {
            return [
                typographyNumber(label + ' line spacing (px)', style.lineSpacing, -4, 24, value => apply('lineSpacing', value)),
                typographyNumber(label + ' letter spacing (px)', style.letterSpacing, -2, 8, value => apply('letterSpacing', value)),
            ];
        }

        function sectionTypography(block) {
            const types = {heading:'Heading', text:'Text', description:'Description'};
            const fonts = renderer.typography(format, template, block);
            const colors = {heading:template.header, text:template.ink, description:template.descriptionColor || fonts.text.color || template.ink};
            return el('details', {open:Object.keys(block.fonts || {}).length > 0}, el('summary', {}, 'Section typography'),
                Object.entries(types).map(([role,label]) => {
                    const name = 'Section ' + label.toLowerCase();
                    const override = block.fonts?.[role];
                    const style = fonts[role];
                    const apply = (key,value) => { block.fonts[role][key] = value; };
                    return el('fieldset', {class:'hpm-type-controls'}, el('legend', {}, label),
                        field('Override ' + label.toLowerCase(), input('Override ' + name, '', enabled => {
                            block.fonts ||= {};
                            if (enabled) block.fonts[role] = {...style};
                            else delete block.fonts[role];
                            update(true);
                        }, {type:'checkbox', checked:Boolean(override)})),
                        override ? [
                            field('Font', select(name + ' font', renderer.fontOptions(style.family), style.family,
                                family => chooseFont(family, value => apply('family',value)))),
                            unitNumber(name + ' size (px)', style.size, 6, 48, value => apply('size',value)),
                            field('Color', input(name + ' color', style.color || colors[role], value => {
                                apply('color',value); update();
                            }, {type:'color'})),
                            ...spacingControls(name, style, apply),
                        ] : '');
                }));
        }

        function venueNameSettings() {
            const title = renderer.venueTitle(template);
            const heading = renderer.typography(format, template).heading;
            const change = (key, value, rebuild = false) => {
                title[key] = value;
                template.venueTitle = title;
                update(rebuild);
            };
            return el('fieldset', {class:'hpm-type-controls'}, el('legend', {}, 'Venue name'),
                field('Show venue name', input('Show venue name', '', value => change('show', value, true),
                    {type:'checkbox', checked:title.show})),
                title.show ? [
                    field('Font', select('Venue name font', [['', 'Use Heading Font'], ...renderer.fontOptions(title.family)],
                        title.family, value => chooseFont(value, family => { title.family = family; template.venueTitle = title; }))),
                    unitNumber('Venue name size (px)', title.size, 6, 48, value => {title.size = value; template.venueTitle = title;},
                        Number((heading.size * 15 / (renderer.formats[format].heading - 2)).toFixed(1))),
                    field('Capitalization', select('Venue name capitalization',
                        [['as-entered','As entered'],['uppercase','UPPERCASE'],['lowercase','lowercase']],
                        title.case, value => change('case', value))),
                    field('Bold', input('Venue name bold', '', value => change('bold', value), {type:'checkbox', checked:title.bold})),
                    field('Italic', input('Venue name italic', '', value => change('italic', value), {type:'checkbox', checked:title.italic})),
                    field('Color source', select('Venue name color source', [['heading','Use Header Color'],['custom','Custom Color']],
                        title.color ? 'custom' : 'heading', value => change('color', value === 'custom' ? template.header : '', true))),
                    title.color ? field('Color', input('Venue name color', title.color, value => change('color', value), {type:'color'})) : '',
                ] : '');
        }

        function placementFields(block) {
            const spec = renderer.formats[format];
            const position = block.position || regionPosition(regions.find(region => region.category === block.category)
                || {x:0,y:0,width:40/spec.scale});
            return el('fieldset', {class:'hpm-type-controls'}, el('legend', {}, 'Freeform placement'),
                [['x','Left',0,spec.width],['y','Top',0,spec.height],['width','Width',40,spec.width]].map(([axis,label,min,maximum]) => {
                    const max = Math.round(maximum * spec.scale);
                    return field(label + ' (px)', input('Section ' + label.toLowerCase() + ' (px)', String(position[axis]), value => {
                        const amount = Number(value);
                        if (!value.trim() || !Number.isInteger(amount) || amount < min || amount > max) {
                            throw new Error(`Enter ${label.toLowerCase()} from ${min} to ${max} px.`);
                        }
                        block.position = {...position, ...block.position, [axis]:amount};
                        update();
                    }, {type:'number',min,max,step:1}));
                }));
        }

        function duplicateSection(category) {
            const id = newId('section');
            const copies = current.items.filter(item => item.category === category.id);
            if (current.categories.length >= 60 || current.items.length + copies.length > 500) {
                status('This menu has reached its limit for sections or items.', true);
                return;
            }
            const used = new Set(names.values());
            const copyName = number => {
                const suffix = number === 1 ? ' copy' : ' copy ' + number;
                const name = Array.from(category.name);
                while (new Blob([name.join('') + suffix]).size > 100) name.pop();
                return name.join('').trimEnd() + suffix;
            };
            let name = copyName(1);
            for (let n = 2; used.has(name); n++) name = copyName(n);
            for (const [key, design] of Object.entries(current.templates)) {
                if (category.type === 'spacer' && key !== format) continue;
                const source = design.blocks.find(block => block.category === category.id);
                if (!source) continue;
                const copy = {...structuredClone(source), category:id};
                if (design.mode === 'freeform' || source.position) {
                    const draft = renderer.snapshot(current);
                    draft.templates = {...draft.templates, [key]:{...design, mode:'freeform'}};
                    const spec = renderer.formats[key];
                    const {regions: existing} = renderer.render(draft, key, logo, undefined, '', backgroundFor(design));
                    const original = existing.find(region => region.category === category.id);
                    if (original) {
                        const {left,right,top,end} = renderer.geometry(key, design);
                        const occupied = existing.filter(region => region.height);
                        const lefts = new Set([original.x, left, ...occupied.map(region => region.x + region.width + spec.gap)]);
                        const tops = new Set([original.y + original.height + spec.spacing, top,
                            ...occupied.map(region => region.y + region.height + spec.spacing)]);
                        let position;
                        for (const y of tops) {
                            const x = [...lefts].find(x => x >= left && x + original.width <= right + 1/spec.scale
                                && y >= top && y + original.height <= end && !occupied.some(region =>
                                    x < region.x + region.width && x + original.width > region.x
                                    && y < region.y + region.height && y + original.height > region.y));
                            if (x !== undefined) { position = {x,y}; break; }
                        }
                        const fallback = {x:original.x, y:Math.min(spec.height, original.y + original.height + spec.spacing)};
                        copy.position = regionPosition({...original, ...(position || fallback)}, key);
                    }
                }
                design.blocks.splice(design.blocks.indexOf(source) + 1, 0, copy);
            }
            current.categories.push({...category,id,name});
            current.sections[id] = structuredClone(current.sections[category.id] || {note:''});
            current.items.push(...copies.map(item => ({...item,id:newId('item'),category:id})));
            names.set(id, name);
            markDirty();
            selectSection(id,true);
        }

        function sectionSettings(block) {
            if (!block) return el('p', {}, 'Add a section in Layout.');
            const name = names.get(block.category);
            const category = current.categories.find(entry => entry.id === block.category);
            const items = current.items.filter(item => item.category === block.category);
            const section = current.sections[block.category] || {};
            const spacer = category.type === 'spacer';
            const special = spacer || ['venue-info','notice'].includes(block.category);
            const peers = template.blocks.filter(entry => entry.column === block.column);
            const index = peers.indexOf(block);
            const unit = category.type === 'info' ? 'text lines' : 'items';
            const count = el('p', {}, `${items.length} ${unit}`);
            const reorder = offset => {
                const target = peers[index + offset];
                if (target) {
                    const from = template.blocks.indexOf(block), to = template.blocks.indexOf(target);
                    [template.blocks[from], template.blocks[to]] = [template.blocks[to], template.blocks[from]];
                    update(true);
                }
            };
            const earlier = button('Move up', () => reorder(-1));
            const later = button('Move down', () => reorder(1));
            earlier.disabled = index === 0;
            later.disabled = index === peers.length - 1;
            return el('div', { class: 'hpm-settings' },
                el('h3', { tabIndex: -1 }, name),
                field('Section', select('Selected section', template.blocks.map(entry =>
                    [entry.category, names.get(entry.category)]), sectionId, id => selectSection(id, true))),
                canRemove(block.category) ? field('Section name', input('Section name', category.name, value => {
                    const name = value.trim();
                    if (!name || new Blob([name]).size > 100) throw new Error('Enter a section name up to 100 bytes.');
                    category.name = name; names.set(category.id, name); update(true);
                }, {maxLength:100})) : '',
                ['venue-info','notice'].includes(block.category) ? field('Show on this output',
                    input('Show on this output', '', show => {block.hidden = !show; update();},
                        {type:'checkbox', checked:!block.hidden})) : '',
                special ? '' : field('Section type', select('Section type', [['list','Menu List'],['info','Information']], category.type, value => {
                    category.type = value; update(true);
                })),
                spacer ? field('Height (px)', input('Spacer height (px)', String(block.spacerHeight), value => {
                    const height = Number(value);
                    if (value.trim() === '' || !Number.isInteger(height) || height < 0 || height > 1000) {
                        throw new Error('Enter a spacer height from 0 to 1,000 px.');
                    }
                    block.spacerHeight = height;
                    update();
                }, {type:'number', min:0, max:1000, step:1})) : field('Alignment', select('Section alignment', [['left','Left'],['center','Center'],['right','Right']], block.align, value => {
                    block.align = value; update();
                })),
                isFreeform() ? placementFields(block) : '',
                spacer ? '' : sectionTypography(block),
                special ? '' : count,
                special ? '' : category.type === 'info' ? informationEditor(block, items) : itemGrid(block, items),
                el('details', {}, el('summary', {}, 'Section placement and settings'),
                isFreeform() ? '' : field('Column', select('Column for ' + name, [[1, 'Left'], [2, 'Center'], [3, 'Right']], block.column, value => {
                    block.column = Number(value);
                    update(true);
                })),
                isFreeform() ? '' : el('div', { class: 'hpm-controls' }, earlier, later)),
                spacer ? '' : block.category === 'venue-info' ? el('div', {class:'hpm-settings'},
                    ['contact','website'].map(key => field(key === 'contact' ? 'Contact line' : 'Website',
                        input(key, current.venue[key], value => { current.venue[key] = value.trim(); update(); }, {maxLength:180}))),
                    field('Show venue logo', input('Show venue logo', '', value => { current.venue.logo = value; update(true); },
                        {type:'checkbox', checked:current.venue.logo})),
                    current.venue.logo ? field('Logo height (px)', input('Venue logo height (px)',
                        String(renderer.venueLogoHeight(format, template)), value => {
                            const height = Number(value);
                            if (!value.trim() || !Number.isFinite(height) || height < 1 || height > 1000) {
                                throw new Error('Enter a logo height from 1 to 1,000 px.');
                            }
                            template.venueLogoHeight = height; update();
                        }, {type:'number', min:1, max:1000, step:'any'})) : '',
                    venueNameSettings())
                    : block.category === 'notice' ? field('Notice text', input('Notice text', current.notice, value => {
                        current.notice = value.trim(); update();
                    }, { maxLength:220 }))
                    : [field('Section note', input('Note for ' + name, section.note, value => {
                        section.note = value.trim(); update();
                    }, { maxLength:120 }))],
                canRemove(block.category) ? el('div', {class:'hpm-controls hpm-section-actions'},
                    button('Duplicate section', () => duplicateSection(category)),
                    button(spacer ? 'Remove spacer from ' + formatNames[format] : 'Delete master section',
                        () => removeSections([block.category]))) : '');
        }

        function canRemove(id) {
            return !['venue-info','notice'].includes(id) && template.blocks.some(block => block.category === id);
        }

        function removeSections(ids) {
            const chosen = new Set(ids.filter(canRemove));
            const shared = new Set(current.categories.filter(category => chosen.has(category.id) && category.type !== 'spacer')
                .map(category => category.id));
            if (!chosen.size) return;
            if (shared.size) {
                const namesToDelete = [...shared].map(id => names.get(id)).join(', ');
                const spacerNote = chosen.size > shared.size ? ' Selected spacers will be removed only from this output.' : '';
                if (!window.confirm(`Delete ${namesToDelete} and their items from all outputs and linked pages?${spacerNote}`)) return;
            }
            template.blocks = template.blocks.filter(block => !chosen.has(block.category));
            for (const design of Object.values(current.templates)) {
                design.blocks = design.blocks.filter(block => !shared.has(block.category));
            }
            const deleted = [...chosen].filter(id => !Object.values(current.templates)
                .some(design => design.blocks.some(block => block.category === id)));
            current.categories = current.categories.filter(category => !deleted.includes(category.id));
            current.items = current.items.filter(item => !deleted.includes(item.category));
            for(const page of current.pages||[])page.blocks=page.blocks.filter(block=>!deleted.includes(block.section));
            deleted.forEach(id => { delete current.sections[id]; });
            markDirty();
            draw();
        }

        function layoutSettings() {
            function drop(event, column, target) {
                event.preventDefault();
                event.stopPropagation();
                const block = template.blocks.find(entry => entry.category === event.dataTransfer.getData('text/plain'));
                placeSection(block, column, target || null);
            }
            function addSpacer() {
                const id = newId('section');
                const active = blockById();
                const used = new Set(names.values());
                let name = 'Spacer';
                for (let index = 2; used.has(name); index++) name = 'Spacer ' + index;
                current.categories.push({id, name, type:'spacer'});
                current.sections[id] = {note:''};
                const block = {category:id, column:active?.column ?? 1, align:'left',
                    spacerHeight:format === 'print' ? 60 : 30};
                if (active) template.blocks.splice(template.blocks.indexOf(active) + 1, 0, block);
                else template.blocks.push(block);
                if (isFreeform()) {
                    const after = regions.find(region => region.category === active?.category);
                    if (after) {
                        const spec = renderer.formats[format];
                        block.position = regionPosition({...after, y:Math.min(spec.height, after.y + after.height + spec.spacing)});
                    } else seedPositions(format);
                }
                names.set(id, name);
                markDirty();
                selectSection(id, true);
            }
            return el('div', { class: 'hpm-settings' }, el('h3', {}, 'Layout'),
                el('p', {}, isFreeform() ? 'Drag sections on the canvas. Select a section to set its position or width.'
                    : 'Drag sections between columns or above another section. Column and order controls are also available under Section.'),
                isFreeform() ? el('div', {class:'hpm-layout-column'},
                    template.blocks.map(block => button(names.get(block.category), event => selectSection(block.category,true,event.shiftKey))))
                    : [1, 2, 3].map(column => el('div', { class: 'hpm-layout-column',
                    ondragover: event => event.preventDefault(), ondrop: event => drop(event, column) },
                    el('strong', {}, ['Left', 'Center', 'Right'][column - 1]),
                    template.blocks.filter(block => block.column === column).map(block =>
                        el('button', { type: 'button', class: 'button', draggable: true,
                            onclick: event => selectSection(block.category, true, event.shiftKey),
                            ondragstart: event => event.dataTransfer.setData('text/plain', block.category),
                            ondrop: event => drop(event, column, block),
                        }, names.get(block.category))))),
                button('Add spacer', addSpacer),
                button('Add item section', () => {
                    const name = window.prompt('Section name')?.trim();
                    if (!name) return;
                    const id = newId('section');
                    current.categories.push({id, name, type:'list'});
                    current.sections[id] = {note:''};
                    for (const design of Object.values(current.templates)) design.blocks.push({category:id,column:1,align:'left'});
                    names.set(id, name);
                    for (const [key, design] of Object.entries(current.templates)) {
                        if (design.mode === 'freeform') seedPositions(key);
                    }
                    markDirty();
                    selectSection(id, true);
                }));
        }

        function appearanceSettings() {
            const number = (label, value, min, max, step, apply) => field(label,
                input(label, String(value), next => {
                    const amount = Number(next);
                    if (next.trim() === '' || !Number.isFinite(amount) || amount < min || amount > max ||
                        (step === 1 && !Number.isInteger(amount))) {
                        throw new Error(`Enter a value between ${min} and ${max}.`);
                    }
                    apply(amount); update();
                }, {type:'number', min, max, step}));
            const image = template.image;
            const outline = template.outline;
            const fonts = renderer.typography(format, template);
            const colorField = (key, label, fallback) => field(label, input(label, template[key] || fallback, value => {
                template[key] = value; update();
            }, {type:'color'}));
            const groups = Object.entries({heading:'Heading', text:'Text', description:'Description'}).map(([role, label]) => {
                const options = fonts[role];
                return el('fieldset', {class:'hpm-type-controls'}, el('legend', {}, label),
                    field('Font', select(label + ' font', renderer.fontOptions(options.family), options.family, family => {
                        chooseFont(family, value => { options.family = value; template.fonts = fonts; });
                    })),
                    unitNumber(label + ' size (px)', options.size, 6, 48, amount => {
                        options.size = amount; template.fonts = fonts;
                    }),
                    ...spacingControls(label, options, (key,value) => { options[key] = value; template.fonts = fonts; }),
                    role === 'heading' ? colorField('header', 'Header Color') : role === 'text' ? colorField('ink', 'Text Color')
                        : [
                            field('Color source', select('Description color source', [['text','Use Text Color'],['custom','Custom Color']],
                                template.descriptionColor ? 'custom' : 'text', value => {
                                    template.descriptionColor = value === 'custom' ? template.ink : '';
                                    update(true);
                                })),
                            template.descriptionColor ? colorField('descriptionColor', 'Description Color', template.ink) : '',
                        ]);
            });
            return el('div', {class:'hpm-settings'}, el('h3', {}, 'Appearance'), groups, colorField('background', 'Background Color'),
                el('h3', {}, 'Background image'),
                image.url ? el('img', {src:image.url, alt:'Selected background image', class:'hpm-background-thumb'}) : '',
                button(image.id ? 'Replace image' : 'Choose image', () => {
                    if (!globalThis.wp?.media) {
                        status('The WordPress Media Library could not load.', true);
                        return;
                    }
                    const frame = wp.media({title:'Choose background image', library:{type:'image'},
                        button:{text:'Use image'}, multiple:false});
                    frame.on('select', async () => {
                        const attachment = frame.state().get('selection').first().toJSON();
                        image.id = attachment.id;
                        image.url = attachment.url;
                        markDirty();
                        await loadBackground(image.url);
                        refreshEditor?.();
                        if (inspector.isConnected) inspectorContent();
                    });
                    frame.open();
                }),
                image.id ? button('Remove image', () => {
                    image.id = 0; image.url = ''; update(true);
                }) : '',
                number('Image size (%)', image.size ?? 100, 10, 200, 1, amount => { image.size = amount; }),
                number('Image opacity (%)', image.opacity, 0, 100, 1, amount => { image.opacity = amount; }),
                field('Blend mode', select('Blend mode', [
                    ['source-over','Normal'],['multiply','Multiply'],['screen','Screen'],
                    ['overlay','Overlay'],['darken','Darken'],['lighten','Lighten'],['soft-light','Soft Light'],
                ], image.blend, value => { image.blend = value; update(); })),
                el('h3', {}, 'Text outline'),
                unitNumber('Outline width', outline.width, 0, 3, amount => { outline.width = amount; }),
                field('Outline color source', select('Outline color source', [['background','Use Background Color'],['custom','Custom Color']],
                    outline.color ? 'custom' : 'background', value => {
                        outline.color = value === 'custom' ? template.background : '';
                        update(true);
                    })),
                outline.color ? field('Outline Color', input('Outline Color', outline.color, value => {
                    outline.color = value; update();
                }, {type:'color'})) : '');
        }

        function outputSettings() {
            return el('div', {class:'hpm-settings'},
                field('Layout mode', select('Layout mode', [['column','Column'],['freeform','Freeform']],
                    template.mode ?? 'column', mode => {
                        if (mode === 'freeform') seedPositions(format);
                        template.mode = mode;
                        if (mode === 'freeform') fitPage = true;
                        update(true);
                    })),
                isFreeform() ? field('Snap to guides', input('Snap to guides', '', value => {
                    template.snap = value; markDirty();
                }, {type:'checkbox', checked:template.snap !== false})) : '',
                el('h3', {}, 'Output margins'),
                Object.keys(template.margins).map(side => field(side[0].toUpperCase() + side.slice(1) + ' (px)',
                    input(side + ' margin', String(template.margins[side]), value => {
                        const margin = Number(value);
                        if (value.trim() === '' || !Number.isInteger(margin) || margin < 0 || margin > 1000) throw new Error('Enter a margin from 0 to 1,000 px.');
                        template.margins[side] = margin; update();
                    }, {type:'number', min:0, max:1000, step:1}))),
                button('Set global', () => {
                    for (const design of Object.values(current.templates)) design.margins = {...template.margins};
                    update();
                    status('Copied margins to both outputs. Save the draft to keep them.');
                }));
        }

        function inspectorContent() {
            const tabs = { section: 'Section', layout: 'Layout', appearance: 'Appearance', output: 'Output' };
            inspector.replaceChildren(el('div', { class: 'hpm-inspector-tabs' }, Object.entries(tabs).map(([key, label]) => {
                const control = button(label, () => {
                    inspectorTab = key;
                    inspectorContent();
                    inspector.querySelector('[aria-pressed="true"]')?.focus();
                });
                control.setAttribute('aria-pressed', String(key === inspectorTab));
                return control;
            })), inspectorTab === 'section' ? sectionSettings(blockById())
                : inspectorTab === 'layout' ? layoutSettings() : inspectorTab === 'output' ? outputSettings() : appearanceSettings());
            split.dataset.pane = inspectorTab;
            requestAnimationFrame(() => resize(paneWidths[inspectorTab] || (inspectorTab === 'section' ? 610 : 320)));
        }
        refresh();
        inspectorContent();
        refreshEditor = refresh;
        split.append(el('div', {class:'hpm-canvas-pane'}, viewport), divider, inspector);
        return el('section', { class: 'hpm-panel' }, el('div', { class: 'hpm-controls' },
            field('Output', select('Editor output', [['print',formatNames.print]], format='print', value => {
                format = value;
                draw();
            })),
            button(fitPage ? 'Focus section' : 'Fit page', () => {
                fitPage = !fitPage;
                draw();
            })),
            selectionActions, warnings, split);
    }

    function renderOutputs() {
        const draft = renderer.snapshot(menu());
        return Object.entries(formatNames).map(([key, label]) => [key, label, renderer.render(draft, key, logo, undefined, state.nextRevision || '', backgroundFor(draft.templates[key]))]);
    }
    function originalPageThumbs(){return renderOutputs().filter(([key])=>key==='tv'||key==='portrait').map(([key,label,result])=>({id:key,name:label.replace(' PNG',''),canvas:result.canvas}));}

    function pagePreview(){return hpmPages.renderAll(menu()).map(result=>el('figure',{class:'hpm-added-preview'},el('figcaption',{},result.page.name),result.canvas,el('ul',{class:'hpm-page-errors'},result.errors.map(error=>el('li',{},button(error.message,()=>{hpmPages.focus(error.pageId,error.blockId);tab='pages';draw();}))))));}
    function preview() {
        return el('section', { class: 'hpm-panel' }, el('h2', {}, 'Draft previews'),
            el('div', { class: 'hpm-preview' }, ...pagePreview(),renderOutputs().filter(([key])=>key==='print').map(([key, label, result]) => {
                result.canvas.setAttribute('aria-label', label + ' draft preview');
                return el('figure', {}, el('figcaption', {}, label), result.canvas,
                    result.errors.length ? el('ul', { class: 'hpm-error' }, result.errors.map(error => {
                        const id = result.overflow.find(issue => issue.message === error)?.category;
                        return el('li', {}, id ? button(error, () => {
                            format = key; sectionId = id; inspectorTab = 'section'; tab = 'editor'; draw();
                        }) : error);
                    })) : '');
            })));
    }

    function revisions() {
        const history = revisionHistory();
        const current = history.at(-1);
        if (!current) return el('section', { class: 'hpm-panel' }, el('h2', {}, 'Published revisions'), el('p', {}, 'This menu has no published revisions.'));
        const previous = history.find(entry => entry.id === compareTo) || history.at(-2);
        const ext = format === 'print' ? 'pdf' : format==='portrait'?'portrait':'png';
        const revisionLabel = revision => (format === 'print' ? 'PRINT ' : 'TV ') + revision.id;
        const figure = (revision, label) => {
            const page=revisionPage?revision.pages?.[revisionPage]:null;
            if(revisionPage&&!page)return el('figure',{},el('figcaption',{},label+' · '+revision.id),el('p',{},'This page did not exist in this revision.'));
            let url=output(ext,revision);if(page){const u=new URL(config.output);u.searchParams.set('hpm_menu',menuId);u.searchParams.set('hpm_page',page.id);u.searchParams.set('hpm_revision',revision.id);url=u.href;}
            const pdf=page?page.extension==='pdf':format==='print';
            return el('figure', {}, el('figcaption', {}, label + ' · ' + (page?page.name+' · '+revision.id:revisionLabel(revision))),
                pdf ? el('iframe', { src: url, title: revision.id + ' PDF' })
                    : el('img', { src: url, alt: revision.id + ' TV menu' }),
                el('a', { href: url, target: '_blank', rel: 'noopener' }, 'Open ' + (page?page.name:formatNames[format])),
                el('p', { class: 'hpm-revision-meta' }, `${new Date(revision.at).toLocaleString()} · ${revision.author}${revision.note ? ' · ' + revision.note : ''}`));
        };
        return el('section', { class: 'hpm-panel' }, el('h2', {}, 'Published revisions'),
            el('div', { class: 'hpm-controls' },
                el('a', { class: 'button', href: output('pdf'), target: '_blank', rel: 'noopener' }, 'Current print URL'),
                el('a', { class: 'button', href: output('png'), target: '_blank', rel: 'noopener' }, 'Current TV URL'),
                el('a', { class: 'button', href: output('portrait'), target: '_blank', rel: 'noopener' }, 'Current portrait TV URL'),
                field('Output', select('Revision output', Object.entries(formatNames), format, value => {
                    revisionPage='';format = value;
                    draw();
                })),
                field('Added page',select('Published page',[['','Original print / TV output'],...new Map(history.flatMap(r=>Object.values(r.pages||{}).map(p=>[p.id,p.name]))).entries()],revisionPage,value=>{revisionPage=value;draw();})),
                previous ? field('Compare with', select('Previous revision', history.slice(0, -1).reverse().map(entry => [entry.id, revisionLabel(entry)]), previous.id, value => {
                    compareTo = value;
                    draw();
                })) : ''),
            el('div', { class: 'hpm-compare' }, previous ? figure(previous, 'Previous') : '', figure(current, 'Current')),
            el('div',{class:'hpm-page-downloads'},Object.values(current.pages||{}).map(page=>{const url=new URL(config.output);url.searchParams.set('hpm_menu',menuId);url.searchParams.set('hpm_page',page.id);return el('span',{},el('a',{href:url.href,target:'_blank',rel:'noopener'},page.name+' · current '+page.extension.toUpperCase()),' · ',el('a',{href:url.href+'&hpm_revision='+encodeURIComponent(current.id),target:'_blank',rel:'noopener'},current.id));})),
            el('h3', {}, 'Changes'), el('ul', {}, renderer.changes(previous?.snapshot, current.snapshot).map(change => el('li', {}, change))));
    }

    async function request(body) {
        const response = await fetch(config.endpoint, {
            method: body ? 'POST' : 'GET', cache: 'no-store',
            headers: { 'X-WP-Nonce': config.nonce, 'Content-Type': 'application/json' },
            body: body ? JSON.stringify(body) : undefined,
        });
        let data;
        try {
            data = await response.json();
        } catch {
            throw new Error(`WordPress returned HTTP ${response.status}. Check the REST API and hosting request size limits.`);
        }
        if (!response.ok) throw new Error(data.message || `WordPress returned HTTP ${response.status}.`);
        return data;
    }

    async function save(publish) {
        if (busy) return;
        const body = {
            version: state.version,
            draft: { menus: state.menus },
        };
        if (publish) {
            if (!state.nextRevision) {
                status('The site has reached its publication limit for today. Save the draft to refresh the publication date.', true);
                return;
            }
            await renderer.prepareFonts(menu());
            if (busy) return;
            await hpmPages.ready(menu());
            const outputs = renderOutputs();
            const errors = [...outputs.filter(([key])=>key==='print').flatMap(([, label, result]) => result.errors.map(error => label + ' — ' + error)),...hpmPages.renderAll(menu()).flatMap(r=>r.errors.map(e=>e.message))];
            if (errors.length) {
                tab = 'preview';
                draw();
                status('Publishing blocked. Resolve the layout issues shown below.', true);
                return;
            }
            if (!logo && menu().venue.logo) {
                status('The menu logo could not load. Reload this page or turn off the logo in both templates.', true);
                return;
            }
            const note = publicationNote.trim();
            if (new Blob([note]).size > 240) {
                status('Shorten the publication note to 240 bytes or fewer.', true);
                return;
            }
            body.pages=await hpmPages.exportsFor(menu());
            body.publish = menuId;
            body.revision = state.nextRevision;
            body.note = note;
            body.jpeg = outputs[0][2].canvas.toDataURL('image/jpeg', 0.96).split(',')[1];
            const pageRenders=new Map(hpmPages.renderAll(menu()).map(result=>[result.page.id,result]));
            body.png = pageRenders.get('original-landscape').canvas.toDataURL('image/png').split(',')[1];
            body.portrait = pageRenders.get('original-portrait').canvas.toDataURL('image/png').split(',')[1];
        }
        busy = true;
        const controls = [...app.querySelectorAll('input,button,select')].filter(node => !node.disabled);
        controls.forEach(node => { node.disabled = true; });
        status(publish ? 'Publishing menu outputs…' : 'Saving draft…');
        try {
            state = await request(body);
            await hpmPages.ready(menu());
            await Promise.all(Object.values(menu().templates).map(template => loadBackground(template.image.url)));
            dirty = false;
            history.replaceState(null, '', config.editor + '&menu=' + encodeURIComponent(menuId));
            if (publish) {
                publicationNote = '';
                tab = 'revisions';
                compareTo = '';
            }
            draw();
            status(publish ? `Published ${revisionHistory().at(-1).id}.` : 'Draft saved.');
        } catch (error) {
            status(error.message, true);
        } finally {
            busy = false;
            controls.forEach(node => { node.disabled = false; });
        }
    }

    function addMenu(source, duplicate) {
        const draft = structuredClone(source);
        draft.id = newId('menu');
        draft.name = duplicate ? source.name.slice(0, 43) + ' copy' : 'New menu';
        if (!duplicate) {
            draft.pages = [];
            draft.items = [];
            draft.categories = draft.categories.filter(category => ['venue-info','notice'].includes(category.id));
            draft.sections = {};
            for (const design of Object.values(draft.templates)) {
                design.blocks = design.blocks.filter(block => ['venue-info','notice'].includes(block.category));
            }
        }
        state.menus.push(draft);
        menuId = draft.id;
        dirty = true;
    }

    function draw() {
        refreshEditor = null;
        const tabs = { editor: ['Edit menu', visualEditor], pages:['Pages',()=>hpmPages.editor(menu(),markDirty)], preview: ['Preview', preview], revisions: ['Revisions', revisions] };
        app.replaceChildren(
            el('div', { class: 'hpm-actions' },
                el('a', { href: config.list, class:'button' }, 'All menus'),
                el('a', { href: config.settings, class:'button' }, 'Page defaults'),
                field('Title', input('Menu title', menu().name, value => {
                    if (!value.trim()) throw new Error('Enter a menu title.');
                    menu().name = value.trim();
                    markDirty();
                    refreshEditor?.();
                }, {maxLength:50})),
                tab==='pages'?'':button('Add Page',()=>{hpmPages.beginAdd();tab='pages';draw();}),
                button('Save draft', () => save(false)),
                field('Revision note (optional)', el('input', {type:'text', value:publicationNote, maxLength:240,
                    oninput:event => { publicationNote = event.target.value; }})),
                button('Publish', () => save(true), true)),
            el('nav', { class: 'hpm-controls', 'aria-label': 'Menu Manager sections' },
                Object.entries(tabs).map(([key, [name]]) => {
                    const control = button(name, () => { tab = key; draw(); }, tab === key);
                    control.setAttribute('aria-current', tab === key ? 'page' : 'false');
                    return control;
                })),
            el('div', { id: 'hpm-status', class: 'hpm-status', role: 'status' }, dirty ? 'Unsaved draft changes.' : ''),
            tabs[tab][1]());
    }

    window.addEventListener('beforeunload', event => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    async function start() {
        try {
            const image = new Image();
            image.src = config.logo;
            [state, logo] = await Promise.all([request(), image.decode().then(() => image, () => null)]);
            await Promise.all(state.menus.flatMap(entry => Object.values(entry.templates)
                .map(template => loadBackground(template.image.url))));
            const source = state.menus.find(entry => entry.id === config.menu) || state.menus[0];
            menuId = source.id;
            if (config.mode === 'new' || config.mode === 'duplicate') addMenu(source, config.mode === 'duplicate');
            for(const entry of state.menus)if(ensureDefaultPages(entry))dirty=true;
            await renderer.prepareFonts(menu());
            await hpmPages.ready(menu());
            draw();
        } catch (error) {
            app.textContent = 'Menu Manager could not load. ' + error.message;
        }
    }

    start();
})();
