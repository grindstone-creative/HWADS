from pathlib import Path
import os,sqlite3,subprocess,tempfile,concurrent.futures
root=Path(__file__).resolve().parent
php=os.environ.get('PHP_BIN','/private/tmp/hwads-php-test/php-8.4.27/sapi/cli/php')
with tempfile.TemporaryDirectory(prefix='hivertise-credit-test-') as work:
    db=Path(work)/'credits.sqlite'
    conn=sqlite3.connect(db)
    conn.executescript('''
CREATE TABLE wp_hivertise_credit_accounts(advertiser_id INTEGER PRIMARY KEY,balance INTEGER NOT NULL CHECK(balance>=0));
CREATE TABLE wp_hivertise_credit_ledger(id INTEGER PRIMARY KEY AUTOINCREMENT,advertiser_id INTEGER NOT NULL,delta INTEGER NOT NULL,balance_after INTEGER NOT NULL,event_key TEXT UNIQUE NOT NULL,actor_id INTEGER,order_id INTEGER,reason TEXT,details TEXT,created_at TEXT);
CREATE TABLE wp_hwads_slot_reservations(id INTEGER PRIMARY KEY AUTOINCREMENT,playlist_id INTEGER,location_id INTEGER,advertiser_id INTEGER,month_key TEXT,slot_no INTEGER,status TEXT,order_id INTEGER DEFAULT 0,hold_until INTEGER DEFAULT 0,starts_at INTEGER DEFAULT 0,ends_at INTEGER DEFAULT 0,created_at TEXT);
CREATE TABLE wp_hwads_slot_audit(id INTEGER PRIMARY KEY AUTOINCREMENT,reservation_id INTEGER,actor_id INTEGER,action TEXT,detail TEXT,created_at TEXT);
''');conn.commit()
    env={**os.environ,'CREDIT_SQLITE':str(db)}
    subprocess.run([php,str(root/'credits-sql-standalone.php')],env=env,check=True)
    def run(args): return subprocess.run([php,str(root/'credits-sql-standalone.php'),*args],env=env,capture_output=True,text=True,check=True).stdout
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
        results=list(pool.map(run,[['worker','77777777-7777-4777-8777-777777777777','10'],['worker','88888888-8888-4888-8888-888888888888','11']]))
    import json
    assert sum(json.loads(r)['success'] for r in results)==1,results
    assert conn.execute('SELECT SUM(balance) FROM wp_hivertise_credit_accounts WHERE advertiser_id>0').fetchone()[0]==1
    assert conn.execute('SELECT COUNT(*) FROM wp_hwads_slot_reservations').fetchone()[0]==1
    print('PASS concurrent advertisers cannot oversell the last slot or spend credits on a failed reservation')
    before=conn.execute('SELECT balance FROM wp_hivertise_credit_accounts WHERE advertiser_id=10').fetchone()[0]
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool: list(pool.map(run,[['grant-worker'],['grant-worker']]))
    assert conn.execute('SELECT balance FROM wp_hivertise_credit_accounts WHERE advertiser_id=10').fetchone()[0]==before+1
    assert conn.execute("SELECT COUNT(*) FROM wp_hivertise_credit_ledger WHERE event_key='woo:123:456'").fetchone()[0]==1
    print('PASS concurrent duplicate paid-line grants mint credits only once')
    subprocess.run([php,str(root/'credit-commerce-standalone.php')],env=env,check=True)
