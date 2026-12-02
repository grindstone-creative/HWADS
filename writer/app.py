#!/usr/bin/env python3
"""Native GTK interface for a USB Writer station."""
import os
from pathlib import Path
import sys
import traceback

from backend import Writer, control
from local_content import read_export


def options(combo, rows, preferred=None):
    rows = tuple((str(key), label) for key, label in rows)
    current = combo.get_active_id()
    if getattr(combo, 'writer_rows', None) != rows:
        combo.remove_all()
        for key, label in rows:
            combo.append(key, label)
        combo.writer_rows = rows
    keys = {key for key, _ in rows}
    if str(preferred) in keys:
        combo.set_active_id(str(preferred))
    elif current in keys:
        combo.set_active_id(current)
    elif rows:
        combo.set_active(0)


def build_window(Gtk, GLib, model):
    from concurrent.futures import ThreadPoolExecutor

    class Window(Gtk.ApplicationWindow):
        def __init__(self, application):
            super().__init__(application=application, title='USB Writer')
            self.set_default_size(740, 530)
            self.set_position(Gtk.WindowPosition.CENTER)
            self.executor = ThreadPoolExecutor(max_workers=1, thread_name_prefix='writer-action')
            self.pending = None
            self.snapshot = None
            self.error = ''
            self.closing = False
            self.destroyed = False
            self.refresh_scope = None
            self.setup_shown = False

            header = Gtk.HeaderBar(title='USB Writer', show_close_button=True)
            self.settings_button = self.button('Settings', self.settings)
            header.pack_end(self.settings_button)
            self.connection = Gtk.Label()
            header.pack_start(self.connection)
            self.set_titlebar(header)

            scroll = Gtk.ScrolledWindow()
            scroll.set_policy(Gtk.PolicyType.NEVER, Gtk.PolicyType.AUTOMATIC)
            self.add(scroll)
            body = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=12, margin=14)
            scroll.add(body)

            location, row = self.section(body, 'Property and content')
            self.location = Gtk.ComboBoxText()
            self.location.connect('changed', self.select_location)
            self.add_to(row, self.location, expand=True)
            self.refresh = self.button('Check for export', lambda: self.submit('refresh'))
            self.add_to(row, self.refresh)
            self.device_export = Gtk.ComboBoxText()
            self.device_export.connect('changed',lambda *_:self.render() if not self.rendering else None)
            self.add_to(location,self.device_export)
            self.saved_export = Gtk.ComboBoxText()
            self.add_to(location,self.saved_export)
            self.generate = self.button('Generate updated exports',lambda:self.submit('generate',device=int(self.device_export.get_active_id() or 0)))
            self.add_to(location,self.generate)
            self.export = self.label()
            self.add_to(location, self.export)
            self.offer = self.label()
            self.add_to(location, self.offer)
            row = self.row(location)
            self.download = self.button('Download selected export', lambda: self.submit('download',device=int(self.device_export.get_active_id() or 0),export=self.saved_export.get_active_id() or ''))
            self.import_button = self.button('Open local content…', self.import_content)
            for widget in (self.download, self.import_button):
                self.add_to(row, widget)

            drive, row = self.section(body, 'Drive preparation')
            self.mode = Gtk.ComboBoxText()
            self.mode.set_tooltip_text('Operating mode')
            options(self.mode, [('confirm', 'Detect and confirm'), ('manual', 'Manual'), ('automatic', 'Automatic')])
            self.mode.connect('changed', self.select_mode)
            self.add_to(row, self.mode)
            self.pause = self.button('Resume automatic writing', self.toggle_pause)
            self.add_to(row, self.pause)
            self.status = self.label()
            self.status.get_style_context().add_class('writer-status')
            self.add_to(drive, self.status)
            self.detail = self.label()
            self.add_to(drive, self.detail)
            self.progress = Gtk.ProgressBar(show_text=True)
            self.add_to(drive, self.progress)
            row = self.row(drive)
            self.tv = Gtk.ComboBoxText()
            self.tv.set_tooltip_text('TV content to load')
            self.add_to(row, self.tv, expand=True)
            self.write = self.button('Format and load', self.confirm_write)
            self.write.get_style_context().add_class('suggested-action')
            self.add_to(row, self.write)
            self.format = self.button('Format new drive…', self.confirm_format)
            self.add_to(row, self.format)
            row = self.row(drive)
            self.enroll = self.button('Authorize this drive…', self.confirm_enrollment)
            self.revoke = self.button('Clear authorizations…', self.confirm_revoke)
            self.add_to(row, self.enroll)
            self.add_to(row, self.revoke)
            self.message = self.label()
            self.add_to(body, self.message)
            activity = Gtk.Expander(label='Recent activity')
            self.add_to(body, activity)
            self.history = self.label()
            activity.add(self.history)

            self.rendering = False
            self.state = model.state()
            self.connect('delete-event', self.close_requested)
            self.connect('destroy', self.on_destroy)
            self.show_all()
            self.render()
            GLib.timeout_add(300, self.render)

        @staticmethod
        def label(value=''):
            label = Gtk.Label(label=value, xalign=0, wrap=True, selectable=True)
            label.set_max_width_chars(70)
            return label

        @staticmethod
        def add_to(box, widget, expand=False):
            box.pack_start(widget, expand, expand, 0)

        def row(self, box):
            row = Gtk.Box(spacing=8)
            self.add_to(box, row)
            return row

        def section(self, body, title):
            frame = Gtk.Frame(label=title)
            box = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=8, margin=10)
            frame.add(box)
            self.add_to(body, frame)
            return box, self.row(box)

        @staticmethod
        def button(label, callback):
            button = Gtk.Button(label=label)
            button.connect('clicked', lambda *_: callback())
            return button

        def submit(self, name, **values):
            self.run_job(model.action, name, values)

        def run_job(self, job, *args):
            if self.pending is not None or self.closing:
                return
            self.error = ''
            self.pending = self.executor.submit(job, *args)
            self.render()

        def on_destroy(self, *_):
            self.destroyed = True
            self.executor.shutdown(wait=False)

        def render(self):
            if self.destroyed:
                return False
            if self.pending is not None and self.pending.done():
                error = self.pending.exception()
                if error:
                    self.error = str(error) or 'The operation could not be completed.'
                self.pending = None
            if self.snapshot is not None and self.snapshot.done():
                closed, self.state = self.snapshot.result()
                self.snapshot = None
                if self.closing and closed and not self.state['busy']:
                    self.destroy()
                    return False
            if self.snapshot is None:
                self.snapshot = self.executor.submit(lambda: (model.closed.is_set(), model.state()))
            s = self.state
            self.rendering = True
            blocked = self.pending is not None or s['busy'] or s['network_busy'] or self.closing
            self.connection.set_text('Connected' if s['connected'] else 'Offline')
            locations = [(x['id'], x['venue_name'] + ' / ' + x['name']) for x in s['locations']]
            options(self.location, locations, s['location'])
            self.location.set_sensitive(bool(locations) and not blocked)
            self.mode.set_active_id(s['mode'])
            self.mode.set_sensitive(not blocked)
            self.pause.set_visible(s['mode'] == 'automatic')
            self.pause.set_label('Resume automatic writing' if s['paused'] else 'Pause automatic writing')
            self.pause.set_sensitive(not blocked and (bool(s['folders']) or not s['paused']))
            options(self.device_export,[('0','All TVs at this property')]+[(str(x['id']),x['name']) for x in s['devices']])
            chosen=self.device_export.get_active_id() or '0'
            catalog=next((x for x in s.get('catalogs',[]) if str(x['device'])==chosen),None)
            versions=(catalog or {}).get('history',[])
            from datetime import datetime
            choices=[('','Latest—recommended')]+[(x['id'],datetime.fromisoformat(x['created_at'].replace('Z','+00:00')).astimezone().strftime('%b %d, %Y %I:%M %p')+(' · Latest—recommended' if n==0 else '')) for n,x in enumerate(versions)]
            options(self.saved_export,choices)
            self.device_export.set_sensitive(not blocked and bool(s['devices']))
            self.saved_export.set_sensitive(not blocked and bool(versions))
            self.generate.set_sensitive(not blocked and s['connected'] and bool(s['devices']))
            content = s['content']
            self.export.set_text(('Selected: ' + str(content['label']) + ' · ' + ', '.join(s['folders']) + ' · Available offline')
                                 if content else 'No export selected. Check Hivertise or open local content.')
            self.offer.set_visible(bool(s['available']))
            self.offer.set_text((catalog or {}).get('error') or ('Changes available. Generate an updated export.' if (catalog or {}).get('needs_generation') else 'Saved exports are ready to download.'))
            self.download.set_visible(bool(s['available']))
            self.download.set_sensitive(s['connected'] and not blocked and (bool(versions) if chosen!='0' else all(x.get('history') for x in s.get('catalogs',[]))))
            self.refresh.set_sensitive(bool(s['location']) and not blocked)
            self.import_button.set_sensitive(not blocked and (s['mode'] != 'automatic' or s['paused']))
            self.settings_button.set_sensitive(not blocked)

            drives = s['drives']
            d = self.drive = drives[0] if len(drives) == 1 else None
            self.progress.set_visible(s['busy'])
            self.progress.set_fraction(s['percent'] / 100)
            self.progress.set_text(s['phase'] + ' · ' + str(s['percent']) + '%')
            result = s['result']
            if s['busy']:
                title, detail = 'Preparing drive', 'Keep it connected until the operation finishes.'
            elif result and d:
                title = 'Safe to remove · ' + result['tv'] if result['success'] else 'Drive preparation failed'
                detail = result['message']
            elif d:
                title = 'New drive detected' if d['blank'] else d['label'] + ' detected'
                detail = self.drive_name(d)
            elif drives:
                title, detail = 'Multiple drives connected', 'Leave only the drive you want to prepare connected.'
            else:
                title, detail = 'No drive connected', 'Insert a TV drive to continue.'
            self.status.set_text(title)
            self.detail.set_text(detail)
            context = self.status.get_style_context()
            for style, on in [('writer-success', bool(result and d and result['success'] and not s['busy'])),
                              ('writer-error', bool(result and d and not result['success'] and not s['busy']))]:
                (context.add_class if on else context.remove_class)(style)

            label = d['label'] if d else None
            folders = s['folders']
            match = s['mode'] != 'manual' and label in folders
            if getattr(self, 'last_drive', None) != (d['identity'] if d else None):
                self.last_drive = d['identity'] if d else None
                preferred = label
            else:
                preferred = label if match else None
            options(self.tv, [(key, key + ' · ' + str(n) + ' images') for key, n in folders.items()], preferred)
            self.tv.set_sensitive(bool(d and not d['blank'] and folders) and not match and not blocked)
            can_prepare = bool(d and not blocked and (s['mode'] != 'automatic' or s['paused']))
            self.write.set_sensitive(can_prepare and not d['blank'] and bool(folders))
            self.format.set_sensitive(can_prepare)
            self.enroll.set_visible(bool(d and not d['enrolled'] and s['mode'] == 'automatic'))
            self.enroll.set_sensitive(bool(can_prepare and d['can_enroll'] and label in folders))
            self.revoke.set_visible(s['mode'] == 'automatic')
            self.revoke.set_sensitive(not blocked)
            error = self.error or s['error'] or s['connection_error']
            self.message.set_text(error or s['notice'] or '')
            self.message.set_visible(bool(error or s['notice']))
            self.history.set_text('\n'.join(f"{x['time']}  {x['tv']}  {x['message']}" for x in s['history'])
                                  or 'Prepared drives will appear here.')
            self.rendering = False
            if s['setup'] and not self.setup_shown:
                self.setup_shown = True
                GLib.idle_add(self.open_setup)
            scope = (s['site'], s['writer'], s['location'])
            if s['connected'] and s['location'] and not blocked and self.refresh_scope != scope:
                self.refresh_scope = scope
                self.submit('refresh')
            return True

        def open_setup(self):
            self.settings()
            return False

        def select_location(self, combo):
            selected = combo.get_active_id()
            if not self.rendering and selected and int(selected) != self.state['location']:
                self.submit('location', location=int(selected))

        def select_mode(self, combo):
            mode = combo.get_active_id()
            if not self.rendering and mode and mode != self.state['mode']:
                self.submit('mode', mode=mode)

        def dialog(self, title, accept):
            box = Gtk.Dialog(title=title, transient_for=self, modal=True, destroy_with_parent=True)
            box.add_buttons('Cancel', Gtk.ResponseType.CANCEL, accept, Gtk.ResponseType.OK)
            content = box.get_content_area()
            content.set_border_width(12)
            content.set_spacing(8)
            return box, content

        def confirm(self, title, detail, accept):
            box, content = self.dialog(title, accept)
            self.add_to(content, self.label(detail))
            box.show_all()
            answer = box.run() == Gtk.ResponseType.OK
            box.destroy()
            return answer

        @staticmethod
        def drive_name(drive):
            return '{} · {:.1f} GB'.format(drive['label'], drive['bytes'] / 1e9)

        @staticmethod
        def drive_target(drive):
            return {'node': drive['node'], 'identity': drive['identity']}

        def settings(self):
            box, content = self.dialog('Connect USB Writer', 'Connect')
            entries = {}
            for key, title in [('site', 'Hivertise site URL'), ('writer', 'Writer ID'), ('key', 'Writer key')]:
                entry = Gtk.Entry(text=str(self.state.get(key) or ''), visibility=key != 'key')
                label = Gtk.Label.new_with_mnemonic('_' + title)
                label.set_xalign(0)
                label.set_mnemonic_widget(entry)
                self.add_to(content, label)
                self.add_to(content, entry)
                entries[key] = entry
            if self.state['site']:
                entries['key'].set_placeholder_text('Leave blank to keep the saved key')
            self.add_to(content, self.label('USB Writer saves a successful connection for future use.'))
            box.show_all()
            if box.run() == Gtk.ResponseType.OK:
                self.submit('connect', **{key: entry.get_text() for key, entry in entries.items()})
            box.destroy()

        def toggle_pause(self):
            resume = self.state['paused']
            if not resume or self.confirm('Resume automatic writing',
                                          'Authorized drives can be erased and loaded as soon as they are detected.',
                                          'Resume'):
                self.submit('pause', paused=not resume)

        def confirm_enrollment(self):
            d = self.drive
            if self.confirm('Authorize ' + d['label'], 'Allow automatic erasure and loading for this USB drive?', 'Authorize'):
                self.submit('enroll', **self.drive_target(d))

        def confirm_revoke(self):
            if self.confirm('Clear drive authorizations', 'This pauses automatic writing and clears all saved drive authorizations.', 'Clear'):
                self.submit('revoke')

        def confirm_write(self):
            d, tv = self.drive, self.tv.get_active_id()
            if d and tv and self.confirm('Erase and load ' + tv,
                                         'Erase all contents of ' + self.drive_name(d) + '? The Writer will load and verify '
                                         + str(self.state['folders'][tv]) + ' images.', 'Erase and load'):
                self.submit('write', tv=tv, confirmed=True, **self.drive_target(d))

        def confirm_format(self):
            d = self.drive
            devices = self.state['devices']
            if not devices:
                self.error = 'No TVs listed for this property. Check for an export to refresh the device list.'
                self.render()
                return
            if not self.confirm('Erase this drive?', 'Formatting will erase all contents of ' + self.drive_name(d) + '.', 'Continue'):
                return
            box, content = self.dialog('Assign drive to a TV', 'Erase and format')
            device = Gtk.ComboBoxText()
            choice = Gtk.ComboBoxText()
            labels = {x['id']: x.get('folder') for x in devices}
            options(device, [(x['id'], x['name']) for x in devices])

            def assign(*_):
                device_id = int(device.get_active_id())
                fixed = labels[device_id]
                free = [f'TV-{slot:02}' for slot in range(1, 100) if f'TV-{slot:02}' not in labels.values()]
                options(choice, [(key, key) for key in ([fixed] if fixed else free)])
                choice.set_sensitive(not fixed)
                box.set_response_sensitive(Gtk.ResponseType.OK, bool(choice.get_active_id()))

            device.connect('changed', assign)
            self.add_to(content, self.label(self.drive_name(d) + ' · ' + self.state['location_label']))
            self.add_to(content, device)
            self.add_to(content, choice)
            self.add_to(content, self.label('This prepares a FAT32 drive. Use Format and load when you are ready to copy ads.'))
            box.show_all()
            assign()
            if box.run() == Gtk.ResponseType.OK:
                self.submit('format', device=int(device.get_active_id()), tv=choice.get_active_id(),
                            confirmed=True, **self.drive_target(d))
            box.destroy()

        def import_content(self):
            dialog, content = self.dialog('Open local content', 'Choose files')
            kind = Gtk.ComboBoxText()
            tv = Gtk.ComboBoxText()
            options(kind, [('zip', 'Hivertise export ZIP'), ('folder', 'Prepared TV folder'), ('images', 'JPEGs for one TV')])
            options(tv, [(f'TV-{n:02}', f'TV-{n:02}') for n in range(1, 100)])
            self.add_to(content, kind)
            self.add_to(content, tv)
            kind.connect('changed', lambda widget: tv.set_sensitive(widget.get_active_id() == 'images'))
            tv.set_sensitive(False)
            self.add_to(content, self.label('Loose JPEGs are loaded in filename order.'))
            dialog.show_all()
            response, selection, label = dialog.run(), kind.get_active_id(), tv.get_active_id()
            dialog.destroy()
            if response != Gtk.ResponseType.OK:
                return
            picker = Gtk.FileChooserNative.new('Choose local content', self,
                       Gtk.FileChooserAction.SELECT_FOLDER if selection == 'folder' else Gtk.FileChooserAction.OPEN,
                       'Open', 'Cancel')
            picker.set_select_multiple(selection == 'images')
            picker.set_local_only(True)
            if selection != 'folder':
                file_filter = Gtk.FileFilter()
                file_filter.set_name('Hivertise ZIP' if selection == 'zip' else 'JPEG images')
                file_filter.add_mime_type('application/zip' if selection == 'zip' else 'image/jpeg')
                picker.add_filter(file_filter)
            if picker.run() == Gtk.ResponseType.ACCEPT:
                paths = picker.get_filenames()
                location = self.state['location']
                self.run_job(model.import_export, lambda: read_export(selection, paths, label), location)
            picker.destroy()

        def close_requested(self, *_):
            if self.closing:
                return True
            if self.state['busy'] and not self.confirm('Drive preparation in progress',
                                                          'Keep the drive connected. The window can close after the operation finishes.',
                                                          'Finish and close'):
                return True
            self.closing = True
            self.executor.submit(model.action, 'close', {})
            self.render()
            return True

    return Window


def main():
    if os.geteuid() == 0:
        raise SystemExit('Open USB Writer as your normal desktop account.')
    import gi
    gi.require_version('Gtk', '3.0')
    from gi.repository import Gdk, Gio, GLib, Gtk

    app = Gtk.Application(application_id='com.hivertise.UsbWriter', flags=Gio.ApplicationFlags.FLAGS_NONE)

    def activate(application):
        if application.get_active_window():
            application.get_active_window().present()
            return
        Gtk.Settings.get_default().set_property('gtk-application-prefer-dark-theme', True)
        css = Gtk.CssProvider()
        css.load_from_data(b'.writer-status { font-weight: bold; font-size: 1.4em; }'
                           b'.writer-success { color: #65ca91; } .writer-error { color: #ef8a84; }')
        Gtk.StyleContext.add_provider_for_screen(Gdk.Screen.get_default(), css, Gtk.STYLE_PROVIDER_PRIORITY_APPLICATION)
        build_window(Gtk, GLib, model)(application)
        from threading import Thread
        Thread(target=model.loop, daemon=True).start()
        if model.connection:
            model.connect()

    # Gtk.Application raises an existing native window. The older launcher
    # shares this lock but has a different window lifecycle.
    app.register()
    if app.get_is_remote():
        app.activate()
        return 0
    with control.lock('desktop', wait=False) as acquired:
        if not acquired:
            dialog = Gtk.MessageDialog(message_type=Gtk.MessageType.INFO, buttons=Gtk.ButtonsType.CLOSE,
                                       text='USB Writer is already open.')
            dialog.run()
            dialog.destroy()
            return 0
        model = Writer()
        app.connect('activate', activate)
        return app.run(sys.argv)


if __name__ == '__main__':
    try:
        sys.exit(main())
    except Exception:
        root = Path(control.ROOT)
        root.mkdir(parents=True, exist_ok=True, mode=0o700)
        with open(root / 'startup.log', 'w', opener=lambda path, flags: os.open(path, flags, 0o600)) as log:
            traceback.print_exc(file=log)
        raise
