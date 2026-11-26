#!/usr/bin/env python3
"""One-time HWADS Box setup, using the installed native Wayland desktop."""
import argparse,json,os,pwd,re,shlex,shutil,subprocess,sys
from contextlib import contextmanager
from pathlib import Path
import startup_branding

PACKAGES=['python3','dbus-user-session','python3-tk','chromium','mpv','labwc','pcmanfm','lightdm','plymouth','plymouth-themes','initramfs-tools']
@contextmanager
def deferred_package_services(base=Path('/')):
    path=base/'usr/sbin/policy-rc.d'
    if path.is_symlink():raise ValueError('Review the existing service-start policy before Box setup')
    old=path.read_bytes() if path.exists() else None;mode=path.stat().st_mode&0o777 if path.exists() else 0o755
    startup_branding.atomic(path,b'#!/bin/sh\nexit 101\n',0o755)
    try:yield
    finally:
        if old is None:path.unlink(missing_ok=True)
        else:startup_branding.atomic(path,old,mode)

def account(user,root):
    entry=pwd.getpwnam(user);root=Path(root).resolve()
    if entry.pw_uid<1000 or not root.is_relative_to(Path(entry.pw_dir).resolve()) or any(c in str(root) for c in ('\n','\r','%','"')):raise ValueError('Choose the desktop user and a path inside their home')
    return entry,root

def user_run(entry,command,**kwargs):
    env={'HOME':entry.pw_dir,'USER':entry.pw_name,'LOGNAME':entry.pw_name,'PATH':'/usr/local/bin:/usr/bin:/bin','XDG_RUNTIME_DIR':'/run/user/'+str(entry.pw_uid),'DBUS_SESSION_BUS_ADDRESS':'unix:path=/run/user/'+str(entry.pw_uid)+'/bus'}
    def drop():os.setgroups([]);os.setgid(entry.pw_gid);os.setuid(entry.pw_uid)
    return subprocess.run(command,env=env,preexec_fn=drop,check=True,**kwargs)

def lightdm_config(text,user,session='hwads-box'):
    values={'autologin-user':user,'autologin-session':session,'user-session':session,'autologin-user-timeout':'0','autologin-in-background':'false','autologin-guest':'false'}
    targets={'Seat:*','Seat:seat0','SeatDefaults'};out=[];section='';seen=set();groups=set()
    def missing():
        if section in targets:
            for key,value in values.items():
                if key not in seen:out.append(key+'='+value)
    for line in text.splitlines():
        match=re.match(r'^\s*\[([^]]+)\]\s*$',line)
        if match:
            missing();section=match[1];groups.add(section);seen=set();out.append(line);continue
        match=re.match(r'^\s*([a-z-]+)\s*=',line)
        if section in targets and match and match[1] in values:out.append(match[1]+'='+values[match[1]]);seen.add(match[1])
        else:out.append(line)
    missing()
    if 'Seat:*' not in groups:out+=['','[Seat:*]']+[key+'='+value for key,value in values.items()]
    return '\n'.join(out).rstrip()+'\n'

def session_files(user,root,customer,operator,main_config=""):
    for output in (customer,operator):
        if output and not re.fullmatch('[A-Za-z0-9_-]+',output):raise ValueError('Invalid display output name')
    if not customer or (customer==operator and customer!='auto'):raise ValueError('Choose distinct customer and operator outputs')
    command=['/usr/bin/python3',str(root/'bootstrap/desktop_session.py'),'--root',str(root),'--customer',customer]+(['--operator',operator] if operator else [])
    shell='#!/bin/sh\nexec '+shlex.join(command)+'\n'
    return {'etc/lightdm/lightdm.conf':lightdm_config(main_config,user),'usr/local/bin/hwads-box-session':shell,'usr/share/xsessions/hwads-box.desktop':'[Desktop Entry]\nName=HWADS Box\nComment=Customer playback and operator controls\nType=Application\nExec=/usr/local/bin/hwads-box-session\nDesktopNames=HWADS\n','etc/lightdm/lightdm.conf.d/90-hwads-box.conf':'[Seat:*]\nautologin-user='+user+'\nautologin-session=hwads-box\nuser-session=hwads-box\n'}

def hosts_config(text,hostname,previous):
    out=[];found=False
    for line in text.splitlines():
        parts=line.split('#',1);words=parts[0].split()
        if words and words[0]=='127.0.1.1':
            aliases=[word for word in words[1:] if word not in (previous,hostname)]
            line='127.0.1.1\t'+' '.join([hostname]+aliases)+(' #'+parts[1] if len(parts)>1 else '');found=True
        out.append(line)
    if not found:out.append('127.0.1.1\t'+hostname)
    return '\n'.join(out).rstrip()+'\n'

def verify_enrollment(config,get=None):
    if get is None:
        from hwads_sync import request
        get=request
    payload,_=get(config['site_url'].rstrip('/')+'/wp-json/hpads/v1/devices/'+str(config['device_id'])+'/playlist',{'Authorization':'Bearer '+config['device_key'],'Accept':'application/json','User-Agent':'HWADS-Setup/0.6.3'})
    if not isinstance(payload,dict) or payload.get('schema')!=1 or payload.get('device_id')!=config['device_id']:raise ValueError('The HWADS site did not confirm this Box enrollment')
    return True

def main():
    p=argparse.ArgumentParser();p.add_argument('--user',required=True);p.add_argument('--root');p.add_argument('--runtime',required=True);p.add_argument('--enrollment',required=True);p.add_argument('--customer',required=True);p.add_argument('--operator');p.add_argument('--install-packages',action='store_true');p.add_argument('--hostname');args=p.parse_args()
    if sys.platform!='linux' or os.geteuid()!=0:raise SystemExit('Run installer as root on the HWADS Box')
    if not any(path.is_file() for path in [Path('/boot/firmware/cmdline.txt'),Path('/boot/cmdline.txt')]):raise ValueError('Boot layout is not recognized; no Box system setup was applied')
    crypttab=Path('/etc/crypttab')
    if crypttab.exists() and any(line.strip() and not line.lstrip().startswith('#') for line in crypttab.read_text().splitlines()):raise ValueError('Encrypted boot needs a separately verified startup theme')
    manager=Path('/etc/X11/default-display-manager')
    if manager.exists() and Path(manager.read_text().strip()).name!='lightdm':raise ValueError('This Box setup requires LightDM; the current display manager is different')
    entry,root=account(args.user,args.root or str(Path(pwd.getpwnam(args.user).pw_dir)/'hpads'))
    # Parse credentials without ever printing them or putting them in process arguments.
    enrollment=Path(args.enrollment);config=json.loads(enrollment.read_text())
    sys.path.insert(0,str(Path(args.runtime).resolve()));from hwads_sync import secure_url,default_logo
    config['site_url']=secure_url(config['site_url'].rstrip('/'))
    from urllib.parse import urlsplit
    if urlsplit(config['site_url']).query:raise ValueError('Use the HWADS installation URL without a query')
    if type(config.get('device_id')) is not int or config['device_id']<1 or not re.fullmatch('[A-Za-z0-9_-]{43}',str(config.get('device_key',''))):raise ValueError('Use a unique HWADS device ID and device key')
    previous_hostname=os.uname().nodename
    hostname=args.hostname or (previous_hostname if (root/'config/device.json').exists() else 'hwads-box-'+str(config['device_id']))
    if (args.hostname or not (root/'config/device.json').exists()) and not re.fullmatch('[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?',hostname):raise ValueError('Invalid hostname')
    import wayland_setup
    # Refuse unsupported desktops before changing credentials or runtime.
    if not args.install_packages:wayland_setup.choose_session()
    existing=root/'config/device.json';old={}
    if existing.exists():
        old=json.loads(existing.read_text())
        if old.get('device_id')!=config['device_id'] or old.get('device_key')!=config['device_key']:raise ValueError('This installation has a different Box identity; do not overwrite it')
    if not existing.exists():verify_enrollment(config)
    if args.install_packages:
        env=dict(os.environ,DEBIAN_FRONTEND='noninteractive')
        with deferred_package_services():
            subprocess.run(['apt-get','update'],check=True,env=env);subprocess.run(['apt-get','install','-y']+PACKAGES,check=True,env=env)
    wayland_setup.choose_session()
    for program in ['python3','chromium','mpv','labwc','pcmanfm','lightdm','plymouth-set-default-theme']:
        if not shutil.which(program):raise ValueError('Missing installer dependency: '+program)
    subprocess.run(['/usr/bin/python3','-c','import tkinter'],check=True)
    for name in ('config','logs','media','placeholders','bootstrap'):
        directory=root/name;directory.mkdir(parents=True,exist_ok=True);os.chown(directory,entry.pw_uid,entry.pw_gid)
    os.chown(root,entry.pw_uid,entry.pw_gid)
    startup_branding.atomic(existing,(json.dumps(dict(old,**{k:config[k] for k in ['site_url','device_id','device_key']}))+'\n').encode(),0o600);os.chown(existing,entry.pw_uid,entry.pw_gid)
    subprocess.run(['loginctl','enable-linger',entry.pw_name],check=True,timeout=30);subprocess.run(['systemctl','start','user@'+str(entry.pw_uid)+'.service'],check=True,timeout=30)
    user_run(entry,['bash',str(Path(args.runtime).resolve()/'install.sh'),str(root)],timeout=180)
    logo=root/'placeholders/00-hwads-branding.png'
    if not logo.exists():startup_branding.atomic(logo,default_logo(),0o600);os.chown(logo,entry.pw_uid,entry.pw_gid)
    # Best-effort first sync gets the venue logo; offline setup keeps the built-in placeholder.
    try:user_run(entry,['/usr/bin/python3',str(root/'scripts/hwads_sync.py'),'--root',str(root),'--config',str(existing),'--once'],timeout=180)
    except subprocess.SubprocessError:pass
    startup_branding.install(args.user,root)
    wayland_setup.configure(args.user,root)
    default=subprocess.run(['systemctl','get-default'],check=True,capture_output=True,timeout=30).stdout
    previous=Path('/var/lib/hwads-branding/default-target.original')
    if not previous.exists():startup_branding.atomic(previous,default,0o600)
    subprocess.run(['systemctl','set-default','graphical.target'],check=True,timeout=30)
    if hostname!=previous_hostname:
        hosts=Path('/etc/hosts');before=hosts.read_bytes() if hosts.exists() else b'';backup=Path('/etc/hosts.pre-hwads')
        if not backup.exists():startup_branding.atomic(backup,before,0o600)
        startup_branding.atomic(hosts,hosts_config(before.decode(),hostname,previous_hostname).encode())
        try:subprocess.run(['hostnamectl','set-hostname',hostname],check=True,timeout=30)
        except Exception:startup_branding.atomic(hosts,before);raise
    user_run(entry,['systemctl','--user','enable','--now','hwads-sync.service'],timeout=30)
    (root/'config/player.disabled').unlink(missing_ok=True)
    print('HWADS Box setup completed. Restart to enter the normal Wayland desktop with HWADS playback and branding.')
if __name__=='__main__':main()
