import fs from 'node:fs';import vm from 'node:vm';import assert from 'node:assert/strict';
const source=fs.readFileSync(new URL('../plugin/hivertise/assets/pending-records.js',import.meta.url),'utf8');
function scenario({marker=true,hidden=false,confirm=false,expired=false}={}){
 const timers=[];let reloaded=0;const document={visibilityState:hidden?'hidden':'visible',querySelector:q=>q==='[data-hwads-pending-until]'?(marker?{dataset:{hwadsPendingUntil:expired?'1':'100'}}:null):(confirm?{}:null)};
 vm.runInNewContext(source,{document,Date:{now:()=>50000},Number,setTimeout:(fn,ms)=>timers.push([fn,ms]),location:{reload:()=>reloaded++}});
 if(timers.length)timers.shift()[0]();return {reloaded,timers};
}
assert.equal(scenario().reloaded,1);assert.equal(scenario({marker:false}).reloaded,0);assert.equal(scenario({expired:true}).timers.length,0);
assert.equal(scenario({hidden:true}).reloaded,0);assert.equal(scenario({confirm:true}).reloaded,0);
console.log('PASS pending-only bounded refresh; hidden tabs and purge confirmations preserved');
