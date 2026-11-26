import json, sqlite3, sys
conn=sqlite3.connect(sys.argv[1],timeout=20,isolation_level=None)
conn.row_factory=sqlite3.Row
for line in sys.stdin:
    try:
        sql=json.loads(line)['sql'].replace('START TRANSACTION','BEGIN IMMEDIATE').replace('INSERT IGNORE','INSERT OR IGNORE').replace(' FOR UPDATE','')
        cur=conn.execute(sql)
        rows=[dict(r) for r in cur.fetchall()] if cur.description else []
        result={'rows':rows,'affected':max(0,cur.rowcount),'id':cur.lastrowid or 0,'error':''}
    except Exception as exc:
        result={'rows':[],'affected':0,'id':0,'error':str(exc)}
    print(json.dumps(result),flush=True)
