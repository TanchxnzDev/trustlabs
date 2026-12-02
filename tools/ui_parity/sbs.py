"""Side-by-side view (old | new | diff) of shoot.mjs output, cropped to a band.

    python sbs.py <dir> <prefix> <out.png> [top] [height] [scale]
"""
import sys
from PIL import Image

d, prefix, out = sys.argv[1], sys.argv[2], sys.argv[3]
top = int(sys.argv[4]) if len(sys.argv) > 4 else 0
height = int(sys.argv[5]) if len(sys.argv) > 5 else 1400
scale = float(sys.argv[6]) if len(sys.argv) > 6 else 0.5
imgs = [Image.open(f'{d}/{prefix}-{s}.png').convert('RGB') for s in ('old', 'new', 'diff')]
crops = [im.crop((0, top, im.width, min(im.height, top + height))) for im in imgs]
w = sum(c.width for c in crops) + 20
h = max(c.height for c in crops)
sheet = Image.new('RGB', (w, h), (255, 0, 255))
x = 0
for c in crops:
    sheet.paste(c, (x, 0))
    x += c.width + 10
sheet = sheet.resize((int(sheet.width * scale), int(sheet.height * scale)))
sheet.save(out)
