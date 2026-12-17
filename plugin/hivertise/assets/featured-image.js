/* Capture the composed ad, excluding editor handles. Save through the native post form. */
(()=>{'use strict';
const form=document.getElementById('post'),mount=document.querySelector('#hwads-workspace-mount[data-single]');if(!form||!mount)return;
const field=document.createElement('input');field.type='hidden';field.name='hwads_featured_image';form.append(field);
let resuming=false,busy=false;
const wait=(target,event,ready)=>new Promise((resolve,reject)=>{if(ready())return resolve();const done=()=>{clearTimeout(timer);target.removeEventListener(event,ok);target.removeEventListener('error',fail);},ok=()=>{done();resolve();},fail=()=>{done();reject(Error('Ad media could not load.'));},timer=setTimeout(()=>{done();reject(Error('Ad media took too long to load.'));},12000);target.addEventListener(event,ok,{once:true});target.addEventListener('error',fail,{once:true});});
async function image(url){const img=new Image();img.src=url;await wait(img,'load',()=>img.complete&&img.naturalWidth>0);return img;}
async function dataURL(url){const response=await fetch(url,{credentials:'same-origin'});if(!response.ok)throw Error('An overlay image could not load.');const blob=await response.blob();return new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=reject;reader.readAsDataURL(blob);});}
function infoThumbnail(){try{return JSON.parse(mount.dataset.card||'{}').video_thumbnail_url||''}catch{return ''}}
async function capture(){
 const host=mount.querySelector('.hwads-frame'),media=host?.querySelector(':scope > img,:scope > video'),row=document.querySelector('#hpads-playlist .hpads-item');if(!host||!media)throw Error('Wait for the ad preview to load before saving.');
 const uploaded=row&&'videoThumbnailUrl' in row.dataset?row.dataset.videoThumbnailUrl:infoThumbnail();
 let sourceMedia=uploaded&&media.tagName==='VIDEO'?await image(uploaded):media;
 if(media.tagName==='VIDEO'&&!uploaded){
  media.pause();await wait(media,'loadeddata',()=>media.readyState>=2);
  const time=Math.max(0,Math.min(Number(row?.dataset.thumbnailTime??1)||0,Math.max(0,media.duration-.05)));
  if(Math.abs(media.currentTime-time)>.025){media.currentTime=time;await wait(media,'seeked',()=>!media.seeking&&Math.abs(media.currentTime-time)<.05);}
 }else if(sourceMedia===media)await wait(media,'load',()=>media.complete&&media.naturalWidth>0);
 await window.HWADSOverlays?.ready(host);await document.fonts?.ready;
 const rect=host.getBoundingClientRect();if(!rect.width||!rect.height)throw Error('The ad preview must be visible to generate its featured image.');
 const info=JSON.parse(row?.dataset.card||mount.dataset.card||'{}'),ratio=rect.width/rect.height,maxWidth=Math.min(1920,Math.max(1,Number(info.width)||1920)),maxHeight=maxWidth/ratio,dimensionScale=Math.min(1,1920/maxWidth,1920/maxHeight,Math.sqrt(2073600/(maxWidth*maxHeight)));
 const output=document.createElement('canvas');output.width=Math.max(1,Math.floor(maxWidth*dimensionScale));output.height=Math.max(1,Math.floor(maxHeight*dimensionScale));
 const context=output.getContext('2d');context.fillStyle=info.imageSizing?'#000':'#f0f0f1';context.fillRect(0,0,output.width,output.height);
 const mw=sourceMedia.videoWidth||sourceMedia.naturalWidth,mh=sourceMedia.videoHeight||sourceMedia.naturalHeight;if(!mw||!mh)throw Error('The selected media has no readable frame.');const ratios=[output.width/mw,output.height/mh];
 const referenceWidth=Number(info.width)||output.width;
 const scale=info.imageSizing==='none'?output.width/referenceWidth:info.imageSizing==='fill'?Math.max(...ratios):Math.min(...ratios);
 const dw=mw*scale,dh=mh*scale;context.drawImage(sourceMedia,(output.width-dw)/2,(output.height-dh)/2,dw,dh);
 const original=host.querySelector('.hwads-overlays');
 if(original){
  const clone=original.cloneNode(true),sources=[original,...original.querySelectorAll('*')],copies=[clone,...clone.querySelectorAll('*')];
  for(let i=0;i<sources.length;i++){
   const source=sources[i],copy=copies[i],style=getComputedStyle(source);copy.removeAttribute('id');copy.removeAttribute('tabindex');copy.removeAttribute('role');copy.classList.remove('selected');
   copy.style.cssText=Array.from(style).map(key=>`${key}:${style.getPropertyValue(key)};`).join('');copy.style.outline='none';copy.style.animation='none';copy.style.transition='none';
   if(source.tagName==='IMG')copy.setAttribute('src',await dataURL(source.currentSrc||source.src));
  }
  clone.querySelectorAll('.hwads-resize, [aria-label="Unpublished QR positioning marker"]').forEach(node=>node.remove());HWADSOverlays.fontCSS(original,clone);clone.style.width=rect.width+'px';clone.style.height=rect.height+'px';clone.style.position='relative';clone.style.inset='auto';
  const markup=new XMLSerializer().serializeToString(clone),svg=`<svg xmlns="http://www.w3.org/2000/svg" width="${output.width}" height="${output.height}" viewBox="0 0 ${rect.width} ${rect.height}"><foreignObject width="100%" height="100%">${markup}</foreignObject></svg>`;
  const overlay=await image('data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg));context.drawImage(overlay,0,0,output.width,output.height);
 }
 // JPEG keeps the hidden form payload comfortably below common request-size limits.
 return output.toDataURL('image/jpeg',.88);
}
window.HWADSFeaturedImage={capture};
form.addEventListener('submit',async event=>{
 if(document.getElementById('hwads-featured-auto')&&!document.getElementById('hwads-featured-auto').checked)return;
 if(resuming||event.defaultPrevented||document.getElementById('wp-preview')?.value==='dopreview')return;
 event.preventDefault();event.stopImmediatePropagation();if(busy)return;busy=true;
 const status=mount.querySelector('.hwads-workspace-status'),submitter=event.submitter;
 try{
  if(status)status.textContent='Generating featured image…';field.value=await Promise.race([capture(),new Promise((_,reject)=>setTimeout(()=>reject(Error('Preview generation timed out.')),20000))]);
  if(status)status.textContent='Featured image ready. Saving…';resuming=true;
  await new Promise(resolve=>setTimeout(resolve,0));
  try{form.requestSubmit(submitter||undefined);}finally{resuming=false;}
 }catch(error){field.value='';const warning=document.createElement('input');warning.type='hidden';warning.name='hwads_featured_warning';warning.value='Featured image could not refresh: '+error.message;form.append(warning);if(status)status.textContent='Saving ad; retaining previous featured image.';resuming=true;try{form.requestSubmit(submitter||undefined);}finally{resuming=false;}}
 finally{busy=false;}
},true);

async function refreshPublishedQR(config) {
 const enabled=()=>document.getElementById('hwads-featured-auto')?.checked;
 const panel=document.querySelector('#postimagediv .inside');
 if(!enabled()||!panel)return;
 try{
  const image=await HivertiseFeaturedRender.capture(config.item,'image/jpeg');
  if(!enabled()||busy)return;
  const body=new FormData();
  for(const [key,value] of Object.entries({action:'hivertise_refresh_featured_qr',post_id:config.pid,revision:config.revision,nonce:config.nonce,image}))body.set(key,value);
  const response=await fetch(config.url,{method:'POST',body,credentials:'same-origin',signal:AbortSignal.timeout(30000)});
  const result=await response.json();
  if(!response.ok||!result.success)throw Error(result.data?.message||'The featured image could not refresh.');
  if(enabled()&&!busy)panel.innerHTML=result.data.html;
 }catch(error){
  const status=mount.querySelector('.hwads-workspace-status');
  if(status&&!status.textContent)status.textContent=error.message;
 }
}
if(window.HivertiseFeaturedQR)refreshPublishedQR(window.HivertiseFeaturedQR);
})();
