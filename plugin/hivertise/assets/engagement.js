(()=>{
'use strict';
const root=document.querySelector('.hwads-engagement');if(!root)return;
root.addEventListener('click',event=>{
 const link=event.target.closest('[data-link-placement]');
 if(!link||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
 const target=document.getElementById(link.getAttribute('aria-controls'));
 if(!target||!root.contains(target))return;
 event.preventDefault();
 root.querySelectorAll('[data-link-details]').forEach(section=>section.hidden=section!==target);
 root.querySelectorAll('[data-link-placement]').forEach(control=>control.setAttribute('aria-expanded',String(control===link)));
 try{history.replaceState(null,'',link.href);}catch{}
 target.focus({preventScroll:true});
 target.scrollIntoView({block:'start'});
});
const form=root.querySelector('.hwads-engagement-filters');if(!form)return;
const optionsNode=form.querySelector('#hwads-engagement-filter-options');
if(optionsNode){
 let choices;try{choices=JSON.parse(optionsNode.textContent);}catch{}
 if(choices){
  const venue=form.querySelector('[name="venue"]'),location=form.querySelector('[name="location"]'),playlist=form.querySelector('[name="playlist"]'),placement=form.querySelector('[name="placement"]');
  const locations=new Map(choices.locations.map(r=>[String(r.id),r]));
  const locationMatches=id=>locations.has(String(id))&&(!Number(location.value)||String(id)===location.value)&&(!Number(venue.value)||String(locations.get(String(id)).parent_id)===venue.value);
  const fill=(select,records,all)=>{const old=select.value;select.replaceChildren(new Option(all,'0'));for(const record of records)select.add(new Option(record.title,String(record.id)));select.value=[...select.options].some(o=>o.value===old)?old:'0';};
  function refreshParents(changed){
   if(changed==='venue')fill(location,choices.locations.filter(r=>!Number(venue.value)||String(r.parent_id)===venue.value),'All accessible locations');
   if(changed!=='playlist')fill(playlist,choices.playlists.filter(r=>Object.keys(choices.playlist_locations[r.id]||{}).some(locationMatches)),'All accessible playlists');
   const old=placement.value,shown=new Set();placement.replaceChildren(new Option('All Placements','0'));
   for(const group of choices.playlists){if(Number(playlist.value)&&String(group.id)!==playlist.value)continue;const optgroup=document.createElement('optgroup');optgroup.label=group.title;
    for(const record of choices.placements){if(!Object.keys(choices.memberships[record.id]?.[group.id]||{}).some(locationMatches))continue;optgroup.append(new Option(record.title+' (#'+record.id+')',String(record.id)));shown.add(String(record.id));}
    if(optgroup.children.length)placement.append(optgroup);
   }
   if(!Number(venue.value)&&!Number(location.value)&&!Number(playlist.value))for(const record of choices.placements)if(!shown.has(String(record.id)))placement.add(new Option(record.title+' (#'+record.id+')',String(record.id)));
   placement.value=[...placement.options].some(o=>o.value===old)?old:'0';
  }
  venue.addEventListener('change',()=>refreshParents('venue'));location.addEventListener('change',()=>refreshParents('location'));playlist.addEventListener('change',()=>refreshParents('playlist'));
 }
}
const from=form.querySelector('[name="from"]'),to=form.querySelector('[name="to"]'),preset=form.querySelector('[data-engagement-preset]');
const parse=s=>new Date(s+'T12:00:00Z'),iso=d=>d.toISOString().slice(0,10),today=to.max,daysAgo=n=>iso(new Date(+parse(today)-(n-1)*86400000));
if(from.value===today&&to.value===today)preset.value='1';else if(from.value===daysAgo(30)&&to.value===today)preset.value='30';else if(from.value===daysAgo(7)&&to.value===today)preset.value='7';else if(from.value===today.slice(0,8)+'01'&&to.value===today)preset.value='month';
preset.addEventListener('change',()=>{if(preset.value==='custom')return;to.value=today;from.value=preset.value==='month'?today.slice(0,8)+'01':daysAgo(Number(preset.value));from.setCustomValidity('');});
[from,to].forEach(input=>input.addEventListener('input',()=>{preset.value='custom';from.setCustomValidity('');}));
form.addEventListener('invalid',event=>{const disclosure=event.target.closest('details');if(disclosure)disclosure.open=true;},true);
form.addEventListener('submit',event=>{if(from.value>to.value){event.preventDefault();from.setCustomValidity('The start date must be on or before the end date.');from.reportValidity();}});
const tabs=[...root.querySelectorAll('[data-engagement-tab]')],nav=root.querySelector('.hwads-engagement-tabs');if(nav&&tabs.length){
nav.setAttribute('role','tablist');
const activate=(tab,update=false)=>{const key=tab.dataset.engagementTab;tabs.forEach(t=>{const active=t===tab;t.classList.toggle('nav-tab-active',active);t.setAttribute('aria-selected',String(active));t.tabIndex=active?0:-1;});root.querySelectorAll('[data-engagement-panel]').forEach(p=>p.hidden=p.dataset.engagementPanel!==key);form.querySelector('[name="tab"]').value=key;if(key!=='visits'){root.querySelectorAll('[data-link-details]').forEach(section=>section.hidden=true);root.querySelectorAll('[data-link-placement]').forEach(b=>b.setAttribute('aria-expanded','false'));}if(update){const url=new URL(location.href);url.searchParams.set('tab',key);if(key!=='visits'){url.searchParams.delete('link_details');if(url.hash.startsWith('#hwads-links-'))url.hash='';}try{history.replaceState(null,'',url);}catch{}}};
tabs.forEach((tab,i)=>{tab.setAttribute('role','tab');tab.setAttribute('aria-controls','hwads-engagement-panel-'+tab.dataset.engagementTab);const panel=root.querySelector('#hwads-engagement-panel-'+tab.dataset.engagementTab);panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',tab.id);tab.addEventListener('click',e=>{if(e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;e.preventDefault();activate(tab,true);});tab.addEventListener('keydown',e=>{let next;if(e.key==='ArrowRight')next=(i+1)%tabs.length;else if(e.key==='ArrowLeft')next=(i+tabs.length-1)%tabs.length;else if(e.key==='Home')next=0;else if(e.key==='End')next=tabs.length-1;else return;e.preventDefault();activate(tabs[next],true);tabs[next].focus();});});activate(tabs.find(t=>t.classList.contains('nav-tab-active'))||tabs[0]);
}

const compare=form.querySelector('[name="compare"]'),compareMode=form.querySelector('[name="compare_mode"]'),compareBox=form.querySelector('[data-comparison-controls]'),compareFrom=form.querySelector('[name="compare_from"]'),compareTo=form.querySelector('[name="compare_to"]');
function refreshComparison(){if(!compare)return;const enabled=compare.checked,custom=compareMode.value==='custom';compareBox.hidden=!enabled;compareMode.disabled=!enabled;[compareFrom,compareTo].forEach(i=>{i.disabled=!enabled;i.readOnly=!custom;i.required=enabled&&custom;i.setCustomValidity('');});if(enabled&&!custom&&from.value&&to.value){const days=Math.round((parse(to.value)-parse(from.value))/86400000)+1;compareFrom.value=iso(new Date(+parse(from.value)-days*86400000));compareTo.value=iso(new Date(+parse(from.value)-86400000));}}
if(compare){compare.addEventListener('change',refreshComparison);compareMode.addEventListener('change',refreshComparison);preset.addEventListener('change',refreshComparison);[from,to].forEach(i=>i.addEventListener('input',refreshComparison));[compareFrom,compareTo].forEach(i=>i.addEventListener('input',()=>compareFrom.setCustomValidity('')));form.addEventListener('submit',e=>{if(compare.checked&&compareMode.value==='custom'&&compareFrom.value>compareTo.value){e.preventDefault();compareFrom.setCustomValidity('Comparison start must be on or before comparison end.');compareFrom.reportValidity();}});refreshComparison();}

const payloadNode=root.querySelector('#hwads-engagement-charts');if(!payloadNode)return;
let payload;try{payload=JSON.parse(payloadNode.textContent);}catch{return;}
const metricNames={qr:'QR arrivals',landing:'Landing-page loads',landing_link:'Website-button clicks',landing_clicks:'Landing-page link clicks',embed_impressions:'Embed impressions',embed_clicks:'Embedded-ad clicks',plays:'Plays',screen_minutes:'Screen-minutes'};
const number=(v,metric)=>new Intl.NumberFormat(undefined,{maximumFractionDigits:metric==='screen_minutes'?1:0}).format(v);
const ns='http://www.w3.org/2000/svg',svgNode=(name,attrs={},text)=>{const n=document.createElementNS(ns,name);Object.entries(attrs).forEach(([k,v])=>n.setAttribute(k,String(v)));if(text!==undefined)n.textContent=text;return n;};
const dateLabel=label=>{const parts=String(label).split('-');return parts.length===3?new Intl.DateTimeFormat(undefined,{month:'short',day:'numeric',timeZone:'UTC'}).format(parse(label)):String(label).padStart(2,'0')+':00';};
for(const widget of root.querySelectorAll('[data-engagement-chart]')){
 const bucket=widget.dataset.engagementChart,hourly=bucket==='hourly',select=widget.querySelector('[data-chart-select]'),host=widget.querySelector('[data-chart-canvas]'),summary=widget.querySelector('[data-chart-summary]'),head=widget.querySelector('[data-chart-head]'),body=widget.querySelector('[data-chart-rows]');
 widget.querySelector('.hwads-widget-exact').hidden=false;
 let previousWidth=0;
 function draw(){
  const metric=select.value,label=metricNames[metric],a=payload[bucket]||[],b=payload['comparison_'+bucket],comparing=Array.isArray(b),n=Math.max(a.length,b?.length||0),ready=payload.ready[['plays','screen_minutes'].includes(metric)?'screen':['embed_impressions','embed_clicks'].includes(metric)?'web':'visit'];
  host.replaceChildren();head.replaceChildren();body.replaceChildren();
  const tr=document.createElement('tr');for(const text of comparing?['Current '+(hourly?'hour':'date'),label,'Comparison '+(hourly?'hour':'date'),label]:[hourly?'Hour':'Date',label]){const th=document.createElement('th');th.scope='col';th.textContent=text;tr.append(th);}head.append(tr);
  for(let i=0;i<n;i++){const row=document.createElement('tr');for(const item of comparing?[a[i]?.label,a[i]?.[metric],b[i]?.label,b[i]?.[metric]]:[a[i]?.label,a[i]?.[metric]]){const td=document.createElement('td');const pos=row.children.length;td.textContent=item===undefined||!ready?'—':pos%2===0?(hourly?String(item).padStart(2,'0')+':00':String(item)):number(item,metric);row.append(td);}body.append(row);}
  const total=rows=>rows.reduce((sum,p)=>sum+Number(p[metric]||0),0),ta=total(a),tb=comparing?total(b):0;
  summary.textContent=ready?number(ta,metric)+' '+label.toLowerCase()+' in current period'+(comparing?' · '+number(tb,metric)+' in comparison period':'')+'.':label+' storage is unavailable.';
  if(!ready||(!ta&&!tb)){const empty=document.createElement('div');empty.className='hwads-widget-chart-empty';empty.textContent=ready?'No recorded '+label.toLowerCase()+' in '+(comparing?'either period.':'this range.'):label+' are unavailable, not zero.';host.append(empty);return;}
  const width=Math.max(240,Math.floor(host.clientWidth)),height=228,left=54,right=14,top=14,bottom=42,pw=width-left-right,ph=height-top-bottom;
  const highest=Math.max(...a.map(p=>p[metric]),...(b||[]).map(p=>p[metric]),1),power=10**Math.floor(Math.log10(highest)),ceiling=Math.ceil(highest/power)*power;
  const x=i=>left+(hourly?(i+.5)/24:n>1?i/(n-1):.5)*pw,y=v=>top+ph-(v/ceiling)*ph;
  const svg=svgNode('svg',{viewBox:'0 0 '+width+' '+height,role:'img','aria-label':label+' '+(hourly?'by hour of day':'over time')+(comparing?', current and comparison periods':'')});
  svg.append(svgNode('title',{},label+' '+(hourly?'by hour in '+payload.timezone:'over the selected dates')));
  for(let i=0;i<3;i++){const value=ceiling*i/2,yy=y(value);svg.append(svgNode('line',{x1:left,y1:yy,x2:width-right,y2:yy,stroke:'#e2e4e7','stroke-width':1}));svg.append(svgNode('text',{x:left-8,y:yy+4,'text-anchor':'end'},new Intl.NumberFormat(undefined,{notation:value>=10000?'compact':'standard',maximumFractionDigits:1}).format(value)));}
  const tickIndices=hourly?[0,6,12,18,23]:[...new Set([0,Math.round((n-1)/2),n-1])];
  for(const i of tickIndices){const text=hourly?String(i).padStart(2,'0')+':00':comparing?'Day '+(i+1):dateLabel(a[i]?.label||b?.[i]?.label);svg.append(svgNode('text',{x:x(i),y:height-18,'text-anchor':i===0?'start':i===n-1?'end':'middle'},text));}
  if(hourly){const slot=pw/24,barWidth=Math.max(2,Math.min(14,slot/(comparing?2.4:1.6)));for(let i=0;i<24;i++){for(const [rows,color,offset,name] of [[a,'#146353',comparing?-barWidth/2:0,'Current'],...(comparing?[[b,'#8c8f94',barWidth/2,'Comparison']]:[])]){const value=rows[i]?.[metric]||0,xx=left+slot*(i+.5)+offset-barWidth/2,bar=svgNode('rect',{x:xx,y:y(value),width:barWidth,height:Math.max(0,top+ph-y(value)),fill:color});bar.append(svgNode('title',{},name+' · '+String(i).padStart(2,'0')+':00–'+String(i).padStart(2,'0')+':59 · '+number(value,metric)+' '+label));svg.append(bar);}}}
  else{
   const points=a.map((p,i)=>x(i).toFixed(1)+','+y(p[metric]).toFixed(1));if(points.length){svg.append(svgNode('path',{d:'M'+x(0)+','+(top+ph)+' L'+points.join(' L')+' L'+x(a.length-1)+','+(top+ph)+' Z',fill:'#146353','fill-opacity':.09,stroke:'none'}));}
   for(const [rows,color,dash,name] of [[a,'#146353','','Current'],...(comparing?[[b,'#646970','5 4','Comparison']]:[])]){const path=svgNode('polyline',{points:rows.map((p,i)=>x(i).toFixed(1)+','+y(p[metric]).toFixed(1)).join(' '),fill:'none',stroke:color,'stroke-width':2.3});if(dash)path.setAttribute('stroke-dasharray',dash);svg.append(path);rows.forEach((p,i)=>{svg.append(svgNode('circle',{cx:x(i),cy:y(p[metric]),r:2.5,fill:color}));const hit=svgNode('circle',{cx:x(i),cy:y(p[metric]),r:7,fill:'transparent'});hit.append(svgNode('title',{},name+' · '+p.label+' · '+number(p[metric],metric)+' '+label));svg.append(hit);});}
  }
  host.append(svg);const legend=document.createElement('div');legend.className='hwads-widget-chart-legend';for(const name of comparing?['Current period','Comparison period']:['Current period']){const span=document.createElement('span');if(name.startsWith('Comparison'))span.className='comparison';span.append(document.createElement('i'),document.createTextNode(name));legend.append(span);}host.append(legend);
 }
 select.addEventListener('change',draw);draw();if(globalThis.ResizeObserver)new ResizeObserver(()=>{const width=host.clientWidth;if(width!==previousWidth){previousWidth=width;draw();}}).observe(host);
}
})();
