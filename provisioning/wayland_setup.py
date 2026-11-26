#!/usr/bin/env python3
"""Restore the installed native labwc desktop; retain branding and updater state."""
import argparse,base64,configparser,json,os,pwd,re,shlex,sys
from pathlib import Path
import startup_branding

VERSION='0.6.2'

def choose_session(base=Path('/')):
    directory=base/'usr/share/wayland-sessions';available={}
    for path in directory.glob('*.desktop'):
        if not re.fullmatch('[A-Za-z0-9_-]+',path.stem):continue
        config=configparser.ConfigParser(interpolation=None,strict=False)
        try:config.read(path);entry=config['Desktop Entry']
        except (OSError,KeyError,configparser.Error):continue
        if entry.get('Type','Application')!='Application' or entry.get('Hidden','false').lower()=='true':continue
        if 'labwc' in (entry.get('Exec','')+' '+entry.get('Name','')).lower():available[path.stem]=entry.get('Exec','')
    # Prefer the actual pre-HWADS session when it is still installed and uses labwc.
    original=base/'etc/lightdm/lightdm.conf.pre-hwads'
    if original.is_file():
        for match in re.finditer(r'^\s*(?:autologin-session|user-session)\s*=\s*([A-Za-z0-9_-]+)\s*$',original.read_text(),re.M):
            if match[1] in available:return match[1]
    for name in ('LXDE-pi-labwc','rpd-labwc','labwc'):
        if name in available:return name
    if len(available)==1:return next(iter(available))
    raise ValueError('No unambiguous installed labwc desktop session. No login settings changed; provide a compatible Raspberry Pi OS desktop first.')

def login_config(text,user,session):
    from install_box import lightdm_config
    return lightdm_config(text,user,session=session)

def autostart(root):
    # Use the normal desktop autostart path already used before the custom X11 session.
    args=['/usr/bin/python3',str(root/'scripts/hwads_launch.py'),'--root',str(root),'--desktop']
    # Desktop-entry Exec escaping, not shell quoting.
    quote=lambda v:'"'+v.replace('\\','\\\\').replace('"','\\"').replace('`','\\`').replace('$','\\$')+'"'
    return '[Desktop Entry]\nType=Application\nName=HWADS Box playback and branding\nExec='+' '.join(quote(x) for x in args)+'\nTerminal=false\nX-GNOME-Autostart-enabled=true\n'

def targets(base,home,root):
    return [base/'etc/lightdm/lightdm.conf',base/'etc/lightdm/lightdm.conf.d/90-hwads-box.conf',home/'.config/autostart/hpads.desktop',root/'config/display.json',root/'config/player-environment.json',root/'config/desktop-session.json',root/'config/desktop-mode.json']

def ensure_safe(path,base):
    # Never follow a user-controlled link while running system setup as root.
    current=path
    while current!=base and current!=current.parent:
        if current.is_symlink():raise ValueError('Setup refuses symbolic-link configuration paths: '+str(path))
        current=current.parent

def restore(receipt,allowed,base):
    for row in reversed(receipt['files']):
        path=Path(row['path'])
        if path not in allowed:raise ValueError('Invalid migration backup path')
        ensure_safe(path,base)
        if row['data'] is None:path.unlink(missing_ok=True)
        else:
            startup_branding.atomic(path,base64.b64decode(row['data']),row['mode'])
            if base==Path('/'):os.chown(path,row['uid'],row['gid'])

def configure(user,root,base=Path('/'),entry=None):
    base=base.resolve();root=Path(root).resolve();entry=entry or pwd.getpwnam(user);home=Path(entry.pw_dir).resolve()
    if entry.pw_uid<1000 or not root.is_relative_to(home):raise ValueError('Use the existing desktop account and its HWADS installation')
    if any(c in str(root) for c in ('\n','\r','%','"')):raise ValueError('Unsupported installation path')
    session=choose_session(base)
    launch=root/'scripts/hwads_launch.py'
    if not launch.is_file() or "p.add_argument('--desktop'" not in launch.read_text():raise ValueError('Install Box 0.6.2 or newer before migrating the desktop')
    paths=targets(base,home,root)
    for path in paths:ensure_safe(path,base)
    state=base/'var/lib/hwads-wayland';state.mkdir(parents=True,exist_ok=True);state.chmod(0o700);backup=state/'previous.json'
    # Keep the original migration backup across repeat runs.
    receipt={'user':user,'root':str(root),'files':[]}
    for path in paths:
        st=path.stat() if path.exists() else None
        receipt['files'].append({'path':str(path),'data':base64.b64encode(path.read_bytes()).decode() if st else None,'mode':st.st_mode&0o777 if st else 0o600,'uid':st.st_uid if st else entry.pw_uid,'gid':st.st_gid if st else entry.pw_gid})
    if backup.exists():
        old=json.loads(backup.read_text())
        if old.get('user')!=user or old.get('root')!=str(root):raise ValueError('Desktop migration is already assigned to a different installation')
    else:startup_branding.atomic(backup,(json.dumps(receipt)+'\n').encode(),0o600)
    main=paths[0];previous=main.read_text() if main.exists() else ''
    try:
        startup_branding.atomic(main,login_config(previous,user,session).encode(),0o644)
        fragment='[Seat:*]\nautologin-user='+user+'\nautologin-session='+session+'\nuser-session='+session+'\nautologin-user-timeout=0\n'
        startup_branding.atomic(paths[1],fragment.encode(),0o644)
        startup_branding.atomic(paths[2],autostart(root).encode(),0o600)
        if base==Path('/'):
            # Ensure newly created configuration directories remain usable by the desktop account.
            for path in [home/'.config',home/'.config/autostart',paths[2]]:os.chown(path,entry.pw_uid,entry.pw_gid)
        for path in paths[3:6]:path.unlink(missing_ok=True)
        startup_branding.atomic(paths[6],b'{"mode":"wayland","single_display":true}\n',0o600)
        if base==Path('/'):os.chown(paths[6],entry.pw_uid,entry.pw_gid)
    except Exception:
        restore(receipt,paths,base);raise
    return session

def rollback(user,root,base=Path('/'),entry=None):
    base=base.resolve();entry=entry or pwd.getpwnam(user);root=Path(root).resolve();home=Path(entry.pw_dir).resolve()
    backup=base/'var/lib/hwads-wayland/previous.json';receipt=json.loads(backup.read_text())
    if receipt.get('user')!=user or receipt.get('root')!=str(root):raise ValueError('Migration backup belongs to a different installation')
    restore(receipt,targets(base,home,root),base)

def main():
    p=argparse.ArgumentParser();p.add_argument('--user',required=True);p.add_argument('--root');p.add_argument('--rollback',action='store_true');args=p.parse_args()
    if sys.platform!='linux' or os.geteuid()!=0:raise SystemExit('Run the desktop migration as root on the Box')
    entry=pwd.getpwnam(args.user);root=Path(args.root or str(Path(entry.pw_dir)/'hpads'))
    if args.rollback:
        rollback(args.user,root);print('Previous desktop setup restored. Restart when ready.');return
    import shutil
    for program in ('labwc','pcmanfm'):
        if not shutil.which(program):raise SystemExit('Missing native desktop dependency: '+program+'. No login settings changed.')
    session=configure(args.user,root)
    print('HWADS Wayland migration completed ('+session+'). Restart when ready. SSH access and startup branding are preserved.')
if __name__=='__main__':main()
