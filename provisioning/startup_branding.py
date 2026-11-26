#!/usr/bin/env python3
"""Install a dedicated Plymouth logo theme; never overwrite vendor theme assets."""
import argparse, base64, fcntl, hashlib, json, os, pwd, re, shutil, struct, subprocess, sys, tempfile
from pathlib import Path

DEFAULT_PNG = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAoAAAAFoCAIAAABIUN0GAAAHIklEQVR4nO3VMQ4cRwwAQb3AkVP//3sGnDjUDwTDWm6T2AIq5c3w7jD9448//wIAXvYjvwEAfJAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIAJ/P3Pv7+wc7bad+cn7zy3+n3h/xFgAgIswBPnCjC3CDABARbgiXMFmFsEmIAAC/DEuQLMLQJMQIAFeOJcAeYWASYgwAI8ca4Ac4sAExBgAZ44V4C5RYAJCLAAT5wrwNwiwAQEWIAnzhVgbhFgAgIswBPnCjC3CDABAd6/78VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACXztcb+478VZuEWACfz6kf0dv3PuxdmvfVdz+8L7BJiAqOwP0s7ZuX3hfQJMQFT2B2nn7Ny+8D4BJiAq+4O0c3ZuX3ifABMQlf1B2jk7ty+8T4AJiMr+IO2cndsX3ifABERlf5B2zs7tC+8TYAKisj9IO2fn9oX3CTABUdkfpJ2zc/vC+wSYgKjsD9LO2bl94X0CTGDn4252w2z1v4L3CTCBi2EwK8DwLAEmcDEMZgUYniXABC6GwawAw7MEmMDFMJgVYHiWABO4GAazAgzPEmACF8NgVoDhWQJM4GIYzAowPEuACVwMg1kBhmcJMIGLYTArwPAsASaw83F3q/8+W+1b3QomCDABqdt/KwGGaQJMQOr230qAYZoAE5C6/bcSYJgmwASkbv+tBBimCTABqdt/KwGGaQJMQOr230qAYZoAE5C6/bcSYJgmwASkbv+tBBimCTABqdt/KwGGaQIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQECAASAgwAAQEGAACAgwAAQEGAACAgwAAQEGgIAAA0BAgAEgIMAAEBBgAAgIMAAEBBgAAgIMAAEBBoCAAANAQIABICDAABAQYAAICDAABAQYAAICDAABAQaAgAADQOAn0QWWzehySyMAAAAASUVORK5CYII=')
THEME = '''Window.SetBackgroundTopColor (0, 0, 0);
Window.SetBackgroundBottomColor (0, 0, 0);
image = Image("logo.png");
scale = Window.GetWidth() * 0.75 / image.GetWidth();
if (scale > Window.GetHeight() * 0.75 / image.GetHeight()) scale = Window.GetHeight() * 0.75 / image.GetHeight();
image = image.Scale(image.GetWidth() * scale, image.GetHeight() * scale);
logo = Sprite(image);
logo.SetX(Window.GetX() + (Window.GetWidth() - image.GetWidth()) / 2);
logo.SetY(Window.GetY() + (Window.GetHeight() - image.GetHeight()) / 2);
'''

def valid_png(raw):
    if len(raw)>8*1024*1024 or len(raw)<24 or raw[:8]!=b'\x89PNG\r\n\x1a\n' or raw[12:16]!=b'IHDR' or not all(0<n<=4096 for n in struct.unpack('>II',raw[16:24])):
        raise ValueError('Logo must be a bounded PNG image')
    return raw

def cmdline(text):
    words=text.strip().split()
    words=[w for w in words if w not in ('console=tty1','quiet','splash','logo.nologo','vt.global_cursor_default=0','plymouth.ignore-serial-consoles')]
    if not any(w.startswith('console=tty') for w in words):words.append('console=tty3')
    return ' '.join(words+['quiet','splash','logo.nologo','vt.global_cursor_default=0','plymouth.ignore-serial-consoles'])+'\n'

def atomic(path,data,mode=0o644):
    path=Path(path);path.parent.mkdir(parents=True,exist_ok=True)
    fd,name=tempfile.mkstemp(prefix=path.name+'.hwads-',dir=path.parent);temp=Path(name)
    try:
        with os.fdopen(fd,'wb') as f:f.write(data);f.flush();os.fsync(f.fileno())
        temp.chmod(mode);os.replace(temp,path)
        directory=os.open(path.parent,os.O_RDONLY)
        try:os.fsync(directory)
        finally:os.close(directory)
    finally:temp.unlink(missing_ok=True)

def read_user_logo(config):
    account=pwd.getpwuid(config['uid'])
    def drop():os.setgroups([]);os.setgid(account.pw_gid);os.setuid(account.pw_uid)
    # The reader cannot read root-owned private files even if a desktop user replaces a directory.
    code="import pathlib,sys;p=pathlib.Path(sys.argv[1]);p=p if p.is_file() else p.with_name('00-hwads-branding.png');sys.stdout.buffer.write(p.open('rb').read(8*1024*1024+1))"
    result=subprocess.run(['/usr/bin/python3','-I','-c',code,str(Path(config['root'])/'placeholders/00-hwads-startup.png')],stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,preexec_fn=drop,timeout=15)
    return valid_png(result.stdout) if result.returncode==0 else valid_png(DEFAULT_PNG)

def refresh(config,base=Path('/'),run=subprocess.run):
    raw=read_user_logo(config);theme=base/'usr/share/plymouth/themes/hwads';target=theme/'logo.png'
    if target.is_file() and target.read_bytes()==raw:return False
    previous=target.read_bytes() if target.exists() else None
    atomic(target,raw)
    try:run(['/usr/sbin/update-initramfs','-u'],check=True,timeout=600)
    except Exception:
        if previous is not None:atomic(target,previous)
        raise
    return True

def install(user,root,base=Path('/'),run=subprocess.run):
    account=pwd.getpwnam(user);root=Path(root).resolve()
    if account.pw_uid<1000 or any(c in str(root) for c in ('\n','\r','%','"')):raise ValueError('Choose a normal desktop account and installation path')
    if not root.is_relative_to(Path(account.pw_dir).resolve()):raise ValueError('Installation must be within the desktop user home')
    if base==Path('/'):
        if sys.platform!='linux' or os.geteuid()!=0:raise ValueError('Run system setup as root on the Box')
        if not shutil.which('plymouth-set-default-theme') or not Path('/usr/sbin/update-initramfs').exists():raise ValueError('Plymouth and initramfs-tools are required')
    state=base/'var/lib/hwads-branding';state.mkdir(parents=True,exist_ok=True)
    crypttab=base/'etc/crypttab'
    if crypttab.exists() and any(l.strip() and not l.lstrip().startswith('#') for l in crypttab.read_text().splitlines()):raise ValueError('Encrypted boot needs a separately verified password-prompt theme')
    config={'uid':account.pw_uid,'root':str(root)}
    conf=state/'config.json'
    if conf.exists() and json.loads(conf.read_text())!=config:raise ValueError('Startup branding is already assigned to another installation')
    boot=base/'boot/firmware' if (base/'boot/firmware/cmdline.txt').exists() else base/'boot'
    command=boot/'cmdline.txt'
    if not command.is_file():raise ValueError('Boot command line was not found')
    for file in [command,boot/'config.txt']:
        saved=state/(file.name+'.original')
        if file.exists() and not saved.exists():atomic(saved,file.read_bytes(),0o600)
    current_theme=run(['plymouth-set-default-theme'],check=True,stdout=subprocess.PIPE,timeout=30).stdout.strip()
    if not re.fullmatch(rb'[A-Za-z0-9_-]+',current_theme):raise ValueError('Current startup theme could not be identified')
    old_theme=state/'theme.original'
    if not old_theme.exists():atomic(old_theme,current_theme+b'\n',0o600)
    theme=base/'usr/share/plymouth/themes/hwads';theme.mkdir(parents=True,exist_ok=True)
    changed=[command,boot/'config.txt',theme/'hwads.plymouth',theme/'hwads.script',theme/'logo.png']
    previous={file:file.read_bytes() if file.is_file() else None for file in changed}
    atomic(theme/'hwads.plymouth',b'[Plymouth Theme]\nName=HWADS Box\nDescription=Location startup branding\nModuleName=script\n[script]\nImageDir=/usr/share/plymouth/themes/hwads\nScriptFile=/usr/share/plymouth/themes/hwads/hwads.script\n')
    atomic(theme/'hwads.script',THEME.encode());atomic(theme/'logo.png',read_user_logo(config))
    atomic(conf,(json.dumps(config)+'\n').encode(),0o600)
    atomic(command,cmdline(command.read_text()).encode())
    boot_config=boot/'config.txt';text=boot_config.read_text() if boot_config.exists() else ''
    if '# HWADS startup branding' not in text:atomic(boot_config,(text.rstrip()+'\n\n# HWADS startup branding\n[all]\ndisable_splash=1\n').encode())
    helper=base/'usr/local/libexec/hwads-branding.py';atomic(helper,Path(__file__).read_bytes(),0o755)
    units=base/'etc/systemd/system'
    atomic(units/'hwads-branding.service',b'[Unit]\nDescription=Refresh HWADS Box startup logo\nStartLimitIntervalSec=600\nStartLimitBurst=3\n[Service]\nType=oneshot\nExecStart=/usr/bin/python3 /usr/local/libexec/hwads-branding.py refresh\nTimeoutStartSec=660\nUMask=0077\n')
    atomic(units/'hwads-branding.path',('[Unit]\nDescription=Watch HWADS Box logo\n[Path]\nPathChanged='+str(root/'placeholders/00-hwads-startup.png')+'\nUnit=hwads-branding.service\n[Install]\nWantedBy=multi-user.target\n').encode())
    try:run(['plymouth-set-default-theme','-R','hwads'],check=True,timeout=600)
    except Exception:
        for file,data in previous.items():
            if data is None:file.unlink(missing_ok=True)
            else:atomic(file,data)
        try:run(['plymouth-set-default-theme','-R',current_theme.decode()],check=True,timeout=600)
        except Exception:pass
        raise
    run(['systemctl','daemon-reload'],check=True,timeout=30);run(['systemctl','enable','--now','hwads-branding.path'],check=True,timeout=30)

def restore(base=Path('/'),run=subprocess.run):
    state=base/'var/lib/hwads-branding';old=(state/'theme.original').read_text().strip()
    if not re.fullmatch('[A-Za-z0-9_-]+',old):raise ValueError('Previous theme is unavailable')
    run(['systemctl','disable','--now','hwads-branding.path'],check=True,timeout=30)
    boot=base/'boot/firmware' if (base/'boot/firmware/cmdline.txt').exists() else base/'boot'
    for name in ('cmdline.txt','config.txt'):
        saved=state/(name+'.original')
        if saved.exists():
            current=(boot/name).read_text();original=saved.read_text()
            if name=='cmdline.txt':
                original_words=original.split();words=current.split();managed=['quiet','splash','logo.nologo','vt.global_cursor_default=0','plymouth.ignore-serial-consoles']
                for word in managed:
                    if word not in original_words:words=[w for w in words if w!=word]
                if 'console=tty1' in original_words:
                    if 'console=tty3' not in original_words:words=[w for w in words if w!='console=tty3']
                    if 'console=tty1' not in words:words.append('console=tty1')
                atomic(boot/name,(' '.join(words)+'\n').encode())
            else:atomic(boot/name,current.replace('# HWADS startup branding\n[all]\ndisable_splash=1\n','[all]\n').encode())
    run(['plymouth-set-default-theme','-R',old],check=True,timeout=600)

def main():
    p=argparse.ArgumentParser();p.add_argument('command',choices=['install','refresh','restore']);p.add_argument('--user');p.add_argument('--root');args=p.parse_args()
    if sys.platform!='linux' or os.geteuid()!=0:raise SystemExit('Run startup system setup as root on the Box')
    if args.command=='install' and (not args.user or not args.root):p.error('install requires --user and --root')
    state=Path('/var/lib/hwads-branding');state.mkdir(parents=True,exist_ok=True)
    with (state/'lock').open('a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        if args.command=='install':install(args.user,args.root)
        elif args.command=='restore':restore()
        else:refresh(json.loads((state/'config.json').read_text()))
if __name__=='__main__':main()
