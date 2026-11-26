#!/usr/bin/env python3
"""HWADS customer playback launcher and independent operator controls."""
import argparse,configparser,fcntl,hashlib,io,json,os,re,subprocess,sys,time
from pathlib import Path

def display_config(root):
    try:
        value=json.loads((root/'config/display.json').read_text())
        return value if isinstance(value,dict) else {}
    except (OSError,ValueError):return {}

def window_args(root):
    if os.environ.get('WAYLAND_DISPLAY'):return ['--class=hwads-player','--ozone-platform=wayland']
    c=display_config(root).get('customer',{})
    if not c:return ['--class=hwads-player']
    values=[c.get(k) for k in ('x','y','width','height')]
    if any(type(n) is not int for n in values) or any(abs(n)>32768 for n in values) or c['width']<1 or c['height']<1:raise ValueError('Invalid customer display geometry')
    return ['--class=hwads-player','--ozone-platform=x11','--window-position='+str(c['x'])+','+str(c['y']),'--window-size='+str(c['width'])+','+str(c['height'])]

def operator(root):
    import tkinter as tk
    from tkinter import ttk
    import threading
    c=display_config(root).get('operator')
    if not c:return 0
    window=tk.Tk(className='hwads-operator');window.title('Hivertise Box controls')
    window.geometry(str(c['width'])+'x'+str(c['height'])+'+'+str(c['x'])+'+'+str(c['y']))
    panel=ttk.Frame(window,padding=30);panel.pack(fill='both',expand=True)
    ttk.Label(panel,text='Hivertise Box',font=('Sans',24,'bold')).pack(anchor='w')
    try:branding=json.loads((root/'config/branding.json').read_text())
    except (OSError,ValueError):branding={}
    if isinstance(branding,dict) and branding.get('name'):ttk.Label(panel,text=str(branding['name'])[:200],wraplength=600).pack(anchor='w',pady=8)
    status=tk.StringVar(value='Checking playback…');ttk.Label(panel,textvariable=status,wraplength=600).pack(anchor='w',pady=20)
    buttons=[]
    def control(command):
        for b in buttons:b.state(['disabled'])
        def worker():
            try:subprocess.run([sys.executable,str(root/'scripts/hwads-control.py'),command,'--root',str(root)],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=30);message='Playback started.' if command=='enable' else 'Playback stopped. The location background remains visible.'
            except Exception:message='Could not change playback. Check Box maintenance logs.'
            def complete():
                status.set(message)
                for b in buttons:b.state(['!disabled'])
            window.after(0,complete)
        threading.Thread(target=worker,daemon=True).start()
    for text,command in [('Start playback','enable'),('Stop playback','disable')]:
        b=ttk.Button(panel,text=text,command=lambda v=command:control(v));b.pack(anchor='w',pady=8);buttons.append(b)
    ttk.Label(panel,text='These controls affect this Box only. Closing this window does not stop playback.',wraplength=600).pack(anchor='w',pady=25)
    last_logo=0
    def refresh():
        nonlocal last_logo
        try:
            data=json.loads((root/'config/player-state.json').read_text());state='Stopped' if (root/'config/player.disabled').exists() else {'playing':'Playing','idle':'Waiting for scheduled content','error':'Playback needs attention','disabled':'Stopped'}.get(data.get('state'),'Waiting for playback')
            status.set(state+' · '+('Latest status received' if time.time()-float(data.get('updated_at',0))<120 else 'Status is not current'))
        except (OSError,ValueError,TypeError):pass
        # A missing operator monitor must not move the controls onto the customer screen.
        try:
            outputs=subprocess.run(['xrandr','--query'],capture_output=True,text=True,timeout=5,check=True).stdout
            if not any(line.startswith(c['name']+' connected') for line in outputs.splitlines()):window.withdraw()
            else:window.deiconify();window.geometry(str(c['width'])+'x'+str(c['height'])+'+'+str(c['x'])+'+'+str(c['y']))
            logo=root/'placeholders/00-hwads-branding.png';stamp=logo.stat().st_mtime_ns
            if stamp!=last_logo:subprocess.run(['feh','--no-fehbg','--image-bg','black','--bg-max',str(logo),str(logo)],check=True,timeout=10,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL);last_logo=stamp
        except (OSError,ValueError,subprocess.SubprocessError):pass
        window.after(5000,refresh)
    refresh();window.mainloop();return 0

def desktop_profile(proc=Path('/proc')):
    """Find the running native desktop rather than starting a second desktop manager."""
    for path in proc.glob('[0-9]*/cmdline'):
        try:
            if path.stat().st_uid!=os.getuid():continue
            args=[x.decode() for x in path.read_bytes().split(b'\0') if x]
            if not args or Path(args[0]).name not in ('pcmanfm','pcmanfm-pi') or '--desktop' not in args:continue
            profile='default'
            for i,arg in enumerate(args):
                if arg in ('--profile','-p') and i+1<len(args):profile=args[i+1]
                elif arg.startswith('--profile='):profile=arg.split('=',1)[1]
            if re.fullmatch('[A-Za-z0-9_-]+',profile):return profile
        except (OSError,UnicodeError):continue
    return None

def wallpaper_config(text,logo):
    config=configparser.ConfigParser(interpolation=None,strict=False);config.optionxform=str
    if text.strip():config.read_string(text)
    if not config.sections():config.add_section('*')
    for section in config.sections():
        config[section]['desktop_bg']='#000000'
        config[section]['wallpaper']=str(logo)
        config[section]['wallpaper_mode']='fit'
        config[section]['wallpaper_common']='1'
    output=io.StringIO();config.write(output,space_around_delimiters=False);return output.getvalue()

def refresh_wallpaper(logo,home,profile,run=subprocess.run):
    directory=Path(home)/'.config/pcmanfm'/profile;directory.mkdir(parents=True,exist_ok=True)
    paths=list(directory.glob('desktop-items-*.conf')) or [directory/'desktop-items-0.conf']
    for path in paths:
        previous=path.read_text() if path.exists() else ''
        backup=path.with_name(path.name+'.pre-hwads-wayland')
        if path.exists() and not backup.exists():backup.write_text(previous)
        updated=wallpaper_config(previous,logo)
        if previous!=updated:
            import tempfile
            fd,name=tempfile.mkstemp(dir=directory,prefix='.hwads-wallpaper-')
            try:
                with os.fdopen(fd,'w') as handle:handle.write(updated)
                os.replace(name,path)
            finally:Path(name).unlink(missing_ok=True)
    command=['pcmanfm','--profile',profile]
    run(command+['--reconfigure'],check=True,timeout=10)
    # Reapply through the desktop's own interface; no feh or replacement compositor.
    run(command+['--wallpaper-mode=color'],check=True,timeout=10)
    run(command+['--set-wallpaper',str(logo),'--wallpaper-mode=fit'],check=True,timeout=10)

def wayland_desktop(root):
    if not os.environ.get('WAYLAND_DISPLAY'):raise SystemExit('HWADS desktop startup requires the normal Wayland session')
    runtime=Path(os.environ.get('XDG_RUNTIME_DIR','/run/user/'+str(os.getuid())))
    socket=runtime/os.environ['WAYLAND_DISPLAY']
    if not socket.is_socket():raise SystemExit('The Wayland desktop socket is not available yet')
    root.joinpath('config').mkdir(parents=True,exist_ok=True);root.joinpath('logs').mkdir(exist_ok=True)
    lock=(root/'config/wayland-desktop.lock').open('a')
    try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    except BlockingIOError:lock.close();return 0
    from hwads_update import atomic,boot_id,ENVIRONMENT
    atomic(root/'config/player-environment.json',{k:os.environ[k] for k in ENVIRONMENT if os.environ.get(k)})
    atomic(root/'config/desktop-session.json',{'boot_id':boot_id(),'updated_at':time.time()})
    last=None
    logo=root/'placeholders/00-hwads-branding.png'
    child=None
    try:
        # Launch once. Software updates and playback controls retain their existing ownership.
        if not (root/'config/player.disabled').exists():
            with (root/'logs/launcher.log').open('ab') as log:
                child=subprocess.Popen([sys.executable,str(root/'scripts/hwads_launch.py'),'--root',str(root)],stdout=log,stderr=log)
        while socket.is_socket():
            try:
                profile=desktop_profile()
                if profile and logo.is_file():
                    digest=hashlib.sha256(logo.read_bytes()).hexdigest();current=(profile,digest)
                    if current!=last:
                        refresh_wallpaper(logo,Path.home(),profile)
                        from hwads_update import atomic
                        atomic(root/'config/desktop-branding-state.json',{'sha256':digest,'applied_at':time.time(),'profile':profile})
                        last=current
            except (OSError,ValueError,configparser.Error,subprocess.SubprocessError) as exc:
                print('HWADS wallpaper refresh will retry: '+str(exc),file=sys.stderr,flush=True)
            time.sleep(5)
    finally:lock.close()
    return 0

def main():
    p=argparse.ArgumentParser();p.add_argument('--root',default='~/hpads');p.add_argument('--operator',action='store_true');p.add_argument('--desktop',action='store_true');args=p.parse_args();root=Path(args.root).expanduser().resolve()
    if args.desktop:return wayland_desktop(root)
    if args.operator:return operator(root)
    from hwads_update import atomic,ENVIRONMENT
    saved={k:os.environ[k] for k in ENVIRONMENT if os.environ.get(k)}
    if saved.get('DISPLAY') or saved.get('WAYLAND_DISPLAY'):
        atomic(root/'config/player-environment.json',saved)
        import re
        x=re.fullmatch(r':(\d+)(?:\.\d+)?',saved.get('DISPLAY',''));wayland=Path(saved.get('XDG_RUNTIME_DIR','/run/user/'+str(os.getuid())))/saved.get('WAYLAND_DISPLAY','missing')
        if (x and Path('/tmp/.X11-unix/X'+x[1]).exists()) or (saved.get('WAYLAND_DISPLAY') and wayland.is_socket()):
            from hwads_update import boot_id
            atomic(root/'config/desktop-session.json',{'boot_id':boot_id(),'updated_at':time.time()})
    try:engine=json.loads((root/'config/player-engine.json').read_text())['engine']
    except (OSError,ValueError,KeyError):engine='browser'
    script='hwads_player.py' if engine=='mpv' else 'hwads_browser.py'
    os.execv(sys.executable,[sys.executable,str(Path(__file__).parent/script),'--root',str(root)])
if __name__=='__main__':main()
