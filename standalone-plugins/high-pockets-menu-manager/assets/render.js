(() => {
    'use strict';

    const formats = {
        print: { width: 1100, height: 850, scale: 3, margin: 21, gap: 25, top: 110, row: 16, heading: 21, name: 12.8, detail: 8.6, spacing: 11 },
        portrait: { width:720,height:1280,scale:1.5,margin:26,gap:18,top:86,row:14.4,heading:20,name:13.1,detail:9.1,spacing:9 },
        tv: { width: 1280, height: 720, scale: 1.5, margin: 26, gap: 24, top: 86, row: 14.4, heading: 20, name: 13.1, detail: 9.1, spacing: 9 },
    };

    function snapshot(menu) {
        return { name: menu.name, items: menu.items, categories: menu.categories,
            pages:menu.pages||[],templates: menu.templates, venue: menu.venue, notice: menu.notice, sections: menu.sections };
    }

    function geometry(format, template) {
        const spec = formats[format];
        const left = template.margins.left / spec.scale;
        const right = spec.width - template.margins.right / spec.scale;
        const top = template.margins.top / spec.scale;
        const end = spec.height - template.margins.bottom / spec.scale;
        return {left, right, top, end, width: (right - left - spec.gap * 2) / 3};
    }

    const fontLoads = new Map();
    const fontLibrary = () => globalThis.hpmConfig?.installedFonts || {};
    const isWordPressFont = name => typeof name === 'string' && name.startsWith('wpfont:');
    const canvasFamily = name => isWordPressFont(name) ? name.replace('wpfont:', 'hpm-wp-font-') : name;

    function fontOptions(current) {
        const options = ['Arial','Verdana','Georgia','Trebuchet MS','Courier New'].map(name => [name,name]);
        for (const [key, info] of Object.entries(fontLibrary())) options.push([key, info.label]);
        if (isWordPressFont(current) && !fontLibrary()[current]) options.push([current, current.slice(7) + ' (missing)']);
        return options;
    }

    function loadFont(name) {
        if (!isWordPressFont(name) || !fontLibrary()[name]) return Promise.resolve();
        if (!fontLoads.has(name)) {
            const entry = {ready:false};
            entry.promise = Promise.all(fontLibrary()[name].faces.map(async face => {
                const font = new FontFace(canvasFamily(name), face.src.map(src => 'url(' + JSON.stringify(src) + ')').join(', '),
                    {weight:face.weight, style:face.style, unicodeRange:face.unicodeRange});
                const loaded = await font.load();
                document.fonts.add(loaded);
            })).then(() => { entry.ready = true; }, () => {});
            fontLoads.set(name, entry);
        }
        return fontLoads.get(name).promise;
    }

    function prepareFonts(menu) {
        const names = new Set();
        for (const [format, template] of Object.entries(menu.templates)) {
            Object.values(typography(format, template)).forEach(style => names.add(style.family));
            for (const block of template.blocks) {
                if (block.hidden) continue;
                Object.values(block.fonts || {}).forEach(style => names.add(style.family));
                if (block.category === 'venue-info' && venueTitle(template).show) names.add(venueTitle(template).family);
            }
        }
        return Promise.all([...names].map(loadFont));
    }

    function typography(format, template, block) {
        const spec = formats[format];
        const sizes = {heading: spec.heading - 2, text: spec.name, description: spec.detail};
        return Object.fromEntries(Object.entries(sizes).map(([role, size]) => [
            role, {family:'Arial', size, lineSpacing:0, letterSpacing:0, ...template.fonts?.[role], ...block?.fonts?.[role]},
        ]));
    }

    function venueLogoHeight(format, template) {
        return template.venueLogoHeight ?? 37 * formats[format].scale;
    }

    function venueTitle(template) {
        return {show:true, family:'', size:null, color:'', case:'as-entered', bold:true, italic:false, ...template.venueTitle};
    }

    function render(menu, format, logo, createCanvas = () => document.createElement('canvas'), revision = '', background = null) {
        const spec = formats[format];
        const template = menu.templates[format];
        const canvas = createCanvas();
        canvas.width = Math.round(spec.width * spec.scale);
        canvas.height = Math.round(spec.height * spec.scale);
        const ctx = canvas.getContext('2d', { alpha: false });
        ctx.scale(spec.scale, spec.scale);
        ctx.textBaseline = 'middle';
        ctx.fillStyle = template.background;
        ctx.fillRect(0, 0, spec.width, spec.height);

        const errors = [];
        const regions = [];
        const overflow = [];
        if (template.image.id && template.image.opacity && !background) {
            errors.push('The background image is unavailable. Choose an image that this site can load.');
        }
        if (background && template.image.opacity) {
            const scale = Math.max(spec.width / background.width, spec.height / background.height) * (template.image.size ?? 100) / 100;
            const width = background.width * scale, height = background.height * scale;
            ctx.save();
            ctx.globalAlpha = template.image.opacity / 100;
            ctx.globalCompositeOperation = template.image.blend;
            ctx.drawImage(background, (spec.width - width) / 2, (spec.height - height) / 2, width, height);
            ctx.restore();
        }
        const outline = template.outline.width;
        ctx.lineWidth = outline * 2 || 1;
        ctx.lineJoin = 'round';
        ctx.strokeStyle = template.outline.color || template.background;
        let fonts = typography(format, template);
        const titleStyle = venueTitle(template);
        const fontErrors = new Set();
        const font = (role, size = fonts[role].size, weight = 700, family = fonts[role].family, italic = false) => {
            const fallback = family === 'Georgia' ? 'serif' : family === 'Courier New' ? 'monospace' : 'sans-serif';
            if (isWordPressFont(family) && !fontLoads.get(family)?.ready) {
                fontErrors.add(`Install or load the WordPress font “${fontLibrary()[family]?.label || family.slice(7)}” before publishing.`);
            }
            ctx.font = `${italic ? 'italic ' : ''}${weight} ${size}px "${canvasFamily(family)}", ${fallback}`;
            if ('letterSpacing' in ctx) ctx.letterSpacing = fonts[role].letterSpacing + 'px';
            else if (fonts[role].letterSpacing) fontErrors.add('Use a browser with canvas letter spacing support to publish this menu.');
        };
        const color = (value = fonts.text.color || template.ink) => { ctx.fillStyle = value; };
        let currentCategory='';
        function text(value, x, y, width, label) {
            if (ctx.measureText(value).width + outline * 2 > width) {
                errors.push(`${label} is too wide for its space.`);overflow.push({category:currentCategory,message:`${label} is too wide for its space.`});
                return false;
            }
            const padding = ctx.textAlign === 'right' ? -outline : ctx.textAlign === 'center' ? 0 : outline;
            if (outline) ctx.strokeText(value, x + padding, y);
            ctx.fillText(value, x + padding, y);
            return true;
        }

        const {left, right, top, end, width: columnWidth} = geometry(format, template);
        const freeform = template.mode === 'freeform';
        if ((freeform ? right - left < 40 / spec.scale : columnWidth < 30) || end <= top) {
            errors.push('Reduce the margins to leave room for the menu.');
            return {canvas, errors, regions, overflow};
        }
        const nextY = [top, top, top];

        function wrapped(value, width) {
            if (!value) return [];
            const lines = [];
            for (const word of value.split(/\s+/)) {
                const prior = lines.at(-1);
                if (prior && ctx.measureText(prior + ' ' + word).width + outline * 2 <= width) {
                    lines[lines.length - 1] += ' ' + word;
                } else lines.push(word);
            }
            return lines;
        }
        const categories = new Map(menu.categories.map(category => [category.id, category]));
        const grouped = new Map();
        if (!menu.items.length) {
            errors.push('Select at least one item.');
        }
        if (menu.items.some(item => !item.name.trim())) errors.push('Give each new menu item a name before publishing.');
        menu.items.forEach(item => {
            if (!grouped.has(item.category)) grouped.set(item.category, []);
            grouped.get(item.category).push(item);
        });
        for (const category of grouped.keys()) {
            if (!template.blocks.some(block => block.category === category)) {
                errors.push(`Add a block for ${categories.get(category)?.name || category}.`);
            }
        }

        for (const block of template.blocks) {
            currentCategory=block.category;
            const column = block.column - 1;
            const position = freeform ? block.position : null;
            const width = position ? position.width / spec.scale : columnWidth;
            const x = position ? position.x / spec.scale : left + column * (columnWidth + spec.gap);
            let y = position ? position.y / spec.scale : nextY[column];
            const category = categories.get(block.category)?.name || block.category;
            const section = menu.sections[block.category] || {};
            if (block.hidden) {
                regions.push({category:block.category,x,y,width,height:0});
                continue;
            }
            fonts = typography(format, template, block);
            const heading = fonts.heading.size + Math.max(0, 2 + fonts.heading.lineSpacing) + outline * 2;
            const row = Math.max(fonts.text.size + Math.max(0, spec.row - spec.name + fonts.text.lineSpacing),
                fonts.description.size + Math.max(0, 2 + fonts.description.lineSpacing)) + outline * 2;
            const infoSize = fonts.text.size * 10 / spec.name;
            const lineHeight = infoSize + Math.max(0, 3 + fonts.text.lineSpacing) + outline * 2;
            const titleSize = titleStyle.size ?? fonts.heading.size * 15 / (spec.heading - 2);
            const descriptionColor = fonts.description.color || template.descriptionColor || fonts.text.color || template.ink;

            const items = grouped.get(block.category) || [];
            const spacer = categories.get(block.category)?.type === 'spacer';
            const venue = block.category === 'venue-info';
            const notice = block.category === 'notice';
            const info = categories.get(block.category)?.type === 'info';
            const alignment = block.align;
            const anchor = x + (alignment === 'center' ? width / 2 : alignment === 'right' ? width : 0);
            const logoHeight = venue && menu.venue.logo && logo ? venueLogoHeight(format, template) / spec.scale : 0;
            font('text', infoSize, 500);
            const lines = venue ? [menu.venue.contact, menu.venue.website].flatMap(value => wrapped(value, width))
                : notice ? wrapped(menu.notice, width)
                    : info ? items.flatMap(item => wrapped([item.name, item.description].filter(Boolean).join(' '), width)) : [];
            // Portrait uses fixed fonts with wrapping, never shrink-to-fit.
            const portraitRows=format==='portrait'&&!info&&!venue&&!notice?items.map(item=>{
                font('text',item.price===''?fonts.text.size*(spec.detail+1.5)/spec.name:fonts.text.size,item.price===''?500:700);
                const reserve=item.price===''?0:ctx.measureText('$'+item.price).width+10;
                const names=wrapped(item.name,width-reserve);font('description');const details=wrapped(item.description,width);
                return {names,details,height:(names.length+details.length)*row,reserve};
            }):null;
            font('heading',notice?fonts.heading.size*12/(spec.heading-2):fonts.heading.size,notice?800:900);
            const headingLines=format==='portrait'&&!venue?wrapped(category.toUpperCase(),width):[category.toUpperCase()];
            const specialHeight = (venue || notice) ? logoHeight + lines.length * lineHeight
                : info ? lines.length * lineHeight : portraitRows?portraitRows.reduce((n,r)=>n+r.height,0):items.length * row;
            const titleHeight = !venue ? heading*Math.max(1,headingLines.length) : !titleStyle.show ? 0 : Math.max(heading, titleSize + 3 + outline * 2);
            const height = spacer ? block.spacerHeight / spec.scale : titleHeight + specialHeight + (section.note ? row : 0);
            nextY[column] += height + (spacer ? 0 : spec.spacing);
            const tolerance = 1 / spec.scale;
            const pastSide = height > 0 && (x < left - tolerance || y < top - tolerance || x + width > right + tolerance);
            const pastBottom = height > 0 && y + height > end + (freeform ? tolerance : 0.01);
            if (pastSide) {
                const message = category + ' crosses an output margin.';
                errors.push(message);
                overflow.push({category:block.category,message});
            }
            if (pastBottom) {
                const excess = Math.ceil((y + height - end) * spec.scale);
                const available = Math.max(0, Math.floor((end - y) * spec.scale));
                const required = Math.ceil(height * spec.scale);
                const columnLabel = freeform ? '' : ' in column ' + block.column;
                const message = `${category} needs ${required} px${columnLabel}, with ${available} px remaining. It ends ${excess} px below the bottom margin.`;
                errors.push(message);
                overflow.push({category:block.category, message});
            }

            regions.push({ category: block.category, x, y, width, height, spacer, pastMargin: pastSide || pastBottom });
            if (spacer) continue;
            ctx.textAlign = alignment;
            if (logoHeight) {
                const logoWidth = logoHeight * logo.width / logo.height;
                const offset = alignment === 'center' ? logoWidth / 2 : alignment === 'right' ? logoWidth : 0;
                if (logoWidth > width) errors.push('The venue logo is too wide for its section.');
                else ctx.drawImage(logo, anchor - offset, y, logoWidth, logoHeight);
                y += logoHeight;
            }
            if (venue && titleStyle.show) {
                font('heading', titleSize, titleStyle.bold ? 800 : 400, titleStyle.family || fonts.heading.family, titleStyle.italic);
                color(titleStyle.color || fonts.heading.color || template.header);
                const name = titleStyle.case === 'uppercase' ? menu.name.toUpperCase()
                    : titleStyle.case === 'lowercase' ? menu.name.toLowerCase() : menu.name;
                text(name, anchor, y + titleHeight / 2, width, 'Venue name');
            } else if (!venue) {
                font('heading', notice ? fonts.heading.size * 12 / (spec.heading - 2) : fonts.heading.size, notice ? 800 : 900);
                color(fonts.heading.color || template.header);
                headingLines.forEach((line,i)=>text(line,anchor,y+heading*(i+.5),width,category));
            }
            y += titleHeight;
            if (section.note) {
                font('description', fonts.description.size + 1);
                color(descriptionColor);
                text(section.note, anchor, y + row / 2, width, `${category} note`);
                y += row;
            }
            if (info) {
                font('text', infoSize, 500);
                color();
                for (const line of lines) {
                    text(line, anchor, y + lineHeight / 2, width, category);
                    y += lineHeight;
                }
                continue;
            }
            ctx.textAlign = 'left';
            for (const [itemIndex,item] of items.entries()) {
                if(portraitRows){
                    const layout=portraitRows[itemIndex];font('text',item.price===''?fonts.text.size*(spec.detail+1.5)/spec.name:fonts.text.size,item.price===''?500:700);color();
                    layout.names.forEach((line,i)=>text(line,x,y+row*(i+.5),width-layout.reserve,item.name));
                    if(item.price!==''){font('text');ctx.textAlign='right';text('$'+item.price,x+width,y+row/2,layout.reserve,item.name+' price');ctx.textAlign='left';}
                    y+=layout.names.length*row;font('description');color(descriptionColor);layout.details.forEach((line,i)=>text(line,x,y+row*(i+.5),width,item.name+' description'));y+=layout.details.length*row;continue;
                }
                color();
                font('text', item.price === '' ? fonts.text.size * (spec.detail + 1.5) / spec.name : fonts.text.size, item.price === '' ? 500 : 700);
                const rowY = y + row / 2;
                const priceWidth = item.price === '' ? 0 : ctx.measureText('$' + item.price).width + 10;
                const nameWidth = ctx.measureText(item.name).width;
                font('description');
                const detailWidth = item.description ? ctx.measureText(item.description).width + 6 : 0;
                const spare = Math.max(0, width - priceWidth - nameWidth - detailWidth - outline * 2);
                const start = x + (alignment === 'center' ? spare / 2 : alignment === 'right' ? spare : 0);
                font('text', item.price === '' ? fonts.text.size * (spec.detail + 1.5) / spec.name : fonts.text.size, item.price === '' ? 500 : 700);
                if (text(item.name, start, rowY, width - priceWidth, item.name) && item.description) {
                    font('description');
                    color(descriptionColor);
                    text(item.description, start + nameWidth + 6, rowY, width - priceWidth - nameWidth - 6, `${item.name} description`);
                }
                if (priceWidth) {
                    font('text');
                    color();
                    ctx.textAlign = 'right';
                    text('$' + item.price, x + width, rowY, priceWidth, item.name + ' price');
                    ctx.textAlign = 'left';
                    ctx.globalAlpha = 0.16;
                    ctx.fillRect(x, y + row - 0.6, width, 0.6);
                    ctx.globalAlpha = 1;
                }
                y += row;
            }
        }
        if (freeform) {
            for (const [index, first] of regions.entries()) {
                for (const second of regions.slice(index + 1)) {
                    if (!first.height || !second.height || first.x + first.width <= second.x + 0.2
                        || second.x + second.width <= first.x + 0.2 || first.y + first.height <= second.y + 0.2
                        || second.y + second.height <= first.y + 0.2) continue;
                    const message = `${categories.get(first.category).name} overlaps ${categories.get(second.category).name}.`;
                    first.conflict = second.conflict = true;
                    errors.push(message);
                    overflow.push({category:first.category, message});
                }
            }
        }
        fonts = typography(format, template);
        font('text', 9, 600);
        if ('letterSpacing' in ctx) ctx.letterSpacing = '0px';
        color();
        if (!overflow.length && revision && spec.height - end >= 8) {
            ctx.textAlign = 'right';
            text(revision, right, end + (spec.height - end) / 2, 94, 'Revision ID');
        }
        return { canvas, errors:[...errors,...fontErrors], regions, overflow };
    }

    function changes(before, after) {
        if (!before) return ['Initial publication.'];
        const list = [];
        if(JSON.stringify(before.pages||[])!==JSON.stringify(after.pages||[]))list.push('Changed added menu pages, layouts or section splits.');
        if (before.name !== after.name) list.push(`Menu name: ${before.name} → ${after.name}`);
        for (const field of ['contact', 'website', 'logo']) {
            if ((before.venue?.[field] ?? before.templates.print[field]) !== after.venue?.[field]) list.push('Changed Venue Info ' + field + '.');
        }
        if ((before.notice ?? before.templates.print.footer) !== after.notice) list.push('Changed the notice.');
        for (const category of after.categories) {
            const oldSection = before.sections?.[category.id] || before.templates.print.blocks.find(block => block.category === category.id) || {};
            const newSection = after.sections?.[category.id] || {};
            if ((oldSection.visible ?? null) !== (newSection.visible ?? null)) list.push(`${category.name} display limit: ${oldSection.visible ?? 'All'} → ${newSection.visible ?? 'All'}.`);
            if ((oldSection.note ?? '') !== (newSection.note ?? '')) list.push(`Changed ${category.name} note.`);
        }
        const oldItems = new Map(before.items.map(item => [item.id, item]));
        const newItems = new Map(after.items.map(item => [item.id, item]));
        for (const item of after.items) {
            const old = oldItems.get(item.id);
            if (!old) {
                list.push(`Added ${item.name}${item.price ? ' ($' + item.price + ')' : ''}`);
                continue;
            }
            for (const [field, label] of Object.entries({ name: 'Name', description: 'Description', price: 'Price', category: 'Category' })) {
                if (old[field] === item[field]) continue;
                const display = (value, version) => {
                    if (!value) return '(blank)';
                    if (field === 'price') return '$' + value;
                    if (field === 'category') return version.categories.find(category => category.id === value)?.name || value;
                    return value;
                };
                list.push(`${item.name} — ${label}: ${display(old[field], before)} → ${display(item[field], after)}`);
            }
        }
        for (const item of before.items) {
            if (!newItems.has(item.id)) list.push(`Removed ${item.name}`);
        }
        const oldOrder = before.items.filter(item => newItems.has(item.id)).map(item => item.id);
        const newOrder = after.items.filter(item => oldItems.has(item.id)).map(item => item.id);
        if (oldOrder.join() !== newOrder.join()) list.push('Changed menu item order.');
        for (const category of after.categories) {
            const old = before.categories.find(entry => entry.id === category.id);
            if (old && (old.type ?? 'list') !== (category.type ?? 'list')) list.push(`Changed ${category.name} section type.`);
            if (old && old.name !== category.name) list.push(`Category name: ${old.name} → ${category.name}`);
        }
        for (const format of Object.keys(formats)) {
            const oldTemplate = before.templates[format] || before.templates.tv;
            const newTemplate = after.templates[format] || after.templates.tv;
            const label = format === 'print' ? 'Print' : format==='portrait'?'Portrait TV':'Landscape TV';
            const fields = { background: 'background color', ink: 'text color' };
            if ((oldTemplate.header ?? oldTemplate.accent) !== newTemplate.header) list.push(`${label} — changed header color.`);
            if (['id', 'opacity', 'blend', 'size'].some(field => {
                const fallback = field === 'size' ? 100 : undefined;
                return (oldTemplate.image?.[field] ?? fallback) !== (newTemplate.image?.[field] ?? fallback);
            })) list.push(`${label} — changed background image settings.`);
            if (JSON.stringify(typography(format, oldTemplate)) !== JSON.stringify(typography(format, newTemplate))
                || (oldTemplate.descriptionColor || '') !== (newTemplate.descriptionColor || '')) {
                list.push(`${label} — changed typography.`);
            }
            if (venueLogoHeight(format, oldTemplate) !== venueLogoHeight(format, newTemplate)) {
                list.push(`${label} — changed venue logo height.`);
            }
            if (JSON.stringify(venueTitle(oldTemplate)) !== JSON.stringify(venueTitle(newTemplate))) {
                list.push(`${label} — changed venue name settings.`);
            }
            if (JSON.stringify(oldTemplate.outline || {}) !== JSON.stringify(newTemplate.outline || {})) list.push(`${label} — changed text outline.`);
            if ((oldTemplate.mode ?? 'column') !== (newTemplate.mode ?? 'column')) {
                list.push(`${label} — changed layout mode.`);
            }
            if (JSON.stringify(oldTemplate.margins) !== JSON.stringify(newTemplate.margins)) list.push(`${label} — changed margins.`);
            for (const [field, name] of Object.entries(fields)) {
                if (oldTemplate[field] !== newTemplate[field]) list.push(`${label} — changed ${name}.`);
            }
            const blockName = id => after.categories.find(category => category.id === id)?.name
                || before.categories.find(category => category.id === id)?.name || id;
            for (const block of newTemplate.blocks) {
                const old = oldTemplate.blocks.find(entry => entry.category === block.category);
                const name = blockName(block.category);
                if (!old) list.push(`${label} — added ${name} block.`);
                else {
                    if ((old.hidden ?? false) !== (block.hidden ?? false)) list.push(`${label} — changed ${name} visibility.`);
                    if (JSON.stringify(old.fonts || {}) !== JSON.stringify(block.fonts || {})) list.push(`${label} — changed ${name} typography.`);
                    if (newTemplate.mode === 'freeform' && JSON.stringify(old.position) !== JSON.stringify(block.position)) {
                        list.push(`${label} — changed ${name} position or width.`);
                    }
                    if ((old.spacerHeight ?? 0) !== (block.spacerHeight ?? 0)) list.push(`${label} — changed ${name} height.`);
                    if ((old.align ?? 'left') !== (block.align ?? 'left')) list.push(`${label} — changed ${name} alignment.`);
                    if (old.column !== block.column) list.push(`${label} — moved ${name} to column ${block.column}.`);

                }
            }
            for (const block of oldTemplate.blocks) {
                if (!newTemplate.blocks.some(entry => entry.category === block.category)) {
                    list.push(`${label} — removed ${blockName(block.category)} block.`);
                }
            }
            const order = template => template.blocks.map(block => block.category).join();
            if (order(oldTemplate) !== order(newTemplate)) list.push(`${label} — changed block order or membership.`);
        }
        return list.length ? list : ['No visible menu changes.'];
    }

    globalThis.hpmRender = { formats, geometry, typography, fontOptions, loadFont, prepareFonts, venueTitle, venueLogoHeight, render, snapshot, changes };
})();
