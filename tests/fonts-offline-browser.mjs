import fs from 'node:fs';import os from 'node:os';import path from 'node:path';import assert from 'node:assert/strict';import {spawn} from 'node:child_process';import {once} from 'node:events';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9447',root=fs.mkdtempSync(path.join(os.tmpdir(),'hivertise-font-offline-'));let server;const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const wp=await browser.newPage();await wp.goto(base+'/wp-admin/');const state=await(await wp.request.get(base+'/test-font.php')).json();await wp.goto(base+'/wp-admin/post.php?post='+state.pid+'&action=edit');const imageURL=await wp.locator('.hwads-frame>img').getAttribute('src');
 const item=state.fixture.snapshot,asset=item.overlays[0].font_asset;
 for(const name of ['media','config','placeholders'])fs.mkdirSync(path.join(root,name));
 fs.writeFileSync(path.join(root,'media/test.png'),await(await wp.request.get(imageURL)).body());fs.writeFileSync(path.join(root,'media/font.woff2'),await(await wp.request.get(asset.url)).body());
 const row={file:'test.png',type:'image',duration:100,placement_id:1,version_id:1,width:1920,height:1080,overlays:[{...item.overlays[0],font_asset:{...asset,file:'font.woff2'}}]};fs.writeFileSync(path.join(root,'config/playlist.json'),JSON.stringify({primary:[row],house:[]}));
 const script="import sys,json\nfrom pathlib import Path\nsys.path.insert(0,sys.argv[1])\nfrom hwads_browser import LocalServer\ns=LocalServer(Path(sys.argv[2]),Path(sys.argv[1])/'browser')\nprint(json.dumps({'port':s.server_port,'token':s.token}),flush=True)\ns.serve_forever()";
 server=spawn('python3',['-u','-c',script,path.resolve('player'),root]);let stderr='';server.stderr.on('data',d=>stderr+=d);
 const host=await Promise.race([once(server.stdout,'data').then(([d])=>JSON.parse(String(d))),once(server,'exit').then(()=>{throw Error(stderr)}),new Promise((_,reject)=>setTimeout(()=>reject(Error('Local server timeout')),10000))]);
 const url='http://127.0.0.1:'+host.port+'/'+host.token+'/',p=await browser.newPage(),errors=[],external=[];p.on('pageerror',e=>errors.push(e.message));await p.route('**/*',route=>{if(!route.request().url().startsWith('http://127.0.0.1:'+host.port+'/')){external.push(route.request().url());return route.abort()}return route.continue()});
 await p.goto(url);await p.locator('.hwads-text').waitFor({state:'visible'});await p.waitForFunction(()=>{const e=document.querySelector('.hwads-text');return e&&document.fonts.check('20px '+getComputedStyle(e).fontFamily)});
 assert.match(await p.locator('.hwads-text').evaluate(e=>getComputedStyle(e).fontFamily),/HivertiseFont/);assert.deepEqual(external,[]);assert.deepEqual(errors,[]);console.log('PASS actual offline Box server/player/font rendering with external requests blocked');
} finally {if(server){server.kill();await once(server,'exit').catch(()=>{})}await browser.close();fs.rmSync(root,{recursive:true,force:true})}
