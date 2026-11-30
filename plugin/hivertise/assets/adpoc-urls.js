(() => {'use strict';
 const alias=value=>value.replace(/^(?:hwads|hpads)(?=[_-])/,'adpoc');
 // GET forms must emit the public aliases for internal WordPress registrations.
 for(const form of document.querySelectorAll('form'))if((form.method||'get').toLowerCase()==='get')for(const name of ['page','post_type','type']){const input=form.querySelector('[name="'+name+'"]');if(input)input.value=alias(input.value);}
 const hash=decodeURIComponent(location.hash.slice(1));if(hash.startsWith('adpoc'))for(const prefix of ['hwads','hpads']){const target=document.getElementById(hash.replace(/^adpoc/,prefix));if(target){target.scrollIntoView();break;}}
})();
