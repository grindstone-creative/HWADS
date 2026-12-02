"""Exercise the real GTK UI with synthetic removable drives and export data."""
from pathlib import Path
import tempfile
import threading
import time
from unittest.mock import patch

import gi
gi.require_version('Gtk', '3.0')
from gi.repository import Gio, GLib, Gtk

from test_writer import backend, drive, exported
from app import build_window


def until(predicate, seconds=5):
    deadline = time.monotonic() + seconds
    context = GLib.MainContext.default()
    while not predicate():
        if time.monotonic() > deadline:
            raise AssertionError('Timed out waiting for the native Writer')
        while context.pending():
            context.iteration(False)
        time.sleep(.02)


def main():
    with tempfile.TemporaryDirectory() as root:
        devices = {'/dev/test': drive(label='TV-01')}
        writes = []
        finished = threading.Event()

        def write(node, _drive, tv, files, progress):
            writes.append((node, tv, list(files)))
            progress('Verifying', 82)
            if not finished.wait(6):
                raise AssertionError('Fixture did not release the worker')
            progress('Verified', 100)

        model = backend.Writer(Path(root), detector=lambda: dict(devices), write=write)
        model.credentials = {'site': 'https://writer.example', 'writer': 22}
        model.locations = [{'id': 1, 'venue_name': 'High Pockets', 'name': 'Memphis'}]
        model.location = 1
        model.devices = {'1': [{'id': 8, 'name': 'Main TV', 'folder': 'TV-01'}]}
        model.stage(exported(), {'label': 'Test batch', 'location': 1})
        model.catalogs=[{'device':8,'history':[{'id':'a'*32,'created_at':'2026-12-02T12:00:00Z'}],'needs_generation':False}]

        app = Gtk.Application(application_id='com.hivertise.UsbWriterTest', flags=Gio.ApplicationFlags.NON_UNIQUE)
        assert app.register()
        window = build_window(Gtk, GLib, model)(app)
        window.resize(700, 480)
        assert window.status.get_text() == 'No drive connected'
        assert 'Test batch' in window.export.get_text()
        model.poll()
        until(lambda: window.write.get_sensitive())
        assert window.tv.get_active_id() == 'TV-01'
        window.device_export.set_active_id('8')
        until(lambda:len(getattr(window.saved_export,'writer_rows',[]))==2)
        assert 'Latest—recommended' in window.saved_export.writer_rows[1][1]


        def dialog_response(response, title, delay=75):
            def send():
                dialog = next((widget for widget in Gtk.Window.list_toplevels() if
                               isinstance(widget, Gtk.Dialog) and widget.get_visible() and widget.get_title() == title), None)
                assert dialog is not None, title
                dialog.response(response)
                return False
            GLib.timeout_add(delay, send)

        dialog_response(Gtk.ResponseType.CANCEL, 'Erase and load TV-01')
        window.write.clicked()
        assert not writes
        dialog_response(Gtk.ResponseType.OK, 'Erase and load TV-01')
        window.write.clicked()
        until(lambda: '82%' in window.progress.get_text() and window.progress.get_visible())
        assert not window.format.get_sensitive()
        finished.set()
        until(lambda: window.status.get_text() == 'Safe to remove · TV-01')
        assert writes == [('/dev/test', 'TV-01', ['001.jpg'])]

        drivespec = devices['/dev/test']
        with patch.object(backend, 'format_drive') as formatter:
            dialog_response(Gtk.ResponseType.CANCEL, 'Erase this drive?')
            window.format.clicked()
            formatter.assert_not_called()
            dialog_response(Gtk.ResponseType.OK, 'Erase this drive?')
            dialog_response(Gtk.ResponseType.OK, 'Assign drive to a TV', delay=180)
            window.format.clicked()
            until(lambda: bool(window.state['result'] and window.state['result'].get('formatted')))
            formatter.assert_called_once_with('/dev/test', drivespec, 'TV-01')
            assert len(writes) == 1

        window.mode.set_active_id('automatic')
        until(lambda: window.state['mode'] == 'automatic' and window.pause.get_visible())
        dialog_response(Gtk.ResponseType.OK, 'Authorize TV-01')
        window.enroll.clicked()
        until(lambda: not window.enroll.get_visible())
        devices.clear()
        model.poll()
        devices['/dev/test'] = drive(label='TV-01', generation='2')
        model.poll()
        until(lambda: window.pause.get_sensitive())
        dialog_response(Gtk.ResponseType.OK, 'Resume automatic writing')
        window.pause.clicked()
        until(lambda: not window.state['paused'])
        model.poll()
        until(lambda: len(writes) == 2 and window.status.get_text() == 'Safe to remove · TV-01')
        model.poll()
        assert len(writes) == 2
        window.close_requested()
        until(model.closed.is_set)
        until(lambda: not app.get_windows())

    print('Native GTK smoke passed: selected export, low-height window, confirmation, formatting and TV assignment, progress, safe removal, automatic authorization and close.')


if __name__ == '__main__':
    main()
