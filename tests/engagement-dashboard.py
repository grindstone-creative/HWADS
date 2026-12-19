"""Run real dashboard aggregation SQL and render fixtures without a WordPress host."""
import datetime,json,os,sqlite3,subprocess,tempfile
from pathlib import Path
from zoneinfo import ZoneInfo
root=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='hwads-engagement-') as folder:
    db=Path(folder)/'events.sqlite';con=sqlite3.connect(db);day=datetime.datetime.now(ZoneInfo('America/Chicago')).date().isoformat()
    con.executescript('''CREATE TABLE wp_hpads_versions(id INTEGER,manifest TEXT);
CREATE TABLE wp_hpads_plays(placement_id INTEGER,playlist_id INTEGER,version_id INTEGER,location_id INTEGER,elapsed_ms INTEGER,received_at TEXT,report_day TEXT,outcome TEXT,duration_ms INTEGER,device_id INTEGER DEFAULT 0,variant_id INTEGER DEFAULT 0);
CREATE TABLE wp_hwads_web_events(placement_id INTEGER,playlist_id INTEGER,version_id INTEGER,source TEXT,event_kind TEXT,partner TEXT,report_day TEXT,received_at TEXT,variant_id INTEGER DEFAULT 0);
CREATE TABLE wp_hwads_visit_events(link_id TEXT DEFAULT '',placement_id INTEGER,playlist_id INTEGER,version_id INTEGER,channel TEXT,source TEXT,partner TEXT,report_day TEXT,received_at TEXT,device_id INTEGER DEFAULT 0,variant_id INTEGER DEFAULT 0);''')
    for version,pid,mime,percent,duration,location in [(101,11,'image/jpeg',None,None,2),(102,12,'video/mp4',75,40,2),(103,13,'video/mp4',90,None,2),(104,12,'video/mp4',None,None,2),(105,12,'video/mp4',75,40,98)]:
        item={'placement_id':pid,'mime':mime,'media_duration_seconds':duration}
        if version==102:item['landing']={'links':{'schema':1,'items':{'content_abc':{'id':'content_abc','label':'Buy tickets','url':'https://tickets.example/event','type':'content'}}}}
        if percent:item['play_rule']={'schema':1,'video_percent':percent}
        con.execute('INSERT INTO wp_hpads_versions VALUES (?,?)',(version,json.dumps({'playlist_id':201,'location_id':location,'items':[item]})))
    plays=[(11,101,7000,'completed',0),(12,102,29999,'interrupted',40000),(12,102,30000,'playing',40000),(12,102,35000,'interrupted',40000),(12,102,40000,'completed',40000),(12,104,40000,'completed',0),(13,103,44999,'interrupted',50000),(13,103,45000,'playing',50000),(13,103,50000,'completed',0)]
    for pid,version,elapsed,outcome,duration in plays:
        con.execute('INSERT INTO wp_hpads_plays(placement_id,playlist_id,version_id,location_id,elapsed_ms,received_at,report_day,outcome,duration_ms) VALUES (?,?,?,?,?,?,?,?,?)',(pid,201,version,2,elapsed,day+' 12:00:00',day,outcome,duration))
    con.execute('INSERT INTO wp_hpads_plays(placement_id,playlist_id,version_id,location_id,elapsed_ms,received_at,report_day,outcome,duration_ms) VALUES (12,201,105,98,40000,?,?,?,40000)',(day+' 12:00:00',day,'completed'))
    con.execute('INSERT INTO wp_hpads_plays(placement_id,playlist_id,version_id,location_id,elapsed_ms,received_at,report_day,outcome,duration_ms) VALUES (99,201,102,2,40000,?,?,?,40000)',(day+' 12:00:00',day,'completed'))
    for source,kind,partner,n in [('client','impression','',3),('client','click','',1),('third_party','impression','partner-a',4),('third_party','click','partner-a',1),('unknown','impression','',2),('local','impression','',1)]:
        for _ in range(n):con.execute('INSERT INTO wp_hwads_web_events VALUES (12,201,102,?,?,?,?,?,0)',(source,kind,partner,day,day+' 20:15:00'))
    con.execute('INSERT INTO wp_hwads_web_events VALUES (12,201,105,?,?,?,?,?,0)',('client','impression','',day,day+' 20:15:00'))
    for channel,source,partner,n in [('qr','box','',2),('qr','third_party','partner-a',1),('landing','third_party','partner-a',1),('landing_link','third_party','partner-a',1)]:
        for _ in range(n):con.execute("INSERT INTO wp_hwads_visit_events(link_id,placement_id,playlist_id,version_id,channel,source,partner,report_day,received_at) VALUES ('',12,201,102,?,?,?,?,?)",(channel,source,partner,day,day+' 20:15:00'))
    for source,partner,n in [('third_party','partner-a',2),('unknown','',1)]:
        for _ in range(n):con.execute("INSERT INTO wp_hwads_visit_events(link_id,placement_id,playlist_id,version_id,channel,source,partner,report_day,received_at) VALUES ('content_abc',12,201,102,'landing_content',?,?,?,?)",(source,partner,day,day+' 20:15:00'))
    # A placement active only in the comparison period must remain visible in comparisons.
    prior=(datetime.date.fromisoformat(day)-datetime.timedelta(days=35)).isoformat()
    con.execute('INSERT INTO wp_hpads_versions VALUES (?,?)',(106,json.dumps({'playlist_id':201,'location_id':2,'items':[{'placement_id':15,'mime':'image/jpeg'}]})))
    con.execute('INSERT INTO wp_hpads_plays(placement_id,playlist_id,version_id,location_id,elapsed_ms,received_at,report_day,outcome,duration_ms) VALUES (15,201,106,2,5000,?,?,?,0)',(prior+' 20:15:00',prior,'completed'))
    con.execute("UPDATE wp_hwads_visit_events SET device_id=400 WHERE source='box'")
    con.execute("UPDATE wp_hpads_plays SET device_id=400 WHERE placement_id=11")
    con.commit();con.close()
    env={**os.environ,'ENGAGEMENT_SQLITE':str(db),'ENGAGEMENT_HTML':os.environ.get('ENGAGEMENT_HTML','/tmp/hwads-engagement-live-fixture.html')}
    subprocess.run([os.environ.get('PHP_BIN','php'),str(root/'tests/engagement-dashboard-standalone.php'),'render'],env=env,check=True)
