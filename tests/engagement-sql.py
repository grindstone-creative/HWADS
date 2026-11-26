"""SQLite execution adapter for isolated PHP dashboard tests (no canned query results)."""
import json,re,sqlite3,sys
connection=sqlite3.connect(sys.argv[1]);connection.row_factory=sqlite3.Row
try:
    sql=sys.stdin.read()
    # Execute the production timezone-offset CASE in SQLite's datetime equivalent.
    sql=re.sub(r'HOUR\(DATE_ADD\((received_at|started_at), INTERVAL \((.*?)\) SECOND\)\)',lambda m:"CAST(strftime('%H',datetime("+m[1]+",printf('%+d seconds',"+m[2]+"))) AS INTEGER)",sql)
    rows=[dict(r) for r in connection.execute(sql)]
    print(json.dumps({'rows':rows,'error':''}))
except Exception as error:
    print(json.dumps({'rows':None,'error':str(error)}))
