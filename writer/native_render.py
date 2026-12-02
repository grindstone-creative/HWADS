"""Native numbered-JPEG renderer. No browser, shell, HTML or executable input."""
import hashlib
import io
import json
import math
from pathlib import Path


def color(value, default):
    import re
    return value if isinstance(value,str) and re.fullmatch(r'#[a-fA-F0-9]{6}',value) else default


def render(item, fetch):
    from PIL import Image, ImageDraw, ImageFont
    import qrcode
    portrait=item.get('orientation')=='vertical'
    width,height=(1080,1920) if portrait else (1920,1080)
    canvas=Image.new('RGB',(width,height),'black')
    def asset(value):
        raw=fetch(value['url'])
        if value.get('sha256') and hashlib.sha256(raw).hexdigest()!=value['sha256']:
            raise ValueError('Published artwork failed checksum verification.')
        if value.get('bytes') and len(raw)!=value['bytes']:
            raise ValueError('Published artwork has an unexpected size.')
        return raw
    def image(value):
        bitmap=Image.open(io.BytesIO(asset(value)))
        if bitmap.width*bitmap.height>40_000_000:raise ValueError('Artwork exceeds the native rendering size limit.')
        bitmap.load()
        return bitmap.convert('RGBA')
    def paste(bitmap,x,y,w,h):
        bitmap=bitmap.resize((max(1,round(w)),max(1,round(h))),Image.Resampling.LANCZOS)
        canvas.paste(bitmap,(round(x),round(y)),bitmap)
    base=image(item);scale=min(width/base.width,height/base.height)
    paste(base,(width-base.width*scale)/2,(height-base.height*scale)/2,base.width*scale,base.height*scale)
    draw=ImageDraw.Draw(canvas)
    for overlay in item.get('overlays',[]):
        w=min(width,width*float(overlay.get('width') or 30)/100)
        x=max(0,min(width-w,width*float(overlay.get('x') or 0)/100))
        y=height*float(overlay.get('y') or 0)/100
        if overlay.get('type')=='image':
            bitmap=image(overlay);h=w*bitmap.height/bitmap.width
            paste(bitmap,x,max(0,min(y,height-h)),w,h)
            continue
        size=max(1,min(15,float(overlay.get('size') or 4)))*width/100
        font_asset=overlay.get('font_asset')
        if font_asset:
            raw=asset(font_asset)
            if len(raw)>5*1024*1024:raise ValueError('Ad font exceeds 5 MB.')
            if raw[:4] in (b'wOFF',b'wOF2'):
                from fontTools.ttLib import TTFont
                decoded=io.BytesIO();font_file=TTFont(io.BytesIO(raw));font_file.flavor=None;font_file.save(decoded);raw=decoded.getvalue()
            font=ImageFont.truetype(io.BytesIO(raw),round(size))
        else:
            family={'serif':'DejaVuSerif.ttf','monospace':'DejaVuSansMono.ttf'}.get(overlay.get('font'),'DejaVuSans.ttf')
            try:font=ImageFont.truetype(family,round(size))
            except OSError:font=ImageFont.load_default(size=round(size))
        lines=[]
        for paragraph in str(overlay.get('text') or '').split('\n'):
            line=''
            for word in paragraph.split():
                next_line=(line+' '+word).strip()
                if line and font.getlength(next_line)>w:lines.append(line);line=word
                else:line=next_line
            lines.append(line)
        line_height=size*1.2;y=min(y,max(0,height-len(lines)*line_height))
        if overlay.get('background'):
            draw.rectangle((round(x),round(y),round(x+w),round(y+len(lines)*line_height)),fill=color(overlay['background'],'#000000'))
        for index,line in enumerate(lines):
            # Canvas maxWidth compresses a single overlong word instead of clipping it.
            text_width=max(1,math.ceil(font.getlength(line)));layer=Image.new('RGBA',(text_width,math.ceil(size*1.7)),(0,0,0,0))
            ImageDraw.Draw(layer).text((0,0),line,font=font,anchor='lt',fill=color(overlay.get('color'),'#ffffff'))
            actual_width=min(text_width,w)
            if actual_width<text_width:layer=layer.resize((max(1,round(actual_width)),layer.height),Image.Resampling.LANCZOS)
            left=x+(w-actual_width)/2 if overlay.get('align')=='center' else x+w-actual_width if overlay.get('align')=='right' else x
            canvas.paste(layer,(round(left),round(y+index*line_height)),layer)
    if item.get('qr_enabled'):
        from urllib.parse import urlsplit
        url=item.get('qr_url','')
        if urlsplit(url).scheme not in ('https','http') or not urlsplit(url).hostname:raise ValueError('A published QR link is missing.')
        qr=qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_Q,border=4,box_size=1)
        qr.add_data(url,optimize=0);qr.make(fit=True);matrix=qr.get_matrix();modules=len(matrix)
        layout=item.get('qr_layout') or {};size=width*float(layout.get('size') or 15)/100
        x=max(0,min(width-size,width*float(layout.get('x',82))/100));y=max(0,min(height-size,height*float(layout.get('y',70))/100))
        pitch=size/modules;rnd=lambda v:math.floor(v+.5)
        draw.rectangle((rnd(x),rnd(y),rnd(x+size)-1,rnd(y+size)-1),fill=color(layout.get('background'),'#ffffff'))
        foreground=color(layout.get('foreground'),'#000000')
        for j,row in enumerate(matrix):
            for i,dark in enumerate(row):
                if dark:draw.rectangle((rnd(x+i*pitch),rnd(y+j*pitch),rnd(x+(i+1)*pitch)-1,rnd(y+(j+1)*pitch)-1),fill=foreground)
    output=io.BytesIO();canvas.save(output,'JPEG',quality=90,subsampling=2)
    return output.getvalue()
