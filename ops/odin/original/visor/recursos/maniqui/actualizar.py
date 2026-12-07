import base64
import io
import json
import re
from pathlib import Path

from PIL import Image, ImageDraw, ImageOps

root = Path(__file__).parent
original = Image.open(root / "maniqui-original.webp").convert("RGB")
size = original.size
assert size == (640, 640)

# The seams follow the collar, sleeve attachment, waistband and inside of the trousers.
right_arm = [(0,180),(245,180),(267,207),(259,230),(253,252),(249,282),
             (247,319),(239,348),(215,500),(0,500)]
head = [(0,0),(640,0),(640,169),(362,169),(349,175),(336,182),
        (324,188),(316,188),(301,182),(290,175),(279,169),(0,169)]
right_leg = [(232,348),(247,354),(277,357),(286,352),(320,353),(320,640),
             (175,640),(193,546),(208,500),(216,456),(218,423),(219,394)]
left_leg = [(640-x,y) for x,y in right_leg]
regions = Image.new("L", size, 1)
geometry = ImageDraw.Draw(regions)
for region, outline in [(2,right_arm),(3,[(640-x,y) for x,y in right_arm]),
                        (4,right_leg),(5,left_leg),(0,head)]:
    geometry.polygon(outline, fill=region)

# Strip only the dark blue studio background. Keep dark seams on the model.
alphas = []
for r, g, b in original.getdata():
    separation = max(r - b * .54, g - b * .81)
    alphas.append(round(min(1, max(0, (separation - 2) / 10)) * 255))
alpha = Image.new("L", size)
alpha.putdata(alphas)

def encode(im):
    out = io.BytesIO()
    im.save(out, format="WEBP", lossless=True, method=5)
    return "data:image/webp;base64," + base64.b64encode(out.getvalue()).decode("ascii")

def add_tube(image):
    pen = ImageDraw.Draw(image)
    pen.ellipse((300,156,334,174), fill="#263134", outline="#9ca0a0", width=2)
    pen.line([(317,163),(325,174),(337,180),(350,175),(357,164)],
             fill="#263537", width=10, joint="curve")
    pen.line([(316,161),(325,171),(337,177),(349,172),(354,164)],
             fill="#c7d8d1", width=5, joint="curve")
    pen.rounded_rectangle((350,151,363,166),radius=3,fill="#334e63",outline="#d5e0dc",width=2)

def add_fracture(image, region):
    x,y = [(0,0),(0,0),(207,284),(432,284),(260,447),(379,447)][region]
    points = [(x-12,y+15),(x-4,y+3),(x+1,y+5),(x-1,y-3),(x+4,y-4),(x+12,y-16)]
    pen = ImageDraw.Draw(image)
    pen.line(points, fill="#392f23", width=10, joint="curve")
    pen.line(points, fill="#eadcba", width=6, joint="curve")
    for ex,ey in [points[0],points[-1]]:
        pen.ellipse((ex-5,ey-5,ex+5,ey+5), fill="#eadcba", outline="#78684d", width=1)
    pen.line([(x-7,y+3),(x+4,y+1),(x+3,y+7),(x+9,y+6)],fill="#743d2b",width=2)

colors = [None, "#f7ca40", "#f2853b", "#ec4d58"]
art = []
for index in range(6):
    mask = Image.new("L", size)
    mask.putdata([a if region == index else 0 for a,region in zip(alpha.getdata(),regions.getdata())])
    bbox = mask.getbbox()
    sources = []
    extras = []
    for color in colors:
        image = original.copy() if color is None else Image.blend(
            original, ImageOps.colorize(ImageOps.grayscale(original), "#12121a", color, whitepoint=195), .76)
        image = image.convert("RGBA")
        image.putalpha(mask)
        sources.append(encode(image.crop(bbox)))
        if index != 1:
            if index == 0:
                add_tube(image)
            else:
                add_fracture(image,index)
            extras.append(encode(image.crop(bbox)))
    x,y,r,b = bbox
    art.append({"box":[x,y,r-x,b-y],"base":sources,"special":extras})

icon = Image.open(root / "icono-torax-kat.png").convert("RGBA")
icon = icon.crop(icon.getbbox()).resize((32,32), Image.Resampling.BICUBIC)
viewer = root.parents[1] / "ODIN-visor-demo.html"
html = viewer.read_bytes()
sprite_line = re.compile(rb"(?m)^const mannequinArt = [^\r\n]+;(?=\r?$)")
art_json = json.dumps({"parts": art, "chest": encode(icon)}, separators=(",", ":")).encode("ascii")
updated, count = sprite_line.subn(lambda _: b"const mannequinArt = " + art_json + b";", html)
if count != 1:
    raise ValueError(f"Se esperaba una definicion de mannequinArt, se encontraron {count}")
if updated != html:
    viewer.write_bytes(updated)
