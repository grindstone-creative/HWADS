"""Convert operator-selected local files into the existing Writer export format."""
import io
from pathlib import Path
import re
import zipfile

LIMIT = 250 * 1024 * 1024
TV = re.compile(r'TV-0[1-9]')
NUMBERED = re.compile(r'\d{3}\.jpg')


def read_export(kind, paths, tv=None):
    paths = [Path(path) for path in paths]
    if kind == 'zip' and len(paths) == 1:
        with paths[0].open('rb') as file:
            raw = file.read(LIMIT + 1)
        if len(raw) > LIMIT:
            raise ValueError('Choose an export no larger than 250 MB.')
        return raw
    if kind == 'folder' and len(paths) == 1:
        folder = paths[0]
        folders = [folder] if TV.fullmatch(folder.name) else sorted(folder.iterdir())
        files = []
        for source in folders:
            if source.name.startswith('.'):
                continue
            if not source.is_dir() or not TV.fullmatch(source.name):
                raise ValueError('Choose a prepared folder containing TV-01 through TV-09 subfolders.')
            for image in sorted(source.iterdir()):
                if image.name.startswith('.'):
                    continue
                if not NUMBERED.fullmatch(image.name):
                    raise ValueError('Use numbered JPEGs such as 001.jpg in prepared TV folders.')
                files.append((image, source.name + '/' + image.name))
    elif kind == 'images' and TV.fullmatch(tv or ''):
        if len(paths) > 999 or any(path.suffix.lower() not in ('.jpg', '.jpeg') for path in paths):
            raise ValueError('Select up to 999 JPEG files for this TV.')
        files = [(path, f'{tv}/{index:03}.jpg') for index, path in enumerate(sorted(paths), 1)]
    else:
        raise ValueError('Select an export, prepared TV folder, or JPEGs.')
    if not files:
        raise ValueError('No JPEGs were selected.')
    result = io.BytesIO()
    with zipfile.ZipFile(result, 'w') as archive:
        for path, name in files:
            if not path.is_file():
                raise ValueError('Choose ordinary JPEG files.')
            remaining = LIMIT - result.tell()
            with path.open('rb') as file:
                data = file.read(remaining + 1)
            if len(data) > remaining:
                raise ValueError('Choose content no larger than 250 MB.')
            archive.writestr(name, data)
            if result.tell() > LIMIT:
                raise ValueError('Choose content no larger than 250 MB.')
    if result.tell() > LIMIT:
        raise ValueError('Choose content no larger than 250 MB.')
    return result.getvalue()
