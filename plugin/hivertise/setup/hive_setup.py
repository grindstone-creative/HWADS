#!/usr/bin/env python3
"""Local, desktop-user setup for a previously unconfigured Hive playback device."""
import hashlib
import html
import http.server
import importlib.util
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import subprocess
import sys
import tempfile
import threading
import urllib.request
import urllib.parse
import webbrowser
import zipfile

BASE = Path(__file__).resolve().parent


def validate_settings(settings, key):
    site = urllib.parse.urlsplit(settings.get('site_url', ''))
    if site.scheme != 'https' or not site.hostname or site.username or site.password or site.query or site.fragment:
        raise ValueError('The setup kit needs a valid HTTPS Hivertise address.')
    if type(settings.get('device_id')) is not int or settings['device_id'] < 1:
        raise ValueError('The setup kit has no valid Hive device ID.')
    if not re.fullmatch(r'[A-Za-z0-9_-]{43}', key):
        raise ValueError('Enter the complete device key from the device settings page.')
    return {'site_url': settings['site_url'].rstrip('/'), 'device_id': settings['device_id'], 'device_key': key}


def unpack(settings, target):
    package = BASE / 'runtime.zip'
    if not re.fullmatch(r'[a-f0-9]{64}', settings.get('sha256', '')) or hashlib.sha256(package.read_bytes()).hexdigest() != settings['sha256']:
        raise ValueError('The software checksum does not match. Download a fresh setup kit.')
    # Load the verifier only after matching the authenticated kit's package digest.
    with zipfile.ZipFile(package) as archive:
        raw = archive.read('hwads-pi/hwads_update.py')
        verifier = target / 'hive_verifier.py'
        verifier.write_bytes(raw)
        spec = importlib.util.spec_from_file_location('hive_setup_verifier', verifier)
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        manifest = module.inspect_archive(package)
        if manifest['version'] != settings['version']:
            raise ValueError('The software version does not match the setup kit.')
        archive.extractall(target)
    return target / 'hwads-pi'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *_):
        return None


def install(settings, key, root=None):
    config = validate_settings(settings, key)
    root = Path(root) if root else Path.home() / 'hpads'
    if sys.platform != 'linux' or os.geteuid() == 0:
        raise ValueError('Run setup on the Hive device desktop as its normal signed-in user.')
    if root.exists():
        raise ValueError('An installation already exists. Use its device page for updates; initial setup will not replace it.')
    missing = [label for label, commands in [('web display', ['chromium', 'chromium-browser']), ('media support', ['mpv']), ('desktop services', ['systemctl'])] if not any(shutil.which(c) for c in commands)]
    if missing:
        raise ValueError('Required device components are missing: ' + ', '.join(missing) + '. Prepare the supported Hive desktop before continuing.')
    request = urllib.request.Request(config['site_url'] + '/wp-json/hpads/v1/devices/' + str(config['device_id']) + '/playlist', headers={'Authorization': 'Bearer ' + key, 'Accept': 'application/json'})
    try:
        with urllib.request.build_opener(NoRedirect).open(request, timeout=30) as response:
            payload = json.loads(response.read(4 * 1024 * 1024 + 1))
            if payload.get('device_id') != config['device_id']:
                raise ValueError('The device identity could not be verified.')
    except Exception:
        raise ValueError('Could not verify this device. Check its key, enabled status and internet connection.') from None
    with tempfile.TemporaryDirectory(prefix='hive-setup-') as temporary:
        source = unpack(settings, Path(temporary))
        def run(args):
            result = subprocess.run(args, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=180)
            if result.returncode:
                raise ValueError('Setup could not complete. Playback has not been enabled. Review the device installation before retrying.')
        root.mkdir(mode=0o700)
        directory = root / 'config'
        directory.mkdir(parents=True, exist_ok=True)
        os.chmod(directory, 0o700)
        # Exclusive creation prevents replacement if another setup process got here first.
        fd = os.open(directory / 'device.json', os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, 'w') as handle:
            json.dump(config, handle)
        run(['bash', str(source / 'install.sh'), str(root)])
        run(['systemctl', '--user', 'enable', '--now', 'hwads-sync'])
        run(['python3', str(root / 'scripts/hwads_sync.py'), '--root', str(root), '--once'])
        run(['python3', str(root / 'scripts/hwads-control.py'), 'enable', '--root', str(root), '--engine', 'browser'])


def make_server(settings, installer=install):
    token = secrets.token_urlsafe(32)
    state = {'status': 'ready', 'message': ''}
    lock = threading.Lock()

    class Handler(http.server.BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass  # Never record keys, request bodies or setup tokens.

        def send(self, status, data, kind='text/html; charset=utf-8'):
            self.send_response(status)
            self.send_header('Content-Type', kind)
            self.send_header('Cache-Control', 'no-store')
            self.send_header('Referrer-Policy', 'no-referrer')
            self.send_header('Content-Security-Policy', "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'")
            self.end_headers()
            self.wfile.write(data.encode())

        def valid(self):
            return self.headers.get('Host') == '127.0.0.1:' + str(self.server.server_port) and self.path.split('?')[0] in ('/' + token, '/' + token + '/status')

        def do_GET(self):
            if not self.valid():
                return self.send(404, 'Unavailable')
            if self.path == '/' + token + '/status':
                return self.send(200, json.dumps(state), 'application/json')
            title = html.escape(str(settings.get('title', 'Hive device')))
            self.send(200, '''<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Hive device setup</title><style>body{font:18px system-ui;background:#f5f7fa;color:#17212b;margin:0}main{max-width:560px;margin:8vh auto;background:white;padding:32px;border-radius:16px}label,input,button{display:block;box-sizing:border-box;width:100%;font:inherit;margin:14px 0;padding:10px}button{background:#1769aa;color:white;border:0;border-radius:6px}#status{white-space:pre-wrap}</style><main><h1>Set up your Hive device</h1><h2>''' + title + '''</h2><p>This installs Hivertise software on this device. Enter its device key from Hivertise. Existing installations will not be replaced.</p><form><label>Device key<input name="key" type="password" autocomplete="off" required></label><button>Install on this Hive device</button></form><p id="status" role="status"></p></main><script>const form=document.querySelector('form'),status=document.querySelector('#status');let timer;async function poll(){const r=await fetch(location.pathname+'/status');const s=await r.json();status.textContent=s.message;if(s.status==='complete'||s.status==='error'){clearInterval(timer);form.querySelector('button').disabled=s.status==='complete';}}form.onsubmit=async e=>{e.preventDefault();form.querySelector('button').disabled=true;try{const r=await fetch(location.pathname,{method:'POST',body:new URLSearchParams(new FormData(form))});form.reset();if(!r.ok)throw Error('Setup request was refused.');timer=setInterval(poll,1000);await poll();}catch(e){status.textContent=e.message;form.querySelector('button').disabled=false;}};</script>''')

        def do_POST(self):
            origin = 'http://127.0.0.1:' + str(self.server.server_port)
            if not self.valid() or self.path != '/' + token or self.headers.get('Origin') != origin:
                return self.send(403, 'Setup request refused')
            try:
                size = int(self.headers.get('Content-Length', '0'))
            except ValueError:
                return self.send(400, 'Invalid request')
            if not 0 < size < 1024:
                return self.send(400, 'Invalid request')
            values = urllib.parse.parse_qs(self.rfile.read(size).decode())
            key = values.get('key', [''])[0]
            try:
                validate_settings(settings, key)
            except ValueError as error:
                return self.send(400, html.escape(str(error)))
            with lock:
                if state['status'] in ('installing', 'complete'):
                    return self.send(409, 'Setup already started')
                state.update(status='installing', message='Installing. Keep this window open…')
            def work():
                try:
                    installer(settings, key)
                    state.update(status='complete', message='Hive device setup is complete. Return to its Hivertise page to check status and future updates.')
                except Exception as error:
                    # Only explicit setup errors may reach the UI, never arbitrary subprocess/network details.
                    message = str(error) if isinstance(error, ValueError) else 'Setup could not complete. Check the device and download a fresh kit before retrying.'
                    state.update(status='error', message=message)
            threading.Thread(target=work, daemon=True).start()
            self.send(202, 'Setup started')

    server = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Handler)
    return server, 'http://127.0.0.1:' + str(server.server_port) + '/' + token


if __name__ == '__main__':
    settings = json.loads((BASE / 'setup.json').read_text())
    server, url = make_server(settings)
    webbrowser.open(url)
    timer = threading.Timer(1800, server.shutdown)
    timer.daemon = True
    timer.start()
    try:
        server.serve_forever()
    finally:
        server.server_close()
