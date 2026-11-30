/* New action ID per actual activation; retrying that resulting URL keeps the same event identity. */
(()=>{'use strict';
function prepare(event){
 if(event.type==='auxclick'&&event.button!==1)return;
 const link=event.target.closest?.('a[href]');if(!link||!globalThis.crypto?.randomUUID)return;
 let url;try{url=new URL(link.href,location.href);}catch{return;}
 if(url.origin!==location.origin||!(url.searchParams.get('adpoc_embed_click')==='1'||url.searchParams.get('adpoc_visit')==='landing_link'||url.searchParams.has('adpoc_landing_click')))return;
 url.searchParams.set('adpoc_event_id',crypto.randomUUID());link.href=url.href;
}
document.addEventListener('contextmenu',prepare,true);document.addEventListener('click',prepare,true);document.addEventListener('auxclick',prepare,true);
})();
