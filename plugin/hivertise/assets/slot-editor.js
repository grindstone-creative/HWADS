(()=>{'use strict';
const root=document.getElementById('hivertise-slot-editor'),config=window.HivertiseSlots;if(!root||!config)return;
if(config.can_configure===false){for(const name of ['post_title','parent_id','purpose','category','active_limit'])document.querySelectorAll('[name="'+name+'"]').forEach(input=>input.disabled=true);for(const id of ['publish','save-post']){const button=document.getElementById(id);if(button)button.hidden=true;}}
if(config.managed){root.querySelector('.hivertise-slot-toolbar').hidden=true;root.querySelector('[data-playlist-tools]').hidden=false;root.querySelector('#hivertise-picker-title').textContent='Choose ads for this Playlist';root.querySelector('[data-bulk]').hidden=false;}
const q=key=>root.querySelector('[data-'+key+']');let state={slots:[],reorder:false},selected=0,choices=[],busy=false;const bulkSelected=new Set();
const slot=()=>state.slots[selected];
function status(text){q('status').textContent=text;}
async function request(operation,extra={}){const body=new URLSearchParams({action:config.action||'hwads_slot_editor',nonce:config.nonce,playlist:config.playlist,date:q('date').value,operation,orientation:q('orientation')?.value||'horizontal'});for(const [key,value] of Object.entries(extra)){if(Array.isArray(value)&&value.some(item=>typeof item==='object'))body.set(key,JSON.stringify(value));else if(Array.isArray(value))for(const id of value)body.append(key+'[]',id);else body.set(key,value);}const response=await fetch(config.ajax,{method:'POST',credentials:'same-origin',body});const result=await response.json();if(!response.ok||!result.success)throw Error(result.data?.message||'The request failed. Reload and try again.');return result.data;}
function apply(data){const id=slot()?.reservation;state=data;selected=Math.max(0,state.slots.findIndex(s=>s.reservation===id&&id));const revision=document.querySelector('[name="hwads_revision"]');if(revision)revision.value=state.revision;render();}
function button(text,fn){const b=document.createElement('button');b.type='button';b.className='button';b.textContent=text;b.onclick=fn;return b;}
function render(){const s=slot();if(!s)return;q('preview').querySelector('video')?.pause();q('preview').replaceChildren();if(s.item){const frame=document.createElement('div');frame.className='hivertise-slot-frame';frame.style.aspectRatio=(s.item.width||16)+'/'+(s.item.height||9);const video=String(s.item.mime||'').startsWith('video/'),media=document.createElement(video?'video':'img');media.src=s.item.url;media.alt=s.item.title||'';if(video){media.controls=true;media.preload='metadata';media.muted=true;}frame.append(media);q('preview').append(frame);window.HWADSOverlays?.render(frame,s.item);}
else{const blank=document.createElement('div');blank.className='hivertise-slot-blank';const h=document.createElement('h3');h.textContent=config.managed?'Empty playlist position':'Blank Ad Slot';blank.append(h,document.createTextNode(s.held?'Awaiting payment':s.reserved?'Reserved · No ad assigned':config.managed?'No ad assigned':'Available · No reservation'));if(s.manage)blank.append(button('Choose an ad',open));q('preview').append(blank);}
q('selection').textContent=(config.managed?'Position ':'Ad Slot ')+s.number+' of '+state.slots.length+(s.item?' · '+s.item.title+' · Ad #'+s.ad_id:'')+(s.period?' · '+s.period:'')+(s.item?.qr_preview_only?' · QR preview only — publish this ad in the playlist for a live tracking link.':'');q('strip').replaceChildren();state.slots.forEach((item,i)=>{const b=button('',()=>{selected=i;render();if(!item.item&&item.manage)open();});b.className='hivertise-slot-thumb';b.setAttribute('aria-pressed',String(i===selected));b.setAttribute('aria-label','Ad Slot '+item.number+': '+(item.item?.title||'Empty'));if(item.thumbnail){const img=document.createElement('img');img.src=item.thumbnail;img.alt='';b.append(img);}else{const empty=document.createElement('span');empty.textContent=item.item?item.item.title:'';b.append(empty);}const label=document.createElement('small');label.textContent=item.number+' · '+(item.pending?'Replacement pending':item.item?'Assigned':item.reserved?'Reserved empty':'Available');b.append(label);q('strip').append(b);});
q('capacity').textContent=state.slots.filter(s=>s.item).length+' assigned · '+state.slots.filter(s=>s.reserved&&!s.item).length+(config.managed?' empty · ':' reserved empty · ')+state.slots.filter(s=>!s.reserved).length+' available';q('choose').hidden=!s.manage;q('choose').textContent=s.item?'Choose replacement':'Choose an ad';q('remove').hidden=!s.manage||(!s.item&&!s.pending);q('remove').textContent=s.pending?'Remove ad / pending replacement':'Remove ad';q('edit').hidden=!s.edit;q('edit').href=s.edit||'#';q('pending').textContent=s.pending?s.pending+' — pending replacement. '+(s.item?'The current ad continues while this replacement awaits approval.':'This slot remains blank until approval.') :'';
root.querySelectorAll('[data-move]').forEach(b=>{b.hidden=!state.reorder;const target=selected+Number(b.dataset.move);b.disabled=!s.reservation||target<0||target>=state.slots.length||!state.slots[target]?.reservation;});}
const picker=q('picker');
const pickerList=picker.querySelector('.hivertise-picker-list');
let loadedOrientation=q('orientation').value;

function pickerStatus(message, isError=false) {
    const notice=q('picker-status');
    notice.textContent=message;
    notice.hidden=!message;
    notice.classList.toggle('hivertise-picker-error',isError);
}

async function run(fn, message='') {
    if(busy)return;
    busy=true;
    root.setAttribute('aria-busy','true');
    if(picker.open){
        pickerStatus(message);
        picker.inert=true;
    }
    try {
        await fn();
    } catch(error) {
        if(picker.open)pickerStatus(error.message,true);
        else status(error.message);
    } finally {
        busy=false;
        picker.inert=false;
        root.removeAttribute('aria-busy');
    }
}

async function load(){await run(async()=>{status('Loading Ad Slots…');apply(await request('load'));status('');});}

async function open() {
    if(!slot()?.manage)return;
    await run(async()=>{
        status('Loading accessible ads…');
        choices=await request('choices',{reservation:slot().reservation});
        loadedOrientation=q('orientation').value;
        bulkSelected.clear();
        q('search').value='';
        q('filter').value='approved';
        renderChoices();
        pickerStatus('');
        picker.showModal();
        pickerList.scrollTop=0;
        status('');
    });
}

function filteredChoices() {
    const needle=q('search').value.trim().toLowerCase();
    const filter=q('filter').value;
    return choices.filter(ad=>(filter==='all'||ad.status===filter)&&
        (ad.title.toLowerCase().includes(needle)||String(ad.id).includes(needle)))
        .sort((a,b)=>q('sort').value==='id'?a.id-b.id:a.title.localeCompare(b.title));
}

const canBulkAdd=ad=>ad.status==='approved'&&!ad.selected;

function updateBulkControls(visible) {
    if(!config.managed)return;
    const eligible=visible.filter(canBulkAdd);
    q('select-visible').disabled=!eligible.length;
    q('select-visible').textContent=eligible.length&&eligible.every(ad=>bulkSelected.has(ad.id))
        ?'Clear visible selection':'Select all visible approved ads';
    q('bulk-count').textContent=bulkSelected.size+' selected';
    q('bulk-add').disabled=!bulkSelected.size;
}

function renderChoices() {
    const visible=filteredChoices();
    const rows=document.createDocumentFragment();
    for(const ad of visible){
        const tr=document.createElement('tr');
        const preview=document.createElement('td');
        if(ad.thumbnail){
            const img=document.createElement('img');
            img.src=ad.thumbnail;
            img.alt='';
            img.width=100;
            img.loading='lazy';
            preview.append(img);
        }
        tr.append(preview);
        const approval=ad.status==='approved'?'Approved · revision '+ad.revision:
            ad.status==='pending'?'Submitted / Pending':ad.label||'Draft';
        for(const text of [ad.title,ad.id,approval]){
            const td=document.createElement('td');
            td.textContent=text;
            tr.append(td);
        }
        const actions=document.createElement('td');
        const actionLabel=ad.status==='approved'?'Use this ad':
            ad.status==='pending'?'Use when approved':'Submit for approval and use when approved';
        const use=button(actionLabel,()=>useAd(ad));
        use.setAttribute('aria-label',actionLabel+': '+ad.title);
        actions.append(use);
        if(config.managed){
            const label=document.createElement('label');
            label.className='hivertise-bulk-choice';
            const check=document.createElement('input');
            check.type='checkbox';
            check.checked=bulkSelected.has(ad.id);
            check.disabled=!canBulkAdd(ad);
            check.setAttribute('aria-label','Add '+ad.title+' to the playlist');
            check.addEventListener('change',()=>{
                if(check.checked)bulkSelected.add(ad.id);
                else bulkSelected.delete(ad.id);
                updateBulkControls(visible);
            });
            label.append(check,document.createTextNode(ad.selected?'Already in playlist':'Select'));
            actions.append(label);
        }
        tr.append(actions);
        rows.append(tr);
    }
    if(!visible.length){
        const tr=document.createElement('tr'),td=document.createElement('td');
        td.colSpan=5;
        td.textContent='No accessible ads match these filters.';
        tr.append(td);
        rows.append(tr);
    }
    q('choices').replaceChildren(rows);
    updateBulkControls(visible);
}

async function useAd(ad) {
    await run(async()=>{
        const s=slot();
        if(!s)return;
        const data=await request('choose',{reservation:s.reservation,token:s.token,ad:ad.id,
            revision:ad.revision,record_revision:ad.record_revision});
        apply(data);
        picker.close();
        status(slot()?.pending?'Submission / pending assignment saved. The existing ad remains in place until approval.':
            config.managed?'Approved ad assigned to this playlist.':'Approved ad assigned. The reservation and ad schedule control playback.');
    },'Saving ad selection…');
}

q('load').onclick=load;
q('choose').onclick=open;
if(config.managed)q('bulk-open').onclick=open;
q('close').onclick=()=>picker.close();
picker.addEventListener('cancel',event=>{if(busy)event.preventDefault();});
for(const field of ['search','filter','sort']){
    q(field).addEventListener(field==='search'?'input':'change',()=>{
        renderChoices();
        pickerList.scrollTop=0;
    });
}

q('orientation').onchange=()=>run(async()=>{
    try {
        choices=await request('choices',{reservation:slot().reservation});
        loadedOrientation=q('orientation').value;
        bulkSelected.clear();
        renderChoices();
        pickerList.scrollTop=0;
        pickerStatus('');
    } finally {
        q('orientation').value=loadedOrientation;
    }
},'Loading ads…');

if(config.managed){
    q('select-visible').onclick=()=>{
        const visible=filteredChoices();
        const eligible=visible.filter(canBulkAdd);
        const clear=eligible.every(ad=>bulkSelected.has(ad.id));
        for(const ad of eligible){
            if(clear)bulkSelected.delete(ad.id);
            else bulkSelected.add(ad.id);
        }
        q('choices').querySelectorAll('input').forEach((check,index)=>{
            check.checked=bulkSelected.has(visible[index].id);
        });
        updateBulkControls(visible);
    };
    q('bulk-add').onclick=()=>run(async()=>{
        const ads=Array.from(bulkSelected,id=>choices.find(ad=>ad.id===id)).filter(Boolean).map(ad=>({
            id:ad.id,revision:ad.revision,record_revision:ad.record_revision
        }));
        const data=await request('bulk_add',{token:String(state.revision),ads});
        bulkSelected.clear();
        apply(data);
        picker.close();
        status('Added '+ads.length+' ad'+(ads.length===1?'':'s')+' to the next open playlist positions.'+
            (data.published?'':' Publish the playlist to make them live.'));
    },'Adding selected ads…');
}
q('remove').onclick=()=>run(async()=>{const s=slot();apply(await request('remove',{reservation:s.reservation,token:s.token}));status(config.managed?'Ad and pending replacement removed from this playlist.':'Ad and pending replacement removed. The paid reservation remains in place.');});
root.querySelectorAll('[data-move]').forEach(b=>b.onclick=()=>run(async()=>{const target=selected+Number(b.dataset.move),list=state.slots.slice();if(!list[target]?.reservation||!slot()?.reservation)return;[list[selected],list[target]]=[list[target],list[selected]];const id=slot().reservation;apply(await request('reorder',{token:slot().token,order:list.filter(s=>s.reservation).map(s=>s.reservation)}));selected=Math.max(0,state.slots.findIndex(s=>s.reservation===id));render();status(config.managed?'Playlist order updated.':'Playlist order updated. Ad Slot reservations and owners are unchanged.');}));
load();})();
