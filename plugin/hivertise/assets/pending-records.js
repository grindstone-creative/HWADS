/* Read-only refresh of the dedicated results page; never resubmits its check/purge forms. */
(()=>{'use strict';
 const marker=document.querySelector('[data-hwads-pending-until]');if(!marker)return;
 const until=Number(marker.dataset.hwadsPendingUntil)*1000;
 if(!Number.isFinite(until))return;
 function check(){
  if(Date.now()>=until)return;
  // Do not disrupt a hidden tab or a user reviewing a destructive-action confirmation.
  if(document.visibilityState==='visible'&&!document.querySelector('input[name="confirm_purge"]:checked')){
   location.reload();return;
  }
  setTimeout(check,10000);
 }
 if(Date.now()<until)setTimeout(check,10000);
})();
