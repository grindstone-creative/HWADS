import hashlib
import io
from pathlib import Path
import sys
import unittest
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
try:
    from PIL import Image
    import qrcode
    AVAILABLE=True
except ImportError:
    AVAILABLE=False
import native_render

@unittest.skipUnless(AVAILABLE,'Native generation libraries are installed by the Writer installer')
class NativeRenderTests(unittest.TestCase):
    def setUp(self):
        out=io.BytesIO();Image.new('RGB',(800,400),'blue').save(out,'PNG');self.raw=out.getvalue()
        self.item={'url':'https://example.test/art.png','sha256':hashlib.sha256(self.raw).hexdigest(),'bytes':len(self.raw),'orientation':'horizontal','overlays':[]}
    def image(self,item):return Image.open(io.BytesIO(native_render.render(item,lambda _:self.raw)))
    def test_landscape_contain_and_portrait_canvas(self):
        image=self.image(self.item);self.assertEqual(image.size,(1920,1080));self.assertLess(sum(image.getpixel((960,10))),10);self.assertGreater(image.getpixel((960,540))[2],240)
        image=self.image(dict(self.item,orientation='vertical'));self.assertEqual(image.size,(1080,1920))
    def test_published_asset_checksum_is_required_to_match(self):
        with self.assertRaises(ValueError):self.image(dict(self.item,sha256='a'*64))
    def test_image_overlay_and_text_background_keep_layout(self):
        item=dict(self.item,overlays=[{'type':'text','text':'Tournament\nThursday','x':5,'y':5,'width':40,'size':4,'color':'#ffffff','background':'#ff0000','align':'center'}])
        image=self.image(item);r,g,b=image.getpixel((100,55));self.assertGreater(r,240);self.assertLess(g+b,20)
    def test_qr_payload_and_quiet_zone_both_orientations(self):
        try:import cv2,numpy as np
        except ImportError:self.skipTest('Independent QR decoder is a validation-only dependency')
        url='https://example.test/?adpoc_visit=qr&publication=123&grant=verified-test-only'
        for orientation in ['horizontal','vertical']:
            image=self.image(dict(self.item,orientation=orientation,qr_enabled=True,qr_url=url,qr_layout={'size':20,'x':75,'y':65}))
            width,height=image.size;size=width*.2;x=round(min(width-size,width*.75));y=round(min(height-size,height*.65))
            crop=image.crop((x-8,y-8,x+round(size)+8,y+round(size)+8)).resize((round(size*3)+48,round(size*3)+48))
            decoded,_,_=cv2.QRCodeDetector().detectAndDecode(np.asarray(crop))
            self.assertEqual(decoded,url,orientation)
            self.assertGreater(min(image.getpixel((x+2,y+2))),240,'Quiet zone must remain light')
    def test_missing_qr_destination_never_produces_artwork(self):
        with self.assertRaises(ValueError):self.image(dict(self.item,qr_enabled=True,qr_url='preview only'))

if __name__=='__main__':unittest.main()
