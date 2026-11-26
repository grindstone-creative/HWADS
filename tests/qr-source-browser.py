"""Run the actual QR encoder and overlay renderer with server-issued URLs."""
import json,os,subprocess,tempfile
from pathlib import Path
root=Path(__file__).resolve().parents[1]
php=os.environ.get('PHP_BIN','php');chrome=os.environ.get('CHROME_BIN','/Applications/Google Chrome.app/Contents/MacOS/Google Chrome')
with tempfile.TemporaryDirectory() as name:
    directory=Path(name)
    for mode,source in [('payload-client','client'),('payload-partner','third_party'),('wire-tv','box')]:
        payload=json.loads(subprocess.check_output([php,str(root/'tests/embed-attribution-standalone.php'),mode]));item=payload['primary']['items'][0] if source=='box' else payload['items'][0]
        html='<div id="stage" style="position:relative;width:640px;height:360px"></div><script>'+(root/'plugin/hivertise/assets/vendor/qrcodegen.js').read_text()+'</script><script>'+(root/'plugin/hivertise/assets/overlays.js').read_text()+'</script><script>'
        html+='const original=HPADSQRCode.QrCode.encodeText.bind(HPADSQRCode.QrCode);let encoded;HPADSQRCode.QrCode.encodeText=(text,ecc)=>{encoded=text;return original(text,ecc);};'
        html+='try{HWADSOverlays.render(document.getElementById("stage"),'+json.dumps(item)+');if(!document.querySelector(".hwads-qr svg")||new URL(encoded).searchParams.get("qr_source")!=='+json.dumps(source)+')throw Error("QR source not rendered");document.body.dataset.result="PASS";}catch(e){document.body.dataset.result="FAIL";document.body.dataset.error=String(e);}</script>'
        page=directory/(mode+'.html');page.write_text(html)
        result=subprocess.run([chrome,'--headless','--disable-gpu','--disable-background-networking','--no-first-run','--user-data-dir='+str(directory/'profile'),'--dump-dom','--virtual-time-budget=1000',page.as_uri()],capture_output=True,text=True,timeout=30)
        assert 'data-result="PASS"' in result.stdout,result.stdout[-1500:]
        print('PASS encoded QR origin:',source)
