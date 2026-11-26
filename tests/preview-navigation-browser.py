"""Isolated checks of actual preview markup/scripts; no live WordPress or Box."""
import json,os,subprocess,tempfile
from pathlib import Path
root=Path(__file__).resolve().parents[1]
php=os.environ.get('PHP_BIN','php')
chrome=os.environ.get('CHROME_BIN','/Applications/Google Chrome.app/Contents/MacOS/Google Chrome')
code='define("ABSPATH",1);require '+json.dumps(str(root/'plugin/hivertise/includes/preview.php'))+';echo HPADS_Preview::navigation();'
controls=subprocess.run([php,'-r',code],check=True,capture_output=True,text=True).stdout
png='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jVv0AAAAASUVORK5CYII='
items=[dict(id=i,revision=1,title=t,url=png,video=False,seconds=60,width=100,height=100) for i,t in [(1,'One'),(2,'Two')]]
checks='''const title=()=>document.querySelector('#hwads-display')?.lastElementChild?.querySelector('img')?.alt;
async function until(test){for(let i=0;i<60;i++){if(test())return;await new Promise(r=>setTimeout(r,25));}throw Error('Preview did not change');}
(async()=>{try{await until(()=>!!title());const first=title();document.getElementById('next').click();await until(()=>title()&&title()!==first);const second=title();document.getElementById('previous').click();await until(()=>title()===first);document.getElementById('next').click();await until(()=>title()===second);document.body.dataset.result='PASS';}catch(e){document.body.dataset.result='FAIL';document.body.dataset.error=String(e);}})();'''
with tempfile.TemporaryDirectory() as name:
    directory=Path(name)
    for mixed in [False,True]:
        data=dict(preview=True,private_preview=True,device_preview=True,mixed=mixed,items=[],primary=items,house=[],house_rotation=False,groups=[dict(id=10,weight=100,items=items)],fallback=[])
        html='<body><div id="hwads-display" style="width:640px;height:360px"></div>'+controls+'<script id="hwads-embed-data" type="application/json">'+json.dumps(data)+'</script><script>window.HWADSOverlays={render:()=>{},ready:()=>Promise.resolve()};</script>'
        for script in ['device-selection.js','embed.js']:html+='<script>'+(root/'plugin/hivertise/assets'/script).read_text()+'</script>'
        html+='<script>'+checks+'</script>';page=directory/f'{mixed}.html';page.write_text(html)
        result=subprocess.run([chrome,'--headless','--disable-gpu','--disable-background-networking','--no-first-run','--user-data-dir='+str(directory/'profile'),'--dump-dom','--virtual-time-budget=4000',page.as_uri()],capture_output=True,text=True,timeout=30)
        assert 'data-result="PASS"' in result.stdout,result.stdout[-1500:]
        print('PASS preview previous/next, weighted='+str(mixed))
