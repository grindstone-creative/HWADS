(() => {
'use strict';
const root=document.getElementById('hive-delivery');if(!root)return;
const select=document.getElementById('hive-export-device'),location=document.getElementById('hive-location'),status=document.getElementById('hive-delivery-status'),history=document.getElementById('hive-export-history'),generate=document.getElementById('hive-generate');
let busy=false,catalog=[],prepared=null;
const allPhotos=document.getElementById('hive-include-all-photos');
async function request(data){
 if (allPhotos && ['catalog','plan'].includes(data.operation)) data.include_all_photos=allPhotos.checked;
 const body=new URLSearchParams({action:'hive_delivery',nonce:HIVEDelivery.nonce,request:JSON.stringify(data)});
 let response;try{response=await fetch(HIVEDelivery.url,{method:'POST',body,signal:AbortSignal.timeout(60000)});}catch(e){throw Error('Transfer interrupted or timed out. Check exports before retrying.');}
 let result;try{result=await response.json();}catch(e){throw Error('The server rejected the transfer (HTTP '+response.status+'). No completed export was confirmed.');}
 if(!response.ok||!result.success)throw Error(result.data?.message||'Delivery failed (HTTP '+response.status+').');return result.data;
}
function choices(){return [...select.options].filter(o=>o.value!=='all'&&(!location||o.dataset.location===location.value)&&(select.value==='all'||o.value===select.value));}
function locations(){if(location){for(const o of select.options)if(o.value!=='all')o.hidden=o.dataset.location!==location.value;if(select.selectedOptions[0]?.hidden)select.value='all';}return refresh();}
function versions(list,names={},fallback='No published playlists') {
 const rows=document.createElement('ul');rows.className='hive-export-versions';
 for(const version of list||[]){
  const item=document.createElement('li'),title=names[version.playlist_id];
  item.textContent=(title?title+' ':'')+'v'+version.published_version_id;
  rows.append(item);
 }
 if(!rows.childElementCount){const item=document.createElement('li');item.textContent=fallback;rows.append(item);}
 return rows;
}
function shortId(value,fallback){
 if(!value)return fallback;
 const id=document.createElement('code');id.textContent=value.slice(0,12);id.title=value;return id;
}
function exportPlaylists(row,names){
 const content=document.createDocumentFragment();
 if(row.published_playlists?.length)content.append(versions(row.published_playlists,names));
 if(row.filters?.include_all_photos){
  const coverage=document.createElement('small');coverage.className='hive-export-playlist-id';
  coverage.textContent='Includes every album photo';content.append(coverage);
 }
 const identifier=document.createElement('small');identifier.className='hive-export-playlist-id';
 identifier.append('Playlist ID ',shortId(row.content_version,'unavailable'));content.append(identifier);
 return content;
}
function deliverySummary(entry){
 const summary=document.createElement('dl');summary.className='hive-export-summary';
 for(const [label,value] of [
  ['Status',entry.status],['Current published playlists',versions(entry.current_published_playlists,entry.playlist_names)],
  ['Latest generated export',shortId(entry.latest_export_id,'None')],['Installed export',shortId(entry.installed_export_id,'Unknown')],
 ]){const term=document.createElement('dt'),detail=document.createElement('dd');term.textContent=label;detail.append(value);summary.append(term,detail);}
 return summary;
}
const columns=['Generated','Published playlist version','Export ID','Drive','Size','Download'];
function exportTable(entry,rows,latest){
 const table=document.createElement('table');table.className='widefat fixed striped hive-export-table';
 table.setAttribute('role','table');table.setAttribute('aria-label',entry.title+(latest?' latest export':' older exports'));
 const header=table.createTHead(),headerRow=header.insertRow();
 for(const label of columns){const th=document.createElement('th');th.scope='col';th.textContent=label;headerRow.append(th);}
 const body=table.createTBody();
 for(const row of rows){
  const date=new Date(row.created_at).toLocaleString(),generated=document.createElement('div');generated.textContent=date;
  const recommended=latest&&!entry.needs_generation;
  if(latest){const label=document.createElement('small');label.textContent=recommended?'Latest · Recommended':'Latest saved export';label.className='hive-export-latest';generated.append(label);}
  const link=document.createElement('a'),url=new URL(HIVEDelivery.url.replace('admin-ajax.php','admin-post.php'));
  url.search=new URLSearchParams({action:'hive_export_download',device:entry.device,export:row.id,_wpnonce:row.download_nonce});
  link.href=url;link.textContent='Download ZIP';link.setAttribute('aria-label','Download '+(recommended?'latest recommended export':'export from '+date));
  const cells=[generated,exportPlaylists(row,entry.playlist_names),shortId(row.id,'Unknown'),row.folder,(row.bytes/1048576).toFixed(1)+' MB',link];
  const tr=body.insertRow();tr.setAttribute('role','row');
  cells.forEach((value,i)=>{const td=tr.insertCell(),content=document.createElement('div');td.dataset.label=columns[i];td.setAttribute('role','cell');content.append(value);td.append(content);});
 }
 return table;
}
let refreshId=0;
async function refresh(){if(busy)return;const id=++refreshId;generate.disabled=true;history.replaceChildren();catalog=[];status.textContent='Checking saved exports…';try{
 const results=await Promise.all(choices().map(option=>request({device:Number(option.value),operation:'catalog'})));
 if(id!==refreshId)return;
 catalog=results;
 for(const entry of catalog){
  const section=document.createElement('section'),title=document.createElement('h2');title.textContent=entry.title;section.append(title,deliverySummary(entry));
  const coverage=entry.photo_coverage;
  if(coverage?.total){
   const detail=document.createElement('p');
   detail.textContent='The current settings include '+coverage.included+' of '+coverage.total+' photos from multi-photo placements.';
   section.append(detail);
  }
  if(entry.error){const warning=document.createElement('p');warning.textContent=entry.error;section.append(warning);}
  const [latest,...older]=entry.history;
  if(latest)formatHistory(section,entry,latest,older);
  else{const empty=document.createElement('p');empty.textContent='No completed export yet.';section.append(empty);}
  history.append(section);
 }
 generate.disabled=!catalog.some(x=>x.needs_generation&&!x.error);status.textContent='Saved exports can be downloaded without generating again.';
 }catch(e){if(id===refreshId)status.textContent=e.message;}}
function formatHistory(section,entry,latest,older){
 section.append(exportTable(entry,[latest],true));
 if(!older.length)return;
 const details=document.createElement('details'),summary=document.createElement('summary');
 details.className='hive-export-older';summary.textContent='Older exports ('+older.length+')';
 details.append(summary,exportTable(entry,older,false));section.append(details);
}
async function publish(device){const current=await request({device,operation:'catalog'});if(!current.needs_generation)return;
 const data=await request({device,operation:'plan'}),plan=data.plan;let raw;
 if(prepared?.export_id===plan.export_id&&prepared.device===device){raw=prepared.raw;}else{const entries=[],rendered=new Map();
 for(const [i,item] of plan.slides.entries()){status.textContent='Generating '+plan.title+' · '+(i+1)+' / '+plan.slides.length;const key=JSON.stringify(item);if(!rendered.has(key)){const bytes=await HIVEExport.render(item);rendered.set(key,[bytes,HIVEExport.crc32(bytes)]);}entries.push([plan.folder+'/'+String(i+1).padStart(3,'0')+'.jpg',...rendered.get(key)]);}
 const manifest={schema:1,export_id:plan.export_id,device_id:plan.device_id,created_at:plan.created_at,content_version:plan.content_version,export_fingerprint:plan.export_fingerprint,published_playlist_fingerprint:plan.published_playlist_fingerprint,published_playlists:plan.published_playlists,playlist_ids:[...new Set(plan.published_playlists.map(x=>x.playlist_id))],published_version_ids:[...new Set(plan.published_playlists.map(x=>x.published_version_id))],placement_ids:plan.placement_ids,filters:plan.filters};
 const manifestBytes=new TextEncoder().encode(JSON.stringify(manifest));entries.push(['adpoc-export.json',manifestBytes,HIVEExport.crc32(manifestBytes)]);
 const zip=HIVEExport.archive(entries);raw=new Uint8Array(await zip.arrayBuffer());if(raw.length>250*1048576)throw Error('Device export exceeds 250 MB.');prepared={device,export_id:plan.export_id,raw};}
 for(let offset=0;offset<raw.length;offset+=data.chunk_bytes){const part=raw.subarray(offset,offset+data.chunk_bytes);let encoded='';for(let i=0;i<part.length;i+=8192)encoded+=String.fromCharCode(...part.subarray(i,i+8192));status.textContent='Saving '+plan.title+' · '+Math.floor(offset/raw.length*100)+'%';await request({device,operation:'chunk',ticket:data.ticket,offset,data:btoa(encoded)});}
 status.textContent='Verifying '+plan.title+'…';const digest=await crypto.subtle.digest('SHA-256',raw);await request({device,operation:'finish',ticket:data.ticket,bytes:raw.length,sha256:[...new Uint8Array(digest)].map(x=>x.toString(16).padStart(2,'0')).join('')});
}
generate.onclick=async()=>{if(busy)return;busy=true;generate.disabled=select.disabled=allPhotos.disabled=true;if(location)location.disabled=true;let error='';try{for(const option of choices())await publish(Number(option.value));}catch(e){error=e.message;}finally{busy=false;select.disabled=allPhotos.disabled=false;if(location)location.disabled=false;await refresh();if(error)status.textContent=error;}};
allPhotos.onchange=refresh;select.onchange=refresh;if(location)location.onchange=locations;locations();
})();
