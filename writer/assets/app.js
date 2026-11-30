'use strict';
const $=id=>document.getElementById(id), token=document.querySelector('meta[name=writer-token]').content;
const compactScreen=matchMedia('(min-width: 640px) and (max-height: 700px)');
function activityLayout(){document.querySelector('.activity').open=!compactScreen.matches;}
activityLayout();compactScreen.addEventListener('change',activityLayout);
let state=null,pending=null,uiError='',uploading=false,setupShown=false;
const text=(id,value)=>{if(id==='driveIcon'&&value==='♧'){$(id).innerHTML='<svg viewBox="0 0 64 88" width="64" height="88" fill="none" stroke="currentColor" stroke-width="3.5" aria-hidden="true"><path d="M18 29V5h28v24M18 5h28M23 13v7m18-7v7M14 29h36a5 5 0 0 1 5 5v35a23 23 0 0 1-46 0V34a5 5 0 0 1 5-5Z"/><path d="M32 70V40m-5 6 5-6 5 6M32 59l-9-8v-6m9 12 9-7v-5"/><circle cx="32" cy="70" r="3"/></svg>';return;}$(id).textContent=value;};
function show(id,on){$(id).hidden=!on;}
async function api(path,body,binary=false){const r=await fetch(path,{method:'POST',headers:{'X-Writer-Token':token,'Content-Type':binary?'application/zip':'application/json'},body:binary?body:JSON.stringify(body)});const v=await r.json();if(!r.ok)throw Error(v.error||'The operation failed.');return v;}
async function action(action,data={}){try{uiError='';await api('/action',{action,...data});await refresh();return true;}catch(e){uiError=e.message;render();return false;}}
function options(select,rows,value){const current=select.value;const signature=JSON.stringify(rows);if(select.dataset.rows!==signature){select.replaceChildren(...rows.map(([v,l])=>{const o=document.createElement('option');o.value=v;o.textContent=l;return o;}));select.dataset.rows=signature;select.value=rows.some(r=>String(r[0])===current)?current:String(value??rows[0]?.[0]??'');}}
function render(){if(!state)return;const s=state,blocked=s.busy||s.network_busy||uploading,d=s.drives.length===1?s.drives[0]:null;
text('locationLabel',s.location_label);text('connection',s.connected?'Connected':'Offline');$('connection').classList.toggle('online',s.connected);text('version','Writer '+s.version);
const error=uiError||s.error||s.connection_error;show('message',!!(error||s.notice));text('message',error||s.notice);$('message').classList.toggle('error',!!error);
text('contentLocation',s.location_label);text('selectedExport',s.content?.label||'No export selected');text('included',Object.keys(s.folders).join(', ')||'—');show('offlineBadge',!!s.content);show('available',!!s.available);text('availableText',s.available?'Available export: '+(s.available.created_at||'Prepared content'):'');
options($('locationSelect'),s.locations.map(x=>[x.id,x.venue_name+' / '+x.name]),s.location);
for(const input of document.querySelectorAll('input[name=mode]')){input.checked=input.value===s.mode;input.disabled=blocked;}
show('autoControls',s.mode==='automatic');text('autoLabel',s.paused?'Automatic writing is paused':'Automatic writing is active');text('pause',s.paused?'Resume automatic writing':'Pause automatic writing');
show('progressArea',s.busy);$('progress').value=s.percent;text('phase',s.phase+' · '+s.percent+'%');
show('driveActions',!!d&&!s.busy&&!s.result);$('write').disabled=blocked||!Object.keys(s.folders).length||!!d?.blank;
$('formatOpen').disabled=blocked;
show('formatOpen',!!d&&!s.busy);
$('driveTitle').className='';
if(s.busy){text('driveIcon','↻');text('driveTitle','PREPARING DRIVE');text('driveDetail','Keep the drive connected until verification finishes.');}
else if(s.result){text('driveIcon',s.result.success?'✓':'!');text('driveTitle',s.result.success?(s.result.formatted?'FORMATTED — ':'SAFE TO REMOVE — ')+s.result.tv:'WRITE FAILED');$('driveTitle').className=s.result.success?'success':'failure';text('driveDetail',s.result.message);if(d&&(s.result.formatted||!s.result.success)){show('driveActions',true);text('write','Retry format and load');}}
else if(!s.drives.length){text('driveIcon','♧');text('driveTitle','NO USB LOADED');text('driveDetail','Insert a drive to continue.');}
else if(s.drives.length>1){text('driveIcon','!');text('driveTitle','MULTIPLE DRIVES CONNECTED');text('driveDetail','Leave only the drive you want to prepare connected.');}
else {text('driveIcon','▣');text('driveTitle',d.blank?'NEW DRIVE DETECTED':d.label.toUpperCase()+' DETECTED');text('driveDetail',(Number(d.bytes)/1e9).toFixed(1)+' GB · '+(s.folders[d.label]?s.folders[d.label]+' prepared images': 'Choose matching TV content below.'));text('write','Format and load drive');}
options($('tvSelect'),Object.entries(s.folders).map(([tv,n])=>[tv,tv+' · '+n+' images']),d?.label);
if(d&&s.mode!=='manual'&&s.folders[d.label])$('tvSelect').value=d.label;
$('tvSelect').disabled=blocked||(s.mode!=='manual'&&!!d&&!!s.folders[d.label]);
show('enroll',!!d&&s.mode==='automatic'&&!d.enrolled);$('enroll').disabled=blocked||!d?.can_enroll||!s.folders[d?.label];
for(const id of ['refresh','download','locationSave','localOpen','revoke','pause','confirmWrite'])$(id).disabled=blocked;
$('refresh').disabled=blocked||!s.locations.length;
const history=$('history');history.replaceChildren();if(!s.history.length){const p=document.createElement('p');p.className='muted';p.textContent='Verified drives will appear here.';history.append(p);}for(const row of s.history){const div=document.createElement('div');div.className='history-row';for(const [tag,value,cls] of [['span',row.success?'✓':'!',row.success?'success':'failure'],['strong',row.tv,''],['span',row.message,''],['time',row.time,'muted']]){const e=document.createElement(tag);e.textContent=value;e.className=cls;div.append(e);}history.append(div);}
text('footerStatus',s.busy?'Writing in progress. Keep the drive connected.':s.result?.success?'Remove this drive, then insert the next one.':'Ready for the next drive');
if(s.setup&&!setupShown){setupShown=true;$('settings').showModal();}
}
async function refresh(){try{const r=await fetch('/state',{headers:{'X-Writer-Token':token}});if(!r.ok)throw Error('Could not read Writer status.');state=await r.json();render();}catch(e){text('message','The Writer connection was interrupted. Reopen the application.');show('message',true);}}
for(const b of document.querySelectorAll('[data-close]'))b.onclick=()=>$(b.dataset.close).close();
$('closeApp').onclick=async()=>{if(state?.busy&&!confirm('A drive is still being prepared. Close automatically after the drive finishes?'))return;await action('close');};
$('settingsOpen').onclick=()=>{$('site').value=state?.site||'';$('writer').value=state?.writer||'';$('key').value='';$('settings').showModal();};
$('locationOpen').onclick=()=>$('locations').showModal();
$('localOpen').onclick=()=>$('local').showModal();
$('connectionForm').onsubmit=async e=>{e.preventDefault();if(await action('connect',{site:$('site').value,writer:Number($('writer').value),key:$('key').value})){$('key').value='';$('settings').close();}};
$('locationSave').onclick=async()=>{if(await action('location',{location:Number($('locationSelect').value)}))$('locations').close();};
$('refresh').onclick=()=>action('refresh');$('download').onclick=()=>action('download');
for(const input of document.querySelectorAll('input[name=mode]'))input.onchange=()=>action('mode',{mode:input.value});
$('pause').onclick=()=>action('pause',{paused:!state.paused});
$('revoke').onclick=()=>action('revoke');
$('enroll').onclick=()=>{const d=state.drives[0];if(confirm('Authorize '+d.label+' for automatic erasure and loading whenever this drive is inserted while automatic writing is active?'))action('enroll',{node:d.node,identity:d.identity});};
let formatDrive=null;
function formatChoice(){const device=state.devices.find(x=>String(x.id)===$('formatDevice').value);if(device?.folder){$('formatLabel').value=device.folder;$('formatLabel').disabled=true;text('formatHint','Using the TV label assigned to this device in the prepared export.');}else{$('formatLabel').disabled=false;text('formatHint','This device has no prepared export slot yet. Use the same TV slot when preparing its export in Hivertise.');}$('formatStart').disabled=!device;}
$('formatOpen').onclick=()=>{const d=state.drives[0];if(!d)return;if(!confirm('Are you sure you want to erase all contents on '+d.label+' ('+(Number(d.bytes)/1e9).toFixed(1)+' GB)? Next, choose the device this drive is for.'))return;formatDrive={node:d.node,identity:d.identity,confirmed:true};text('formatDriveDetail',state.location_label+' · '+d.label+' · '+(Number(d.bytes)/1e9).toFixed(1)+' GB');options($('formatDevice'),(state.devices||[]).map(x=>[x.id,x.name+(x.folder?' · '+x.folder:'')]),null);if(!state.devices?.length)text('formatHint','No available devices are listed. Connect and refresh this location; Hivertise must support the Writer device list.');else formatChoice();$('formatStart').disabled=!state.devices?.length;$('format').showModal();};
$('formatDevice').onchange=formatChoice;
$('formatStart').onclick=async()=>{if(await action('format',{...formatDrive,device:Number($('formatDevice').value),tv:$('formatLabel').value}))$('format').close();};
$('write').onclick=()=>{const d=state.drives[0],tv=$('tvSelect').value;if(!d||!tv)return;pending={node:d.node,identity:d.identity,tv,confirmed:true};text('confirmTitle','Ready to load '+tv);text('confirmDetail',d.label+' · '+(Number(d.bytes)/1e9).toFixed(1)+' GB · '+state.folders[tv]+' images from '+(state.content?.label||'selected export'));$('confirm').showModal();};
$('confirmWrite').onclick=async()=>{if(await action('write',pending))$('confirm').close();};
window.addEventListener('beforeunload',e=>{if(state?.busy){e.preventDefault();e.returnValue='';}});
// Store-only ZIP creation keeps local files on the station. The backend validates
// every TV path, consecutive filename and size again before it activates content.
const crcTable=Array.from({length:256},(_,n)=>{for(let k=0;k<8;k++)n=(n&1)?0xedb88320^(n>>>1):n>>>1;return n>>>0;});
function crc(bytes){let c=0xffffffff;for(const b of bytes)c=crcTable[(c^b)&255]^(c>>>8);return(c^0xffffffff)>>>0;}
function header(size){const bytes=new Uint8Array(size);return[bytes,new DataView(bytes.buffer)];}
async function zipFiles(files){const local=[],central=[];let offset=0,total=0;
for(const {file,name} of files){total+=file.size;if(total>250*1024*1024)throw Error('Choose content no larger than 250 MB.');const data=new Uint8Array(await file.arrayBuffer()),nameBytes=new TextEncoder().encode(name),sum=crc(data);const [h,v]=header(30);v.setUint32(0,0x04034b50,true);v.setUint16(4,20,true);v.setUint32(14,sum,true);v.setUint32(18,data.length,true);v.setUint32(22,data.length,true);v.setUint16(26,nameBytes.length,true);local.push(h,nameBytes,data);const[c,w]=header(46);w.setUint32(0,0x02014b50,true);w.setUint16(4,20,true);w.setUint16(6,20,true);w.setUint32(16,sum,true);w.setUint32(20,data.length,true);w.setUint32(24,data.length,true);w.setUint16(28,nameBytes.length,true);w.setUint32(42,offset,true);central.push(c,nameBytes);offset+=h.length+nameBytes.length+data.length;}
const[e,v]=header(22);v.setUint32(0,0x06054b50,true);v.setUint16(8,files.length,true);v.setUint16(10,files.length,true);v.setUint32(12,central.reduce((s,b)=>s+b.length,0),true);v.setUint32(16,offset,true);return new Blob([...local,...central,e],{type:'application/zip'});}
async function upload(files,folder=false){if(!files.length)return;uploading=true;render();text('uploadStatus','Checking and preparing content…');try{let body;if(files.length===1&&files[0].name.toLowerCase().endsWith('.zip'))body=files[0];else{const input=[...files].filter(f=>!f.name.startsWith('.'));if(!input.length)throw Error('No JPEGs were selected.');const loose=input.every(f=>!f.webkitRelativePath);if(!folder&&!loose)throw Error('Choose a prepared folder.');const rows=input.map((file,index)=>{if(!/\.jpe?g$/i.test(file.name))throw Error('Local content must contain only JPEGs.');let name;if(loose)name=$('manualTV').value+'/'+String(index+1).padStart(3,'0')+'.jpg';else{const match=file.webkitRelativePath.match(/(?:^|\/)(TV-0[1-9])\/(\d{3}\.jpg)$/);if(!match)throw Error('Use TV-01 folders containing 001.jpg, 002.jpg and so on.');name=match[1]+'/'+match[2];}return{file,name};});body=await zipFiles(rows);}if(body.size>250*1024*1024)throw Error('Choose an export no larger than 250 MB.');await api('/upload',body,true);text('uploadStatus','Content selected.');$('local').close();uiError='';}catch(e){text('uploadStatus',e.message);uiError=e.message;}finally{uploading=false;for(const id of ['zip','folder','images'])$(id).value='';await refresh();}}
$('zip').onchange=e=>upload(e.target.files);$('folder').onchange=e=>upload(e.target.files,true);$('images').onchange=e=>upload(e.target.files);
const drop=$('drop');for(const event of ['dragover','drop'])document.addEventListener(event,e=>e.preventDefault());drop.ondragover=e=>{e.preventDefault();drop.classList.add('over');};drop.ondragleave=()=>drop.classList.remove('over');drop.ondrop=e=>{e.preventDefault();drop.classList.remove('over');upload(e.dataTransfer.files);};
refresh();setInterval(refresh,1000);
