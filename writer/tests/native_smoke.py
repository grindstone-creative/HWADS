"""Exercise the real GTK UI with synthetic removable drives and export data."""
from pathlib import Path
import os
import tempfile
import threading
from types import SimpleNamespace
import time
from unittest.mock import patch

import gi
gi.require_version('Gtk', '3.0')
gi.require_version('Gdk', '3.0')
from gi.repository import Gdk, Gio, GLib, Gtk

from test_writer import backend, drive, exported
from app import apply_theme, build_window, receipt_details, window_size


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

        def write(node, selected, tv, files, progress, **kwargs):
            if selected['identity'][1] == '3':
                progress('Already up to date', 100)
                return {'unchanged': True, 'receipt': {'content_version': 'abc123', 'written_at': '2026-12-02T12:00:00+00:00'}}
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
        model.stage(exported(), {'label': 'Test batch', 'location': 1, 'devices': {'8': 'TV-01'},
                                 'versions': {'8': {'content_version': '2' * 64, 'export': 'a' * 32, 'sha256': '3' * 64}}})
        model.catalogs = [{'device':8,'content_version':'2'*64,'export_version':'2'*64,'history':[
            {'id':'a'*32,'content_version':'2'*64,'export_version':'2'*64,'created_at':'2026-12-02T12:00:00Z'},
            {'id':'b'*32,'content_version':'1'*64,'export_version':'1'*64,'created_at':'2026-12-01T12:00:00Z'}
        ],'needs_generation':False}]

        app = Gtk.Application(application_id='com.hivertise.UsbWriterTest', flags=Gio.ApplicationFlags.NON_UNIQUE)
        assert app.register()
        apply_theme(Gtk, Gdk)
        small_screen = SimpleNamespace(width=800, height=480)
        assert window_size(small_screen) == (776, 432)
        assert window_size(SimpleNamespace(width=1920, height=1080)) == (1000, 640)
        model.locations[0]['venue_name'] = 'High Pockets with a deliberately long property name for the viewport test' * 3
        window = build_window(Gtk, GLib, model, workarea=small_screen)(app)
        assert 'Verified' in receipt_details({'verified_at': '2026-12-02T12:00:00+00:00'})
        assert '60 files verified' in receipt_details({'written_at': '2026-12-02T12:00:00+00:00', 'file_count': 60})
        until(lambda: window.scroll.get_allocated_width() > 1 and window.layout_width is not None)
        assert window.get_size().width <= 800
        assert window.get_size().height <= 480
        assert window.columns.get_orientation() == Gtk.Orientation.VERTICAL
        assert window.header.get_subtitle() == 'Writer ' + backend.VERSION
        assert not window.scroll.get_overlay_scrolling()
        assert window.scroll.get_vscrollbar().get_visible()
        vertical = window.scroll.get_vadjustment()
        until(lambda: vertical.get_upper() > vertical.get_page_size())
        for key, target in ((Gdk.KEY_End, vertical.get_upper() - vertical.get_page_size()), (Gdk.KEY_Home, 0)):
            assert window.scroll_key(window, SimpleNamespace(state=Gdk.ModifierType.CONTROL_MASK, keyval=key))
            assert abs(vertical.get_value() - target) < 1
        assert window.activity.get_parent() == window.body
        scrollbar = window.scroll.get_hadjustment()
        assert scrollbar.get_upper() <= scrollbar.get_page_size() + 1, 'Long location caused sideways overflow'
        window.resize_columns(window, SimpleNamespace(width=620, height=420))
        assert window.write_row.get_orientation() == Gtk.Orientation.VERTICAL
        window.resize_columns(window, SimpleNamespace(width=1000, height=600))
        assert window.columns.get_orientation() == Gtk.Orientation.HORIZONTAL
        window.resize_columns(window, SimpleNamespace(width=776, height=420))
        assert window.columns.get_orientation() == Gtk.Orientation.VERTICAL
        assert window.status.get_text() == 'No drive connected'
        assert 'On this Writer' in window.export.get_text()
        model.poll()
        until(lambda: window.write.get_sensitive())
        assert window.tv.get_active_id() == '8:latest'
        labels = dict(window.tv.writer_rows)
        assert len(labels) == 2
        assert 'Latest' in labels['8:latest']
        assert '222222222222' in labels['8:latest']
        assert 'Saved' in labels['8:' + 'b' * 32]
        assert '111111111111' in labels['8:' + 'b' * 32]
        assert '222222222222' in window.export.get_text()

        model.connected = True
        window.refresh_scope = ('https://writer.example', 22, 1)
        until(lambda: window.refresh_exports.get_sensitive())
        assert window.refresh_exports.get_label() == 'Check for updates'
        assert not window.download_selected.get_sensitive()
        model.catalogs[0]['needs_generation'] = True
        until(lambda: 'Update available' in window.offer.get_text() and not window.write.get_sensitive())
        assert window.download_selected.get_sensitive()
        model.catalogs[0]['needs_generation'] = False
        until(lambda: window.write.get_sensitive())
        with patch.object(model, 'download') as fetch:
            window.refresh_exports.clicked()
            until(lambda: fetch.call_count == 1)
            fetch.assert_called_once_with()
            until(lambda: window.pending is None)
            window.tv.set_active_id('8:' + 'b' * 32)
            until(lambda: window.download_selected.get_sensitive() and not window.write.get_sensitive())
            assert fetch.call_count == 1
            assert 'Download to use this version' in window.offer.get_text()
            window.download_selected.clicked()
            until(lambda: fetch.call_count == 2)
            fetch.assert_called_with(8, 'b' * 32)
            until(lambda: window.pending is None)
        window.tv.set_active_id('8:latest')
        until(lambda: window.write.get_sensitive())
        captures = os.environ.get('HIVERTISE_WRITER_SCREENSHOTS')
        if captures:
            for suffix, width, height in [('compact', 776, 432), ('desktop', 1000, 640)]:
                window.resize(width, height)
                until(lambda: abs(window.get_size().width - width) < 20)
                vertical.set_value(0)
                for _ in range(4):
                    while GLib.MainContext.default().pending():
                        GLib.MainContext.default().iteration(False)
                    time.sleep(.04)
                frame = Gdk.pixbuf_get_from_window(window.get_window(), 0, 0, *window.get_size())
                frame.savev(str(Path(captures) / ('writer-' + suffix + '.png')), 'png', [], [])
            window.resize(776, 432)


        def dialog_response(response, title, delay=75):
            def send():
                dialog = next((widget for widget in Gtk.Window.list_toplevels() if
                               isinstance(widget, Gtk.Dialog) and widget.get_visible() and widget.get_title() == title), None)
                assert dialog is not None, title
                dialog.response(response)
                return False
            GLib.timeout_add(delay, send)

        dialog_response(Gtk.ResponseType.CANCEL, 'Load USB drive for TV-01')
        window.write.clicked()
        assert not writes
        dialog_response(Gtk.ResponseType.OK, 'Load USB drive for TV-01')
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
        devices['/dev/test'] = drive(label='TV-01', generation='3')
        model.poll()
        until(lambda: window.status.get_text() == 'Already up to date · TV-01')
        assert 'Playlist ID abc123' in window.detail.get_text()
        assert len(writes) == 2
        window.close_requested()
        until(model.closed.is_set)
        until(lambda: not app.get_windows())

    print('Native GTK smoke passed: two-column and compact layouts, export picker, confirmation, TV assignment, progress, up-to-date receipt, automatic authorization and close.')


if __name__ == '__main__':
    main()
