#!/usr/bin/env python3
"""Consume one per-card enrollment file, then run the one-time Box installer."""
import json,os,subprocess,sys
from pathlib import Path
import pwd
import startup_branding

def enroll_file(base=Path('/')):
    state=base/'var/lib/hwads-firstboot';state.mkdir(parents=True,exist_ok=True);private=state/'enrollment.json'
    for source in [base/'boot/firmware/hwads-box.json',base/'boot/hwads-box.json']:
        if source.exists():
            raw=source.read_bytes()
            if len(raw)>8192:raise ValueError('Enrollment file is too large')
            data=json.loads(raw)
            if not isinstance(data,dict):raise ValueError('Invalid enrollment file')
            startup_branding.atomic(private,raw,0o600);source.unlink();return private
    if private.exists():return private
    raise ValueError('Place a unique hwads-box.json enrollment file on the boot partition')

def main():
    if sys.platform!='linux' or os.geteuid()!=0:raise SystemExit('First-boot setup runs as a system service on the Box')
    state=Path('/var/lib/hwads-firstboot');done=state/'completed'
    if done.exists():return
    enrollment=enroll_file();data=json.loads(enrollment.read_text());user=data.get('user','');entry=pwd.getpwnam(user)
    if entry.pw_uid<1000:raise ValueError('Create the desktop account when preparing the card')
    device={k:data[k] for k in ['site_url','device_id','device_key']};private=state/'device.json';startup_branding.atomic(private,(json.dumps(device)+'\n').encode(),0o600)
    source=Path(__file__).resolve().parents[1]
    subprocess.run(['ssh-keygen','-A'],check=True,timeout=30)
    command=['/usr/bin/python3',str(source/'provisioning/install_box.py'),'--user',user,'--runtime',str(source/'runtime'),'--enrollment',str(private),'--customer',str(data.get('customer','auto'))]
    if data.get('operator'):command+=['--operator',str(data['operator'])]
    if data.get('hostname'):command+=['--hostname',str(data['hostname'])]
    if data.get('install_packages',True):command+=['--install-packages']
    subprocess.run(command,check=True)
    startup_branding.atomic(done,b'Box provisioned\n',0o600);private.unlink();enrollment.unlink()
    print('HWADS Box first-boot setup completed.')
    if data.get('reboot_after_setup',True):subprocess.run(['systemctl','reboot','--no-block'],check=True,timeout=30)
    else:print('Restart to enter the normal Wayland desktop with HWADS playback.')
if __name__=='__main__':main()
