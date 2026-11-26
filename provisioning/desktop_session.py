#!/usr/bin/env python3
"""A dedicated X11 customer/operator session: no desktop panel, icons or trash."""
import argparse,json,os,re,subprocess,sys,time,xml.etree.ElementTree as ET
from pathlib import Path

def outputs(text,monitors=""):
    indices={}
    for line in monitors.splitlines():
        m=re.match(r"^\s*(\d+):.*\s([A-Za-z0-9_-]+)$",line)
        if m:indices[m[2]]=int(m[1])
    found=[]
    for line in text.splitlines():
        m=re.match(r'^([A-Za-z0-9_-]+) connected(?: primary)? (\d+)x(\d+)\+(-?\d+)\+(-?\d+)',line)
        if m:found.append(dict(name=m[1],width=int(m[2]),height=int(m[3]),x=int(m[4]),y=int(m[5])))
    for i,row in enumerate(found):row['screen_index']=indices.get(row['name'],i)
    return found

def select_displays(rows,customer,operator=None):
    by={r['name']:r for r in rows}
    if customer not in by:raise ValueError('The customer display is not connected or has no active mode')
    if operator==customer:raise ValueError('Customer and operator outputs must be different')
    chosen={'customer':by[customer]}
    if operator and operator in by:chosen['operator']=by[operator]
    return chosen

def openbox_config(chosen,rows):
    root=ET.Element('openbox_config',xmlns='http://openbox.org/3.4/rc');focus=ET.SubElement(root,'focus');ET.SubElement(focus,'followMouse').text='no'
    applications=ET.SubElement(root,'applications');operator=chosen.get('operator',chosen['customer'])
    for wmclass,screen in [('*',operator),('hwads-operator',operator),('hwads-player',chosen['customer'])]:
        app=ET.SubElement(applications,'application',{'class':wmclass});pos=ET.SubElement(app,'position',{'force':'yes'});ET.SubElement(pos,'x').text='center';ET.SubElement(pos,'y').text='center';ET.SubElement(pos,'monitor').text=str(screen['screen_index']+1)
        if wmclass=='hwads-player':ET.SubElement(app,'fullscreen').text='yes';ET.SubElement(app,'decor').text='no'
        elif wmclass=='hwads-operator':ET.SubElement(app,'maximized').text='yes'
    # No root-menu or terminal shortcuts: maintenance remains on the operator controls/remote access.
    mpv=ET.SubElement(applications,'application',{'name':'hwads-player'});pos=ET.SubElement(mpv,'position',{'force':'yes'});ET.SubElement(pos,'x').text='center';ET.SubElement(pos,'y').text='center';ET.SubElement(pos,'monitor').text=str(chosen['customer']['screen_index']+1);ET.SubElement(mpv,'fullscreen').text='yes'
    ET.SubElement(root,'keyboard');ET.SubElement(root,'mouse');return ET.tostring(root,encoding='unicode')

def atomic(path,data):
    path.parent.mkdir(parents=True,exist_ok=True);temp=path.with_suffix(path.suffix+'.tmp');temp.write_text(data);os.replace(temp,path)

def set_background(logo,count):
    try:
        subprocess.run(['feh','--no-fehbg','--image-bg','black','--bg-max']+[str(logo)]*count,check=True,timeout=10)
        return logo.stat().st_mtime_ns
    except (OSError,subprocess.SubprocessError) as exc:
        print('HWADS background could not be refreshed: '+str(exc),file=sys.stderr)
        return None

def main():
    p=argparse.ArgumentParser();p.add_argument('--root',default='~/hpads');p.add_argument('--customer',required=True);p.add_argument('--operator');args=p.parse_args();root=Path(args.root).expanduser().resolve()
    for name in (args.customer,args.operator):
        if name and not re.fullmatch('[A-Za-z0-9_-]+',name):raise SystemExit('Invalid display output')
    def query():
        return outputs(subprocess.run(['xrandr','--query'],check=True,capture_output=True,text=True,timeout=10).stdout,subprocess.run(['xrandr','--listmonitors'],check=True,capture_output=True,text=True,timeout=10).stdout)
    subprocess.run(['xrandr','--auto'],check=True,timeout=15)
    rows=query()
    if not rows:raise SystemExit('No active customer display')
    if args.customer=='auto':args.customer=rows[0]['name']
    if args.operator=='auto':args.operator=next((r['name'] for r in rows if r['name']!=args.customer),None)
    chosen=select_displays(rows,args.customer,args.operator)
    if 'operator' in chosen:
        subprocess.run(['xrandr','--output',args.operator,'--primary','--pos','0x0','--output',args.customer,'--right-of',args.operator],check=True,timeout=15)
    else:subprocess.run(['xrandr','--output',args.customer,'--primary','--pos','0x0'],check=True,timeout=15)
    rows=query();chosen=select_displays(rows,args.customer,args.operator);atomic(root/'config/display.json',json.dumps(chosen));rc=root/'config/openbox.xml';atomic(rc,openbox_config(chosen,rows))
    subprocess.run(['xset','s','off'],check=False,timeout=10);subprocess.run(['xset','-dpms'],check=False,timeout=10)
    manager=subprocess.Popen(['openbox','--config-file',str(rc)]);time.sleep(1)
    if manager.poll() is not None:raise SystemExit('Customer session could not start')
    sys.path.insert(0,str(root/'scripts'));from hwads_update import atomic as save,boot_id,ENVIRONMENT
    save(root/'config/player-environment.json',{k:os.environ[k] for k in ENVIRONMENT if os.environ.get(k)})
    save(root/'config/desktop-session.json',{'boot_id':boot_id(),'updated_at':time.time()})
    children=[];logo=root/'placeholders/00-hwads-branding.png';last_logo=None
    if logo.is_file():
        last_logo=set_background(logo,len(rows))
    def launch(operator=False):
        log=root/'logs/operator.log' if operator else root/'logs/launcher.log';log.parent.mkdir(exist_ok=True)
        with log.open('ab') as handle:return subprocess.Popen([sys.executable,str(root/'scripts/hwads_launch.py'),'--root',str(root)]+(['--operator'] if operator else []),stdout=handle,stderr=handle,start_new_session=True)
    try:
        children.append(launch())
        if 'operator' in chosen:children.append(launch(True))
        while manager.poll() is None:
            try:
                stamp=logo.stat().st_mtime_ns
                if stamp!=last_logo:last_logo=set_background(logo,len(rows))
            except (OSError,subprocess.SubprocessError):pass
            time.sleep(2)
    finally:
        for child in children:
            if child.poll() is None:child.terminate()
        manager.terminate()
if __name__=='__main__':main()
