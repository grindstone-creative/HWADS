import os,json,subprocess
from pathlib import Path
php=os.environ.get('PHP_BIN','/private/tmp/hwads-php-test/php-8.4.27/sapi/cli/php');script=Path(__file__).with_name('embed-attribution-standalone.php')
for mode in ['qr-scan','landing-page','landing-button','click-client']:
 for ua in ['facebookexternalhit/1.1','Slackbot-LinkExpanding 1.0','Googlebot/2.1','curl/8.0','Mozilla/5.0 Chrome/140.0.0.0 Safari/537.36','']:
  env={**os.environ,'HIVE_TEST_UA':ua};r=subprocess.run([php,str(script),mode],env=env,capture_output=True,text=True,check=True);d=json.loads(r.stdout)
  filtered=ua not in ['Mozilla/5.0 Chrome/140.0.0.0 Safari/537.36','']
  if filtered:assert not d['web'] and not d['visits'],(mode,ua,d)
  else:assert len(d['web'])+len(d['visits'])==1,(mode,ua,d)
  if mode!='landing-page':assert d['status']==302 and d['target']=='https://tickets.example/event?ref=hwsite',(mode,ua,d)
  else:assert d['rendered'] is not None
 for flag in ['HIVE_TEST_PREFETCH']:
  r=subprocess.run([php,str(script),mode],env={**os.environ,flag:'1'},capture_output=True,text=True,check=True);d=json.loads(r.stdout);assert not d['web'] and not d['visits'],d
 print('PASS',mode,'filters known automation/prefetch, preserves destinations, and retains normal/missing-UA events')
