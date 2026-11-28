from pathlib import Path
import os,sqlite3,subprocess,tempfile,concurrent.futures,json
root=Path(__file__).resolve().parent
php=os.environ.get('PHP_BIN','/private/tmp/hwads-php-test/php-8.4.27/sapi/cli/php')
schema=(root/'credits-sql.py').read_text().split("conn.executescript('''",1)[1].split("''');conn.commit()",1)[0]
with tempfile.TemporaryDirectory(prefix='hive-credit-pilot-') as work:
 db=Path(work)/'credits.sqlite';conn=sqlite3.connect(db);conn.executescript(schema);conn.execute('ALTER TABLE wp_hwads_slot_reservations ADD COLUMN credit_terms TEXT');conn.commit()
 env={**os.environ,'CREDIT_SQLITE':str(db)}
 subprocess.run([php,str(root/'credit-pilot-sql.php')],env=env,check=True)
 def run(args):return subprocess.run([php,str(root/'credit-pilot-sql.php'),*args],env=env,capture_output=True,text=True,check=True).stdout
 with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
  results=list(pool.map(run,[['pilot-worker','40000000-0000-4000-8000-000000000001','10'],['pilot-worker','40000000-0000-4000-8000-000000000002','11']]))
 assert sum(json.loads(r)['success'] for r in results)==1,results
 assert conn.execute('SELECT SUM(balance) FROM wp_hivertise_credit_accounts WHERE advertiser_id>0').fetchone()[0]==95
 assert conn.execute('SELECT COUNT(*) FROM wp_hwads_slot_reservations').fetchone()[0]==1
 print('PASS concurrent credit reservations cannot overspend or oversell the final slot')
