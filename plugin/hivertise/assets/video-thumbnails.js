/* Saved per-ad thumbnail frames; shared by HWADS lists and template pickers. */
(()=>{'use strict';
const pending=[],seen=new WeakSet();let active=0;
function drain(){while(active<2&&pending.length){const host=pending.shift();if(!host.isConnected)continue;active++;draw(host).finally(()=>{active--;drain();});}}
function draw(host){return new Promise(resolve=>{
 const v=document.createElement('video');v.muted=true;v.playsInline=true;v.preload='metadata';let done=false;
 const finish=()=>{if(done)return;done=true;clearTimeout(timer);v.removeAttribute('src');v.load();resolve();};
 const timer=setTimeout(finish,12000);
 v.addEventListener('error',finish,{once:true});
 v.addEventListener('loadedmetadata',()=>{const t=Math.max(0,Math.min(Number(host.dataset.thumbnailTime)||0,Math.max(0,v.duration-.05)));v.currentTime=t;if(t===0&&v.readyState>=2)capture();},{once:true});
 function capture(){if(done)return;try{const canvas=document.createElement('canvas');canvas.width=240;canvas.height=Math.max(1,Math.round(240*(v.videoHeight||9)/(v.videoWidth||16)));canvas.getContext('2d').drawImage(v,0,0,canvas.width,canvas.height);const img=document.createElement('img');img.alt=host.dataset.thumbnailAlt||'';img.src=canvas.toDataURL('image/jpeg',.8);img.style.cssText='width:100%;height:100%;object-fit:contain;display:block';host.replaceChildren(img);}catch{}finish();}
 v.addEventListener('seeked',capture,{once:true});v.addEventListener('loadeddata',()=>{if(v.currentTime===0&&!v.seeking)capture();},{once:true});
 v.src=host.dataset.videoThumbnail;
 });}
const observer=new IntersectionObserver(entries=>{for(const e of entries){if(e.isIntersecting){observer.unobserve(e.target);pending.push(e.target);drain();}}},{rootMargin:'100px'});
function scan(root=document){for(const host of root.querySelectorAll('[data-video-thumbnail]')){if(seen.has(host)||host.tagName==='OPTION'||!host.dataset.videoThumbnail)continue;seen.add(host);observer.observe(host);}}
window.HWADSVideoThumbnails={scan};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>scan());else scan();
new MutationObserver(()=>scan()).observe(document.documentElement,{childList:true,subtree:true});
})();
