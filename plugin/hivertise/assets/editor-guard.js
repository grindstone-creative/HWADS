(()=>{'use strict';
const form=document.getElementById('post'),config=window.HWADSGuard;if(!form||!config)return;
const ignore=name=>/nonce|password|secret|token|rotate_key|device_key/i.test(name)||['hwads_revision','hwads_content_revision','revision','action','save','publish','delete','hwads_publish','hwads_copy','post_status','original_post_status','post_ID','post_type','user_ID','_wp_http_referer'].includes(name);
const get=name=>Array.from(form.elements).find(x=>x.name===name);
// Save the independent ad-text editor even when another builder handles the main post body.
function syncLandingText(data){const field=get('hwads[landing_text]'),editor=window.tinymce?.get('hwads_landing_text');if(!field||field.disabled||!editor||editor.isHidden?.())return;editor.save();if(data)data.set(field.name,field.value);}
form.addEventListener('submit',()=>syncLandingText(),true);
form.addEventListener('formdata',event=>syncLandingText(event.formData));
function flatten(obj,prefix='',out={}){for(const [key,value] of Object.entries(obj||{})){const name=prefix?`${prefix}[${key}]`:key;if(Array.isArray(value)&&value.every(x=>typeof x!=='object'))out[name+'[]']=value.map(String);else if(value&&typeof value==='object')flatten(value,name,out);else out[name]=[String(value??'')];}return out;}
const recovery=config.recovery?.fields;
if(recovery){
 const values=flatten(recovery);
 for(const field of form.elements){if(!field.name||ignore(field.name)||['file','submit','button'].includes(field.type))continue;const saved=values[field.name];if(['checkbox','radio'].includes(field.type))field.checked=!!saved?.includes(field.value);else if(saved){if(field.multiple)for(const option of field.options)option.selected=saved.includes(option.value);else field.value=saved[0];}}
 const editor=document.getElementById('hpads-playlist');if(editor&&recovery.items)editor.dataset.items=recovery.items;
 const restoreEditor=editor=>{const field=get(editor.id==='content'?'content':editor.getElement()?.name);if(field)editor.setContent(field.value);};
 if(window.tinymce){for(const editor of Object.values(tinymce.editors||{}))if(editor.initialized)restoreEditor(editor);tinymce.on('AddEditor',event=>event.editor.on('init',()=>restoreEditor(event.editor)));}
 form.dispatchEvent(new CustomEvent('hwads:recovery-restored'));
}
function show(message,field){
 let notice=document.getElementById('hwads-editor-validation');if(!notice){notice=document.createElement('div');notice.id='hwads-editor-validation';notice.className='notice notice-error';notice.setAttribute('role','alert');form.prepend(notice);}notice.textContent=message+' Your entries are still on this page.';
 form.querySelectorAll('[aria-invalid="true"]').forEach(x=>x.removeAttribute('aria-invalid'));
 if(field){field.closest('.postbox')?.classList.remove('closed');field.setAttribute('aria-invalid','true');if(field.type!=='hidden'){field.focus();field.scrollIntoView({block:'center'});}else notice.scrollIntoView({block:'center'});}
}
form.addEventListener('submit',event=>{
 const errors=[],require=(name,message,valid=value=>!!value.trim()&&value!=='0')=>{const field=get(name);if(field&&!valid(field.value||''))errors.push([message,field]);};
 require('post_title','Enter a name.');
 if(['hpads_playlist','hpads_device','hpads_location'].includes(config.postType))require('parent_id',config.postType==='hpads_location'?'Choose a venue company.':'Choose a location. If none are available, create a location under the venue company first.');
 if(['hpads_placement','hpads_template'].includes(config.postType)){
  require('hwads[owner]','Choose an owner.',value=>/^(company|advertiser):[1-9][0-9]*$/.test(value));
  require('hwads[attachment_id]','Choose or upload the ad media.');
  if(config.postType==='hpads_placement'&&!get('hwads[slot_library]'))require('hwads[rotation_id]','Choose a playlist.');
 }
 for(const box of form.querySelectorAll('.hwads-branding')){const mode=box.querySelector('select'),id=box.querySelector('input');if(mode?.value==='custom'&&!Number(id?.value))errors.push(['Choose an image for custom branding.',mode]);}
 const cap=get('active_limit');if(cap&&(!Number.isInteger(Number(cap.value))||Number(cap.value)<1||Number(cap.value)>100))errors.push(['Maximum active placements must be 1–100.',cap]);
 for(const name of ['duration','hwads[duration]']){const field=get(name);if(field?.value&&(!Number.isInteger(Number(field.value))||Number(field.value)<1||Number(field.value)>3600))errors.push(['Duration must be 1–3600 seconds, or blank for an inherited duration.',field]);}
 const start=get('hwads[start]'),end=get('hwads[end]');if(start?.value&&end?.value&&start.value>=end.value)errors.push(['The end date must be after the start date.',end]);
 const invalid=Array.from(form.elements).find(x=>!x.disabled&&x.willValidate&&!x.checkValidity());if(invalid)errors.push([invalid.validationMessage,invalid]);
 if(errors.length){event.preventDefault();event.stopImmediatePropagation();show(errors.map(x=>x[0]).join(' '),errors[0][1]);}
},true);
// Guard builder navigation without replacing WordPress or Divi save handlers.
if(['hpads_placement','hpads_template'].includes(config.postType)){
 let changed=false;
 form.addEventListener('input',()=>{changed=true;});
 form.addEventListener('change',()=>{changed=true;});
 const watchEditor=editor=>editor.on('change input undo redo',()=>{changed=true;});
 if(window.tinymce){for(const editor of Object.values(tinymce.editors||{}))watchEditor(editor);tinymce.on('AddEditor',event=>watchEditor(event.editor));}
 function unsaved(){return changed||Object.values(window.tinymce?.editors||{}).some(editor=>editor.isDirty?.())||!!window.wp?.autosave?.server?.postChanged?.();}
 let dialog,returnFocus;
 function promptSave(target){
  returnFocus=target;
  if(!dialog){
   dialog=document.createElement('dialog');dialog.id='hwads-builder-save-prompt';dialog.setAttribute('aria-labelledby','hwads-builder-save-title');
   const heading=document.createElement('h2');heading.id='hwads-builder-save-title';heading.textContent='Save before opening Divi Builder';
   const text=document.createElement('p');text.textContent='You have unsaved changes. Save them here, then open Divi Builder after the page reloads.';
   const save=document.createElement('button');save.type='button';save.className='button button-primary';save.textContent='Save changes';
   const cancel=document.createElement('button');cancel.type='button';cancel.className='button';cancel.textContent='Return to editor';
   save.addEventListener('click',()=>{dialog.close();window.tinymce?.triggerSave();const submit=document.getElementById('publish');if(submit&&!submit.disabled)form.requestSubmit(submit);});
   cancel.addEventListener('click',()=>dialog.close());dialog.addEventListener('close',()=>returnFocus?.focus());
   dialog.append(heading,text,save,document.createTextNode(' '),cancel);document.body.append(dialog);
  }
  dialog.showModal();
 }
 window.addEventListener('click',event=>{
  const target=event.target.closest?.('[data-hwads-builder-launch],a[href*="et_fb="],a[href*="et_bfb="],#et_pb_fb_cta,.et_pb_launch_builder');
  if(!target||!unsaved())return;
  event.preventDefault();event.stopImmediatePropagation();promptSave(target);
 },true);
}
})();
