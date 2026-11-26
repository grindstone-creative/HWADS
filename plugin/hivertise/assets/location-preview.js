(()=>{'use strict';
function apply(select){const frame=select.closest('.hwads-playlist-compilation')?.querySelector('iframe'),option=select.selectedOptions[0];if(!frame||!option)return;if(frame.getAttribute('src')!==option.value)frame.src=option.value;frame.style.aspectRatio=option.dataset.ratio;frame.style.maxHeight=option.dataset.ratio==='9/16'?'65vh':'';frame.style.width=option.dataset.ratio==='9/16'?'auto':'100%';frame.style.maxWidth='100%';}
document.querySelectorAll('.hwads-location-preview-source').forEach(apply);
document.addEventListener('change',async event=>{
 const select=event.target;if(!select.matches('.hwads-location-preview-source'))return;
 apply(select);const box=select.closest('.hwads-playlist-compilation'),status=box.querySelector('.hwads-location-preview-status'),config=window.HWADSLocationPreview;if(!config)return;
 select.disabled=true;if(status)status.textContent='Saving preview choice…';
 try{
  const response=await fetch(config.ajaxUrl,{method:'POST',credentials:'same-origin',keepalive:true,body:new URLSearchParams({action:'hwads_preview_source',nonce:config.nonce,location_id:box.dataset.location,source:select.selectedOptions[0].dataset.source})});
  const result=await response.json();if(!response.ok||!result.success)throw Error(result.data?.message||'Preview choice could not be saved.');
  if(status)status.textContent='Preview choice saved for your account.';
 }catch(error){if(status)status.textContent='Preview changed, but the choice was not saved. '+error.message;}
 finally{select.disabled=false;}
});})();
