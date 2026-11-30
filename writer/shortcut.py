"""Install a graphical launcher and point existing check-ins at this installation."""
from pathlib import Path
import shutil
import subprocess
import time


def install(home=None, launch=True):
    home=Path(home or Path.home())
    desktop=home/'Desktop'
    if shutil.which('xdg-user-dir'):
        value=Path(subprocess.check_output(['xdg-user-dir','DESKTOP'],text=True).strip())
        if value.is_absolute() and value!=home:
            desktop=value
    for folder in (desktop,home/'.local/share/applications'):
        folder.mkdir(parents=True,exist_ok=True)
        old=folder/'hivertise-usb-writer.desktop'
        if old.is_file() and not old.is_symlink():
            content=old.read_text()
            if '/opt/hivertise-writer/app.py' in content or ('hwads-control.py' in content and 'writer-desktop' in content):
                backup=home/'.local/share/hivertise-writer/launcher-backups'
                backup.mkdir(parents=True,exist_ok=True)
                old.rename(backup/(folder.name+'-'+str(time.time_ns())+'.desktop'))
        target=folder/'usb-writer.desktop'
        target.write_text('[Desktop Entry]\nType=Application\nName=USB Writer\nComment=Prepare TV USB drives\nIcon=drive-removable-media-usb\nTerminal=false\nCategories=Utility;\nExec=/usr/bin/python3 /opt/hivertise-writer/app.py\n')
        if folder == desktop:
            target.write_text('[Desktop Entry]\nType=Link\nName=USB Writer\nIcon=drive-removable-media-usb\nURL=/usr/local/share/applications/usb-writer.desktop\n')
        target.chmod(0o644)
    if shutil.which('systemctl'):
        units=home/'.config/systemd/user'
        units.mkdir(parents=True,exist_ok=True)
        (units/'hivertise-writer-heartbeat.service').write_text('[Unit]\nDescription=USB Writer check-in\n[Service]\nType=oneshot\nTimeoutStartSec=30s\nUMask=0077\nExecStart=/usr/bin/python3 /opt/hivertise-writer/runtime/hwads-control.py writer-heartbeat\n')
        (units/'hivertise-writer-heartbeat.timer').write_text('[Unit]\nDescription=USB Writer background check-in\n[Timer]\nOnStartupSec=15s\nOnUnitActiveSec=60s\nAccuracySec=5s\n[Install]\nWantedBy=timers.target\n')
        subprocess.run(['systemctl','--user','daemon-reload'],check=True)
        subprocess.run(['systemctl','--user','enable','--now','hivertise-writer-heartbeat.timer'],check=True)
    if shutil.which('gio'):
        subprocess.run(['gio','set',str(desktop/'usb-writer.desktop'),'metadata::trusted','true'],check=False,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    if launch:
        subprocess.Popen(['/usr/bin/python3','/opt/hivertise-writer/app.py'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,start_new_session=True)


if __name__=='__main__':
    install()
