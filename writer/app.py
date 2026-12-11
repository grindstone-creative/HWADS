#!/usr/bin/env python3
"""Native GTK interface for a USB Writer station."""
from datetime import datetime
import os
from pathlib import Path
import sys
import traceback

from backend import VERSION, Writer, control
from local_content import read_export



def short_playlist_id(record, field='published_playlists'):
    value = (record or {}).get('content_version')
    return value[:12] if isinstance(value, str) else ''


def playlist_label(label, record):
    identifier = short_playlist_id(record)
    if not identifier:
        return label
    # Put the operator-facing ID first so GTK's end ellipsis never hides it.
    head, separator, detail = label.partition(' · ')
    return f'{head} · {identifier}' + (f' · {detail}' if separator else '')


def writer_choice_id(device, export='latest'):
    return f'{int(device)}:{export or "latest"}'


def parse_writer_choice(value):
    value = str(value or '')
    if value.startswith('local:'):
        return 'local', 0, value[6:]
    device, export = value.split(':', 1)
    return 'website', int(device), export or 'latest'


def receipt_details(receipt):
    if not receipt:
        return ''
    version = receipt.get('content_version')
    export=receipt.get('installed_export_id') or receipt.get('export')
    export_id=str(export)[:12] if export else ''
    version_text=short_playlist_id(receipt) or (version[:12] if isinstance(version,str) and version else '')
    label = ('Export '+export_id+' · ' if export_id else '') + ('Playlist ID '+version_text if version_text else str(receipt.get('label') or ''))
    details = [''.join(c for c in label[:160] if c.isprintable())] if isinstance(label, str) and label else []
    recorded = bool(receipt.get('written_at'))
    try:
        timestamp = receipt.get('written_at') or receipt.get('verified_at') or ''
        moment = datetime.fromisoformat(timestamp).astimezone()
        details.append(moment.strftime(('Written' if recorded else 'Verified') + ' %b %d, %Y at %I:%M %p'))
    except (ValueError, TypeError, OverflowError, OSError):
        pass
    if recorded and isinstance(receipt.get('file_count'), int):
        details.append(f"{receipt['file_count']} files verified")
    return ' · '.join(details)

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


def apply_theme(Gtk, Gdk):
    Gtk.Settings.get_default().set_property('gtk-application-prefer-dark-theme', True)
    provider = Gtk.CssProvider()
    provider.load_from_data(b"""
        .writer-window { background-color: #12161d; color: #f0f2f8; }
        .writer-header { background-image: none; background-color: #181d27; color: #f0f2f8; }
        .writer-card { background-color: #1a202b; border: 1px solid #384458; border-radius: 9px; padding: 12px; }
        .writer-title { font-size: 1.15em; font-weight: bold; }
        .writer-status { font-size: 1.6em; font-weight: bold; }
        .writer-compact .writer-card { padding: 8px; }
        .writer-compact .writer-status { font-size: 1.3em; }
        .writer-window scrollbar.vertical trough { background-color: #252c39; }
        .writer-window scrollbar.vertical slider { background-color: #697589; min-width: 10px; }
        .writer-window scrollbar.vertical slider:hover { background-color: #8b98ac; }
        .writer-muted { color: #b3bed1; }
        .writer-success { color: #82dda9; }
        .writer-error { color: #ff9c97; }
        .writer-message { background-color: #28243b; border: 1px solid #4a4362; border-radius: 7px; padding: 8px 10px; }
        .writer-window button { background-image: none; background-color: #252c39; color: #f0f2f8;
            border-color: #475269; box-shadow: none; text-shadow: none; }
        .writer-window button:hover { background-color: #343e50; }
        .writer-window button:disabled { background-color: #202631; color: #9aa5b8; }
        .writer-window button.writer-primary { background-image: none; background-color: #715be5;
            color: #fff; border-color: #8c78ff; box-shadow: none; text-shadow: none; }
        .writer-window button.writer-primary:hover { background-color: #806bec; }
        .writer-window button.writer-primary:disabled { background-color: #343049; border-color: #48405d; color: #b4abd0; }
    """)
    Gtk.StyleContext.add_provider_for_screen(Gdk.Screen.get_default(), provider, Gtk.STYLE_PROVIDER_PRIORITY_APPLICATION)


def window_size(workarea):
    if workarea is None:
        return 800, 450
    return min(1000, max(240, workarea.width - 24)), min(640, max(180, workarea.height - 48))


def build_window(Gtk, GLib, model, workarea=None):
    from concurrent.futures import ThreadPoolExecutor
    from gi.repository import Gdk, Pango

    class Window(Gtk.ApplicationWindow):
        def __init__(self, application):
            super().__init__(application=application, title='USB Writer')
            self.set_default_size(*window_size(workarea))
            self.get_style_context().add_class('writer-window')
            self.set_position(Gtk.WindowPosition.CENTER)
            self.executor = ThreadPoolExecutor(max_workers=1, thread_name_prefix='writer-action')
            self.pending = None
            self.snapshot = None
            self.error = ''
            self.closing = False
            self.destroyed = False
            self.refresh_scope = None
            self.setup_shown = False

            self.header = header = Gtk.HeaderBar(title='USB Writer', subtitle='Writer ' + VERSION,
                                                show_close_button=True)
            header.get_style_context().add_class('writer-header')
            self.settings_button = self.button('Settings', self.settings)
            header.pack_end(self.settings_button)
            self.connection = Gtk.Label()
            self.set_titlebar(header)

            self.scroll = scroll = Gtk.ScrolledWindow()
            scroll.set_policy(Gtk.PolicyType.AUTOMATIC, Gtk.PolicyType.ALWAYS)
            scroll.set_overlay_scrolling(False)
            scroll.set_propagate_natural_height(False)
            self.add(scroll)
            self.connect('key-press-event', self.scroll_key)
            self.body = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=12, margin=14)
            body = self.body
            scroll.add(body)

            property_row = self.row(body)
            self.location = self.picker()
            self.location.set_tooltip_text('Select a property')
            self.location.connect('changed', self.select_location)
            self.add_to(property_row, self.location, expand=True)
            self.add_to(property_row, self.connection)
            self.refresh_exports = self.button('Check for updates', lambda: self.submit('check_updates'))
            self.refresh_exports.set_tooltip_text('Download the latest playlist for every TV at this property.')
            self.add_to(property_row, self.refresh_exports)

            self.message = self.label()
            self.message.get_style_context().add_class('writer-message')
            self.add_to(body, self.message)

            self.columns = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=12)
            self.drive_column = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=8)
            self.exports_column = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=8)
            self.add_to(self.columns, self.drive_column, expand=True)
            self.add_to(self.columns, self.exports_column)
            self.add_to(body, self.columns)

            location = self.section(self.exports_column, 'Playlists')
            self.offer = self.label()
            self.offer.get_style_context().add_class('writer-muted')
            self.add_to(location, self.offer)
            self.export = self.label()
            self.add_to(location, self.export)
            self.import_button = self.button('Choose local files…', self.import_content)
            self.add_to(location, self.import_button)

            banner = self.section(self.drive_column)
            self.drive_icon = Gtk.Image.new_from_icon_name('drive-removable-media-symbolic', Gtk.IconSize.DIALOG)
            self.drive_icon.get_style_context().add_class('writer-muted')
            self.add_to(banner, self.drive_icon)
            self.status = self.label()
            self.status.set_xalign(.5)
            self.status.set_justify(Gtk.Justification.CENTER)
            self.status.get_style_context().add_class('writer-status')
            self.add_to(banner, self.status)
            self.detail = self.label()
            self.detail.set_xalign(.5)
            self.detail.set_justify(Gtk.Justification.CENTER)
            self.detail.get_style_context().add_class('writer-muted')
            self.add_to(banner, self.detail)
            self.progress = Gtk.ProgressBar(show_text=True)
            self.add_to(banner, self.progress)

            drive = self.section(self.drive_column, 'Operating mode')
            self.mode_row = row = self.row(drive)
            self.mode = self.picker()
            self.mode.set_tooltip_text('Operating mode')
            options(self.mode, [('confirm', 'Detect and confirm'), ('manual', 'Manual'), ('automatic', 'Automatic')])
            self.mode.connect('changed', self.select_mode)
            self.add_to(row, self.mode)
            self.pause = self.button('Resume automatic writing', self.toggle_pause)
            self.add_to(row, self.pause)
            self.write_row = row = self.row(drive)
            self.tv = self.picker()
            self.tv.set_tooltip_text('Choose a TV and playlist version to download or load onto a USB drive.')
            self.tv.connect('changed', self.select_write_choice)
            self.add_to(row, self.tv, expand=True)
            self.write = self.button('Load USB drive…', self.confirm_write)
            self.write.get_style_context().add_class('writer-primary')
            self.add_to(row, self.write)
            self.format = self.button('Format USB drive…', self.confirm_format)
            self.add_to(row, self.format)
            self.download_selected = self.button('Download selected playlist', self.download_write_choice)
            self.download_selected.set_halign(Gtk.Align.START)
            self.add_to(drive, self.download_selected)
            self.authorization_row = row = self.row(drive)
            self.enroll = self.button('Authorize this drive…', self.confirm_enrollment)
            self.revoke = self.button('Clear authorizations…', self.confirm_revoke)
            self.add_to(row, self.enroll)
            self.add_to(row, self.revoke)
            self.activity = activity = Gtk.Expander(label='Recent activity')
            activity.get_style_context().add_class('writer-card')
            self.add_to(body, activity)
            self.history = self.label()
            activity.add(self.history)

            self.layout_width = None
            scroll.connect('size-allocate', self.resize_columns)
            self.rendering = False
            self.state = model.state()
            self.connect('delete-event', self.close_requested)
            self.connect('destroy', self.on_destroy)
            self.show_all()
            self.render()
            GLib.timeout_add(300, self.render)

        @staticmethod
        def picker():
            combo = Gtk.ComboBoxText()
            for renderer in combo.get_cells():
                renderer.set_property('ellipsize', Pango.EllipsizeMode.END)
                renderer.set_property('width-chars', 10)
                renderer.set_property('max-width-chars', 34)
            return combo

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

        def section(self, body, title=None):
            box = Gtk.Box(orientation=Gtk.Orientation.VERTICAL, spacing=8)
            box.get_style_context().add_class('writer-card')
            self.add_to(body, box)
            if title:
                label = Gtk.Label(label=title, xalign=0)
                label.get_style_context().add_class('writer-title')
                self.add_to(box, label)
            return box

        def scroll_key(self, _widget, event):
            if not event.state & Gdk.ModifierType.CONTROL_MASK:
                return False
            if event.keyval not in (Gdk.KEY_Home, Gdk.KEY_End):
                return False
            adjustment = self.scroll.get_vadjustment()
            edge = adjustment.get_lower() if event.keyval == Gdk.KEY_Home else adjustment.get_upper() - adjustment.get_page_size()
            adjustment.set_value(edge)
            return True

        def resize_columns(self, _widget, size):
            # The viewport can temporarily contain its children's old minimum
            # width. Use the scroller allocation so a narrow window can recover.
            wide = size.width >= 960
            narrow = size.width < 700
            compact = narrow or size.height < 500
            if self.layout_width == (wide, narrow, compact):
                return
            self.layout_width = (wide, narrow, compact)
            self.columns.set_orientation(Gtk.Orientation.HORIZONTAL if wide else Gtk.Orientation.VERTICAL)
            self.exports_column.set_size_request(320 if wide else -1, -1)
            self.columns.set_child_packing(self.drive_column, wide, True, 0, Gtk.PackType.START)
            self.body.set_spacing(8 if compact else 12)
            self.body.set_margin_start(8 if compact else 14)
            self.body.set_margin_end(8 if compact else 14)
            self.body.set_margin_top(8 if compact else 14)
            self.body.set_margin_bottom(8 if compact else 14)
            self.drive_icon.set_pixel_size(24 if compact else 40)
            context = self.get_style_context()
            (context.add_class if compact else context.remove_class)('writer-compact')
            for row in (self.mode_row, self.write_row, self.authorization_row):
                row.set_orientation(Gtk.Orientation.VERTICAL if narrow else Gtk.Orientation.HORIZONTAL)

        @staticmethod
        def export_date(row):
            try:
                return datetime.fromisoformat(row['created_at'].replace('Z', '+00:00')).astimezone().strftime('%b %d, %Y at %I:%M %p')
            except (KeyError, ValueError, TypeError, OverflowError, OSError):
                return 'Saved export'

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
            self.connection.set_text('● Connected' if s['connected'] else 'Offline')
            context = self.connection.get_style_context()
            (context.add_class if s['connected'] else context.remove_class)('writer-success')
            locations = [(x['id'], x['venue_name'] + ' / ' + x['name']) for x in s['locations']]
            options(self.location, locations, s['location'])
            self.location.set_sensitive(bool(locations) and not blocked)
            self.mode.set_active_id(s['mode'])
            self.mode.set_sensitive(not blocked)
            self.pause.set_visible(s['mode'] == 'automatic')
            self.pause.set_label('Resume automatic writing' if s['paused'] else 'Pause automatic writing')
            self.pause.set_sensitive(not blocked and (bool(s['folders']) or not s['paused']))
            catalogs = {str(row['device']): row for row in s['catalogs']}
            choices = []
            selected_exports = s.get('selected_exports', {})
            for device in s['devices']:
                device_id = str(device['id'])
                catalog_row = catalogs.get(device_id) or {}
                history = (catalog_row.get('history') or [])[:5]
                label = device.get('folder') or device['name']
                current_saved = bool(history and not catalog_row.get('needs_generation') and
                                     history[0].get('export_version') and
                                     history[0].get('export_version') == catalog_row.get('export_version'))
                if current_saved:
                    latest = history[0]
                    latest_key = writer_choice_id(device['id'])
                    choices.append((latest_key, playlist_label(
                        f'{label} · Latest · {self.export_date(latest)}', latest)))
                    older_rows = history[1:5]
                else:
                    latest_key = writer_choice_id(device['id'])
                    choices.append((latest_key, playlist_label(
                        f'{label} · Latest published', catalog_row)))
                    older_rows = history
                for row in (() if s['mode'] == 'automatic' else older_rows):
                    choices.append((writer_choice_id(device['id'], row['id']),
                                    playlist_label(f'{label} · {self.export_date(row)} · Saved', row)))
            # Keep locally imported content available in the same control.
            local_devices = (s.get('content') or {}).get('devices', {})
            local_versions = (s.get('content') or {}).get('versions', {})
            for device_id, folder in local_devices.items():
                if not (local_versions.get(device_id) or {}).get('export') and folder in s['folders']:
                    choices.append((f'local:{folder}', f'{folder} · Local files'))
            selected_device = int(s.get('selected_device', 0) or 0)
            drive_identity = s['drives'][0]['identity'] if len(s['drives']) == 1 else None
            if drive_identity != getattr(self, 'last_drive_identity', None):
                self.last_drive_identity = drive_identity
                drive_label = s['drives'][0].get('label') if drive_identity is not None else None
                self.detected_device = next((int(device['id']) for device in s['devices']
                                             if (device.get('folder') or device.get('name')) == drive_label), 0)
            selected_device = getattr(self, 'detected_device', None) or selected_device
            preferred_export = selected_exports.get(str(selected_device), 'latest') if selected_device else 'latest'
            preferred_choice = f'local:{s.get("selected_local", "")}' if s.get('selected_local') else ''
            if not preferred_choice:
                preferred_choice = writer_choice_id(selected_device, preferred_export) if selected_device else ''
            if preferred_export != 'latest' and selected_device:
                selected_catalog = catalogs.get(str(selected_device), {})
                latest = (selected_catalog.get('history') or [{}])[0]
                if latest.get('id') == preferred_export and not selected_catalog.get('needs_generation'):
                    preferred_choice = writer_choice_id(selected_device)
            if preferred_choice not in [key for key, _ in choices]:
                preferred_choice = next((key for key, _ in choices if key.startswith(f'{selected_device}:')),
                                        choices[0][0] if choices else None)
            options(self.tv, choices, preferred_choice)
            source_type, selected_device, selected_export = parse_writer_choice(self.tv.get_active_id()) if self.tv.get_active_id() else ('website', 0, 'latest')
            chosen = str(selected_device)
            catalog = catalogs.get(chosen)
            selected_row = next((row for row in (catalog or {}).get('history', []) if row['id'] == selected_export), None)
            content = s['content'] or {}
            cached = content.get('versions', {}).get(chosen, {})
            latest = (catalog.get('history') or [{}])[0] if catalog else {}
            older = source_type == 'website' and selected_export != 'latest'
            expected = selected_export if older else latest.get('id')
            on_writer = bool(expected and cached.get('export') == expected and
                             (older or not catalog.get('needs_generation')))
            self.offer.set_visible(True)
            if source_type == 'local':
                self.offer.set_text('Local files selected. Use Load USB drive when ready.')
            elif not choices:
                self.offer.set_text('No TVs are available for this property.')
            elif older and selected_row:
                self.offer.set_text('Saved version selected · ' +
                                    ('On this Writer' if on_writer else 'Download to use this version'))
            elif (catalog or {}).get('error'):
                self.offer.set_text(catalog['error'])
            elif not catalog:
                self.offer.set_text('Check for updates to download the latest playlists for this property.')
            elif on_writer:
                self.offer.set_text('Latest playlist is on this Writer. Use Load USB drive when ready.')
            elif cached:
                self.offer.set_text('Update available. Check for updates or download this TV.')
            else:
                self.offer.set_text('Latest playlist is ready to download.' if latest.get('id') and not catalog.get('needs_generation')
                                    else 'Check for updates to prepare and download the latest playlist.')

            if cached:
                loaded = playlist_label(content['devices'][chosen], cached)
                self.export.set_text(f"On this Writer · {loaded} · Export {cached['export'][:12]}")
            elif content:
                self.export.set_text('On this Writer · ' + ', '.join(s['folders']))
            else:
                self.export.set_text('No playlists downloaded yet.')
            installed = (catalog or {}).get('installed_export_id')
            if installed and source_type == 'website':
                self.export.set_text(self.export.get_text() + '\nInstalled · Export ' + installed[:12])
            online = bool(s['connected'] and s['location'] and s['devices'] and not blocked)
            self.refresh_exports.set_sensitive(online)
            self.download_selected.set_sensitive(bool(online and selected_device and source_type == 'website' and not on_writer
                                                       and (older or not (catalog or {}).get('error'))))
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
                title = 'Drive preparation failed'
                detail = result['message']
                if result['success']:
                    title = ('Already up to date' if result.get('unchanged') else 'Safe to remove') + ' · ' + result['tv']
                    receipt = receipt_details(result.get('receipt'))
                    if receipt:
                        detail += '\n' + receipt
                    elif result.get('unchanged'):
                        detail += '\nOriginal export version unknown.'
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
            selected_folder = None
            self.tv.set_sensitive(bool(choices) and not blocked and s['mode'] != 'automatic')
            can_prepare = bool(d and not blocked and (s['mode'] != 'automatic' or s['paused']))
            if source_type == 'website' and content:
                selected_folder = content.get('devices', {}).get(chosen)
                is_cached = bool(selected_folder in folders and on_writer)
            elif source_type == 'local':
                selected_folder = selected_export
                is_cached = selected_folder in folders
            else:
                is_cached = False
            drive_matches = bool(d and selected_folder == label)
            self.write.set_sensitive(can_prepare and not d['blank'] and is_cached and drive_matches)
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

        def select_write_choice(self, *_):
            selection = self.tv.get_active_id()
            if self.rendering or not selection:
                return
            source, device, export = parse_writer_choice(selection)
            self.detected_device = 0
            self.submit('select_write_source', source=source, device=device, export=export)

        def download_write_choice(self, *_):
            selection = self.tv.get_active_id()
            if selection:
                source, device, export = parse_writer_choice(selection)
                if source == 'website' and device:
                    self.submit('download', device=device, export='' if export == 'latest' else export)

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
            d = self.drive
            source, device, export = parse_writer_choice(self.tv.get_active_id()) if self.tv.get_active_id() else ('website', 0, '')
            content = self.state['content'] or {}
            tv = export if source == 'local' else content.get('devices', {}).get(str(device))
            if not d or not tv:
                return
            selected = playlist_label(tv, content.get('versions', {}).get(str(device)))
            detail = ('Check ' + self.drive_name(d) + ' against the files on this Writer for ' + selected
                      + '. If the files differ, erase this drive and load ' + str(self.state['folders'][tv]) + ' images.')
            if self.confirm('Load USB drive for ' + tv, detail, 'Load USB drive'):
                self.submit('write', tv=tv, confirmed=True, **self.drive_target(d))

        def confirm_format(self):
            d = self.drive
            devices = self.state['devices']
            if not devices:
                self.error = 'No TVs listed for this property. Check the Writer’s location assignment in Hivertise.'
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
            self.add_to(content, self.label('This prepares a FAT32 drive. Choose Load USB drive when you are ready to copy ads.'))
            box.show_all()
            assign()
            if box.run() == Gtk.ResponseType.OK:
                self.submit('format', device=int(device.get_active_id()), tv=choice.get_active_id(),
                            confirmed=True, **self.drive_target(d))
            box.destroy()

        def import_content(self):
            dialog, content = self.dialog('Choose local files', 'Browse files')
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
                if paths:
                    name = Path(paths[0]).name if selection == 'zip' else 'Local export'
                    self.run_job(model.import_export, lambda: read_export(selection, paths, label), location, name)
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
    gi.require_version('Gdk', '3.0')
    from gi.repository import Gdk, Gio, GLib, Gtk

    app = Gtk.Application(application_id='com.hivertise.UsbWriter', flags=Gio.ApplicationFlags.FLAGS_NONE)

    def activate(application):
        if application.get_active_window():
            application.get_active_window().present()
            return
        apply_theme(Gtk, Gdk)
        display = Gdk.Display.get_default()
        monitor = display.get_primary_monitor() or display.get_monitor(0)
        window = build_window(Gtk, GLib, model, monitor.get_workarea() if monitor else None)(application)
        # The compositor knows the usable screen, including remote-session
        # scaling and desktop panels. Keep the scroller inside that area.
        window.maximize()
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
