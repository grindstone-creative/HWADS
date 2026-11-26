"""Actual embed scripts: explicit impression source and partner-code UI, no live site."""
import json,os,subprocess,tempfile
from pathlib import Path
root=Path(__file__).resolve().parents[1]
php=os.environ.get('PHP_BIN','php');chrome=os.environ.get('CHROME_BIN','/Applications/Google Chrome.app/Contents/MacOS/Google Chrome')
png='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jVv0AAAAASUVORK5CYII='
with tempfile.TemporaryDirectory() as name:
    directory=Path(name)
    def check(label,html,budget=3500):
        path=directory/(label+'.html');path.write_text(html)
        r=subprocess.run([chrome,'--headless','--disable-gpu','--disable-background-networking','--no-first-run','--user-data-dir='+str(directory/'profile'),'--dump-dom','--virtual-time-budget='+str(budget),path.as_uri()],capture_output=True,text=True,timeout=30)
        assert 'data-result="PASS"' in r.stdout,r.stdout[-1800:]
        print('PASS',label)
    for source in ['client','third_party']:
        mode='payload-client' if source=='client' else 'payload-partner'
        r=subprocess.run([php,str(root/'tests/embed-attribution-standalone.php'),mode],capture_output=True,text=True,check=True)
        payload=json.loads(r.stdout);payload['items'][0]['url']=png
        html='<style>#hwads-display{position:relative;width:640px;height:360px}img{width:100%;height:100%}</style><div id="hwads-display"></div><script id="hwads-embed-data" type="application/json">'+json.dumps(payload)+'</script><script>window.HWADSOverlays={render:()=>{},ready:()=>Promise.resolve()};'
        html+='window.fetch=async(url,opts)=>{try{const event=JSON.parse(opts.body);if(event.source!=='+json.dumps(source)+'||event.embed_source!=='+json.dumps(source)+'||event.partner!=='+json.dumps('comedy-blog' if source=='third_party' else '')+')throw Error("wrong source");if(!document.querySelector("#hwads-display a").href.includes("hwads_embed_click=1"))throw Error("wrong click route");document.body.dataset.result="PASS";}catch(e){document.body.dataset.result="FAIL";document.body.dataset.error=String(e);}return {ok:true};};</script><script>'+(root/'plugin/hivertise/assets/embed.js').read_text()+'</script>'
        check('impression-'+source,html)
    html='''<div class="hwads-embed-codes" data-id="9" data-type="placement"><section><select class="hwads-embed-account"><option value="">Misc</option><option value="user:7">Example account</option></select><input class="hwads-embed-partner"><button class="hwads-generate-embed">Generate</button><textarea readonly class="hwads-embed-iframe">old</textarea><input readonly class="hwads-embed-shortcode" value="old"></section><p class="hwads-embed-code-status"></p></div><script>window.HWADSEmbedCodes={ajaxUrl:'/fake',nonce:'fixture'};let sent;window.fetch=async(url,opts)=>{sent=Object.fromEntries(opts.body);return {ok:true,json:async()=>({success:true,data:{iframe:'new iframe for '+sent.partner,shortcode:'new shortcode'}})};};</script><script>'''+(root/'plugin/hivertise/assets/embed-codes.js').read_text()+'''</script><script>
(async()=>{try{const input=document.querySelector('.hwads-embed-partner'),button=document.querySelector('button'),frame=document.querySelector('textarea');input.value='comedy-blog';input.dispatchEvent(new Event('input',{bubbles:true}));if(!frame.disabled)throw Error('stale code remains selectable');button.click();await new Promise(r=>setTimeout(r,25));if(sent.partner!=='comedy-blog'||frame.disabled||frame.value!=='new iframe for comedy-blog'||document.querySelector('.hwads-embed-shortcode').value!=='new shortcode')throw Error('code generation failed');const account=document.querySelector('.hwads-embed-account');account.value='user:7';account.dispatchEvent(new Event('input',{bubbles:true}));button.click();await new Promise(r=>setTimeout(r,25));if(sent.partner_account!=='user:7'||sent.partner!==''||!input.disabled)throw Error('account association not sent or misc input not disabled');document.body.dataset.result='PASS';}catch(e){document.body.dataset.result='FAIL';document.body.dataset.error=String(e);}})();</script>'''
    check('partner-code-generator',html,1000)
