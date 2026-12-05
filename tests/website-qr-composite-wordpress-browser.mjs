import assert from 'node:assert/strict';
import {runCLI} from '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
import {resolve} from 'node:path';

const root=resolve('.');
const blueprint={steps:[{step:'activatePlugin',pluginPath:'hivertise/hpads.php'}]};
const server=await runCLI({command:'server',php:'8.3',wp:'7.1.5',port:9506,skipBrowser:true,login:true,workers:4,mount:[{hostPath:root+'/plugin/hivertise',vfsPath:'/wordpress/wp-content/plugins/hivertise'}],blueprint});
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
let exitCode=0;
try{
 await server.playground.writeFile('/wordpress/website-qr-regression.php',`<?php
require '/wordpress/wp-load.php';
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="1920" height="1080"><rect width="1920" height="1080" fill="#4f9dff"/></svg>';
$item=['id'=>7,'title'=>'Website QR regression','url'=>'data:image/svg+xml;charset=utf-8,'.rawurlencode($svg),'video'=>false,'width'=>1920,'height'=>1080,'qr_enabled'=>true,'qr_url'=>'https://example.test/tracked','qr_layout'=>['size'=>20,'x'=>75,'y'=>60,'background'=>'#ffffff','foreground'=>'#000000'],'overlays'=>[],'href'=>'#'];
HPADS_Website_Playlists::document(['preview'=>true,'now'=>time()*1000,'groups'=>[['id'=>1,'name'=>'Test','weight'=>1,'items'=>[$item]]],'fallback'=>[],'display'=>['mode'=>'single','loop'=>true,'desktop'=>1,'tablet'=>1,'mobile'=>1,'gap'=>0,'padding'=>0,'transition'=>0,'arrows'=>false,'dots'=>false,'autoplay'=>false,'seconds'=>10,'mobile_seconds'=>10,'swipe'=>false]]);
`);
 const page=await browser.newPage({viewport:{width:960,height:540}});
 await page.goto('http://127.0.0.1:9506/website-qr-regression.php');
 const image=page.locator('.hive-art>img');
 await page.waitForFunction(()=>{const image=document.querySelector('.hive-art>img');return image?.src.startsWith('blob:')&&image.complete&&image.naturalWidth>0;});
 assert.equal(await page.locator('.hwads-qr').count(),0,'QR is part of the copied image, not a separate visible layer');
 const rendered=await image.evaluate(async img=>{const response=await fetch(img.src),blob=await response.blob(),bitmap=await createImageBitmap(blob),canvas=document.createElement('canvas');canvas.width=bitmap.width;canvas.height=bitmap.height;const context=canvas.getContext('2d');context.drawImage(bitmap,0,0);const pixels=context.getImageData(0,0,canvas.width,canvas.height).data;let dark=0;for(let y=465;y<565;y+=2)for(let x=1000;x<1160;x+=2){const i=(y*canvas.width+x)*4;if(pixels[i]<45&&pixels[i+1]<45&&pixels[i+2]<45)dark++;}return{type:blob.type,width:bitmap.width,height:bitmap.height,background:[...context.getImageData(980,440,1,1).data],dark};});
 assert.equal(rendered.type,'image/jpeg');
 assert.ok(rendered.background[0]>220&&rendered.background[1]>220&&rendered.background[2]>220,'QR background is baked into the JPEG');
 assert.ok(rendered.dark>150,'QR modules are baked into the JPEG');
 console.log('PASS Local WordPress iframe document serves one compact JPEG containing the published QR.');
}catch(error){console.error(error);exitCode=1;}
finally{await browser.close();process.exit(exitCode);}
