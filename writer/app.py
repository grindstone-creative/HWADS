#!/usr/bin/env python3
"""Loopback-only Writer application. No credentials or device paths are exposed remotely."""
import argparse
import hmac
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
from pathlib import Path
import secrets
import shutil
import signal
import subprocess
import threading
import time
from urllib.parse import urlsplit
from backend import Writer

ASSETS = Path(__file__).resolve().parent / 'assets'


def server_for(model, port=0):
    token = secrets.token_urlsafe(32)
    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass
        def send(self, code, body, kind='application/json'):
            if not isinstance(body, bytes):
                body = json.dumps(body).encode()
            self.send_response(code)
            self.send_header('Content-Type', kind)
            self.send_header('Content-Length', str(len(body)))
            self.send_header('Cache-Control', 'no-store')
            self.send_header('X-Content-Type-Options', 'nosniff')
            self.send_header('X-Frame-Options', 'DENY')
            self.send_header('Referrer-Policy', 'no-referrer')
            self.send_header('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'")
            self.end_headers()
            self.wfile.write(body)
        def allowed(self):
            return self.headers.get('Host') == self.server.authority and hmac.compare_digest(self.headers.get('X-Writer-Token', ''), token)
        def do_GET(self):
            path = urlsplit(self.path).path
            if self.headers.get('Host') != self.server.authority:
                return self.send(403, {'error': 'Unavailable'})
            if path == '/state':
                return self.send(200, model.state()) if self.allowed() else self.send(403, {'error': 'Unavailable'})
            files = {'/': ('index.html', 'text/html; charset=utf-8'), '/app.js': ('app.js', 'text/javascript'), '/app.css': ('app.css', 'text/css')}
            if path not in files:
                return self.send(404, {'error': 'Unavailable'})
            name, kind = files[path]
            body = (ASSETS / name).read_bytes()
            if name == 'index.html':
                body = body.replace(b'__TOKEN__', token.encode())
            self.send(200, body, kind)
        def do_POST(self):
            if not self.allowed() or self.headers.get('Origin') != 'http://' + self.server.authority:
                return self.send(403, {'error': 'Unavailable'})
            try:
                size = int(self.headers.get('Content-Length', '0'))
                limit = 250 * 1024 * 1024 if self.path == '/upload' else 8192
                if not 0 < size <= limit:
                    return self.send(413, {'error': 'File or request is too large.'})
                self.connection.settimeout(60)
                raw = self.rfile.read(size)
                if len(raw) != size:
                    raise ValueError('The transfer was interrupted. Choose the file again.')
                if self.path == '/upload':
                    model.stage(raw, {'label': 'Local export', 'location': model.location})
                elif self.path == '/action':
                    data = json.loads(raw)
                    model.action(data.pop('action'), data)
                else:
                    return self.send(404, {'error': 'Unavailable'})
                self.send(200, {'ok': True})
            except (ValueError, OSError, KeyError, TypeError, RuntimeError) as error:
                self.send(400, {'error': str(error)})
            except Exception:
                self.send(400, {'error': 'The operation could not be completed. Check the selected content and try again.'})
    server = ThreadingHTTPServer(('127.0.0.1', port), Handler)
    server.daemon_threads = True
    server.authority = '127.0.0.1:' + str(server.server_port)
    return server, token


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--serve', action='store_true', help='Keep the local application server open for development')
    parser.add_argument('--port', type=int, default=0)
    args = parser.parse_args()
    if os.geteuid() == 0:
        raise SystemExit('Open the Writer as your normal desktop account.')
    model = Writer()
    # Shared user lock prevents two application windows competing for drives.
    from backend import control
    with control.lock('desktop', wait=False) as acquired:
        if not acquired:
            subprocess.run(['zenity', '--info', '--text=USB Writer is already open.'], check=False)
            return
        server, _ = server_for(model, args.port)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        threading.Thread(target=model.loop, daemon=True).start()
        if model.connection:
            model.connect()
        url = 'http://' + server.authority
        if args.serve:
            print(url, flush=True)
            try:
                while True:
                    time.sleep(1)
            except KeyboardInterrupt:
                pass
        else:
            if not os.environ.get('DISPLAY') and not os.environ.get('WAYLAND_DISPLAY'):
                raise SystemExit('Open USB Writer from the station desktop. This terminal has no desktop display connection.')
            executable = next((shutil.which(x) for x in ('chromium', 'chromium-browser', 'google-chrome') if shutil.which(x)), None)
            if not executable:
                raise SystemExit('Writer setup is incomplete. Reinstall the Writer application.')
            # A separate profile keeps the window lifecycle independent of other apps.
            launch_path = model.root / 'startup.log'
            launch_log = launch_path.open('w')
            os.chmod(launch_path, 0o600)
            process = subprocess.Popen([executable, '--app=' + url, '--no-first-run', '--no-default-browser-check',
                                        '--user-data-dir=' + str(model.root / 'app-profile'), '--start-maximized'],
                                       stdout=launch_log, stderr=launch_log)
            while process.poll() is None and not model.closed.wait(.25):
                pass
            launch_log.close()
            if process.poll() not in (None, 0) and not model.closed.is_set():
                message = 'USB Writer could not open. Reopen it from the station desktop. Startup details are saved in ' + str(launch_path)
                print(message, file=__import__('sys').stderr)
                subprocess.run(['zenity','--error','--title=USB Writer','--text='+message],check=False)
        # Stop detection before waiting, so a second insertion cannot start
        # another job after the native window has been closed.
        model.paused = True
        model.closed.set()
        # Closing a window must not interrupt an in-progress write.
        while model.busy:
            time.sleep(.25)
        model.closed.set()
        if not args.serve and process.poll() is None:
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
        server.shutdown()
        server.server_close()


if __name__ == '__main__':
    main()
