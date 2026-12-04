(() => {
'use strict';
const root=document.getElementById('hive-delivery');if(!root)return;
const select=document.getElementById('hive-export-device'),location=document.getElementById('hive-location'),status=document.getElementById('hive-delivery-status'),history=document.getElementById('hive-export-history'),generate=document.getElementById('hive-generate');
let busy=false,catalog=[],prepared=null;
async function request(data){
 const body=new URLSearchParams({action:'hive_delivery',nonce:HIVEDelivery.nonce,request:JSON.stringify(data)});
 let response;try{response=await fetch(HIVEDelivery.url,{method:'POST',body,signal:AbortSignal.timeout(60000)});}catch(e){throw Error('Transfer interrupted or timed out. Check exports before retrying.');}
 let result;try{result=await response.json();}catch(e){throw Error('The server rejected the transfer (HTTP '+response.status+'). No completed export was confirmed.');}
 if(!response.ok||!result.success)throw Error(result.data?.message||'Delivery failed (HTTP '+response.status+').');return result.data;
}
function choices(){return [...select.options].filter(o=>o.value!=='all'&&(!location||o.dataset.location===location.value)&&(select.value==='all'||o.value===select.value));}
function locations(){if(location){for(const o of select.options)if(o.value!=='all')o.hidden=o.dataset.location!==location.value;if(select.selectedOptions[0]?.hidden)select.value='all';}return refresh();}
async function refresh(){if(busy)return;generate.disabled=true;history.replaceChildren();catalog=[];status.textContent='Checking saved exports…';try{
 for(const option of choices())catalog.push(await request({device:Number(option.value),operation:'catalog'}));
 for(const entry of catalog){const section=document.createElement('section'),title=document.createElement('h2');title.textContent=entry.title;section.append(title);const current=(entry.current_published_playlists||[]).map(x=>'Playlist '+x.playlist_id+' · version '+x.published_version_id).join(' / ')||'No published playlist';const note=document.createElement('p');note.textContent='Status: '+entry.status+' · Current: '+current+' · Latest export: '+(entry.latest_export_id||'None')+' · Installed: '+(entry.installed_export_id||'Unknown');section.append(note);
 const table=document.createElement('table');table.className='wp-list-table widefat fixed striped';table.setAttribute('aria-label',entry.title+' export history');
 const header=document.createElement('thead'),headerRow=document.createElement('tr');for(const label of ['Generated','Published playlist version','Export ID','Drive','Size','Download']){const th=document.createElement('th');th.scope='col';th.textContent=label;headerRow.append(th);}header.append(headerRow);table.append(header);
 const tbody=document.createElement('tbody');
 for(const [i,row] of entry.history.entries()){const tr=document.createElement('tr');
 const versions=(row.published_playlists||[]).map(x=>'Playlist '+x.playlist_id+' · version '+x.published_version_id).join(' / ')||row.content_version.slice(0,12);
 for(const value of [new Date(row.created_at).toLocaleString(),versions+(i===0?' · Latest—recommended':''),row.id,row.folder,(row.bytes/1048576).toFixed(1)+' MB']){const td=document.createElement('td');td.textContent=value;tr.append(td);}
 const td=document.createElement('td'),a=document.createElement('a');const url=new URL(HIVEDelivery.url.replace('admin-ajax.php','admin-post.php'));url.search=new URLSearchParams({action:'hive_export_download',device:entry.device,export:row.id,_wpnonce:row.download_nonce});a.href=url;a.textContent='Download ZIP';a.setAttribute('aria-label','Download '+(i===0?'latest recommended export':'export from '+new Date(row.created_at).toLocaleString()));td.append(a);tr.append(td);tbody.append(tr);}
 if(!entry.history.length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=6;td.textContent='No completed export yet.';tr.append(td);tbody.append(tr);}table.append(tbody);section.append(table);
 history.append(section);}
 generate.disabled=!catalog.some(x=>x.needs_generation&&!x.error);status.textContent='Saved exports can be downloaded without generating again.';
 }catch(e){status.textContent=e.message;}}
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
generate.onclick=async()=>{if(busy)return;busy=true;generate.disabled=select.disabled=true;if(location)location.disabled=true;let error='';try{for(const option of choices())await publish(Number(option.value));}catch(e){error=e.message;}finally{busy=false;select.disabled=false;if(location)location.disabled=false;await refresh();if(error)status.textContent=error;}};
select.onchange=refresh;if(location)location.onchange=locations;locations();
})();
