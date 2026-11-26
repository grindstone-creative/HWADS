/* Capture the composed ad, excluding editor handles. Save through the native post form. */
(()=>{'use strict';
const form=document.getElementById('post'),mount=document.querySelector('#hwads-workspace-mount[data-single]');if(!form||!mount)return;
const field=document.createElement('input');field.type='hidden';field.name='hwads_featured_image';form.append(field);
let resuming=false,busy=false;
const wait=(target,event,ready)=>new Promise((resolve,reject)=>{if(ready())return resolve();const done=()=>{clearTimeout(timer);target.removeEventListener(event,ok);target.removeEventListener('error',fail);},ok=()=>{done();resolve();},fail=()=>{done();reject(Error('Ad media could not load.'));},timer=setTimeout(()=>{done();reject(Error('Ad media took too long to load.'));},12000);target.addEventListener(event,ok,{once:true});target.addEventListener('error',fail,{once:true});});
async function image(url){const img=new Image();img.src=url;await wait(img,'load',()=>img.complete&&img.naturalWidth>0);return img;}
async function dataURL(url){const response=await fetch(url,{credentials:'same-origin'});if(!response.ok)throw Error('An overlay image could not load.');const blob=await response.blob();return new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=reject;reader.readAsDataURL(blob);});}
async function capture(){
 const host=mount.querySelector('.hwads-frame'),media=host?.querySelector(':scope > img,:scope > video'),row=document.querySelector('#hpads-playlist .hpads-item');if(!host||!media)throw Error('Wait for the ad preview to load before saving.');
 if(media.tagName==='VIDEO'){
  media.pause();await wait(media,'loadeddata',()=>media.readyState>=2);
  const time=Math.max(0,Math.min(Number(row?.dataset.thumbnailTime??1)||0,Math.max(0,media.duration-.05)));
  if(Math.abs(media.currentTime-time)>.025){media.currentTime=time;await wait(media,'seeked',()=>!media.seeking&&Math.abs(media.currentTime-time)<.05);}
 }else await wait(media,'load',()=>media.complete&&media.naturalWidth>0);
 await window.HWADSOverlays?.ready(host);await document.fonts?.ready;
 const rect=host.getBoundingClientRect();if(!rect.width||!rect.height)throw Error('The ad preview must be visible to generate its featured image.');
 const info=JSON.parse(row?.dataset.card||mount.dataset.card||'{}'),ratio=rect.width/rect.height,w=Math.min(1920,Math.max(1,Number(info.width)||1920)),h=Math.max(1,Math.round(w/ratio));
 const output=document.createElement('canvas');output.width=Math.round(w);output.height=h;if(h>1920){output.width=Math.round(w*1920/h);output.height=1920;}
 const context=output.getContext('2d');context.fillStyle='#f0f0f1';context.fillRect(0,0,output.width,output.height);
 const mw=media.videoWidth||media.naturalWidth,mh=media.videoHeight||media.naturalHeight;if(!mw||!mh)throw Error('The selected media has no readable frame.');const scale=Math.min(output.width/mw,output.height/mh),dw=mw*scale,dh=mh*scale;context.drawImage(media,(output.width-dw)/2,(output.height-dh)/2,dw,dh);
 const original=host.querySelector('.hwads-overlays');
 if(original){
  const clone=original.cloneNode(true),sources=[original,...original.querySelectorAll('*')],copies=[clone,...clone.querySelectorAll('*')];
  for(let i=0;i<sources.length;i++){
   const source=sources[i],copy=copies[i],style=getComputedStyle(source);copy.removeAttribute('id');copy.removeAttribute('tabindex');copy.removeAttribute('role');copy.classList.remove('selected');
   copy.style.cssText=Array.from(style).map(key=>`${key}:${style.getPropertyValue(key)};`).join('');copy.style.outline='none';copy.style.animation='none';copy.style.transition='none';
   if(source.tagName==='IMG')copy.setAttribute('src',await dataURL(source.currentSrc||source.src));
  }
  clone.querySelectorAll('.hwads-resize').forEach(node=>node.remove());clone.style.width=rect.width+'px';clone.style.height=rect.height+'px';clone.style.position='relative';clone.style.inset='auto';
  const markup=new XMLSerializer().serializeToString(clone),svg=`<svg xmlns="http://www.w3.org/2000/svg" width="${output.width}" height="${output.height}" viewBox="0 0 ${rect.width} ${rect.height}"><foreignObject width="100%" height="100%">${markup}</foreignObject></svg>`;
  const overlay=await image('data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg));context.drawImage(overlay,0,0,output.width,output.height);
 }
 return output.toDataURL('image/png');
}
window.HWADSFeaturedImage={capture};
form.addEventListener('submit',async event=>{
 if(resuming||event.defaultPrevented||document.getElementById('wp-preview')?.value==='dopreview')return;
 event.preventDefault();event.stopImmediatePropagation();if(busy)return;busy=true;
 const status=mount.querySelector('.hwads-workspace-status'),submitter=event.submitter;
 try{
  if(status)status.textContent='Generating featured image…';field.value=await capture();
  if(status)status.textContent='Featured image ready. Saving…';resuming=true;
  await new Promise(resolve=>setTimeout(resolve,0));
  try{form.requestSubmit(submitter||undefined);}finally{resuming=false;}
 }catch(error){field.value='';if(status){status.setAttribute('role','alert');status.textContent='Could not generate the featured image: '+error.message+' Your edits remain here; resolve the media issue and save again.';status.scrollIntoView({block:'nearest'});}}
 finally{busy=false;}
},true);
})();
