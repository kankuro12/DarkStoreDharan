"""Builds every app icon and in-app logo from the brand logo (assets/brand/logo_source.jpg).

Run from mobile/:  python tool/make_icons.py
  - customer app: the logo as is
  - vendor / rider apps: the same logo with a small corner badge (box / map pin)
Outputs launcher icons (legacy + adaptive) per flavor, the in-app logo images and the launch screen logo.
"""
import os
from PIL import Image, ImageDraw, ImageFilter

SRC = 'assets/brand/logo_source.jpg'
YELLOW = (244, 179, 33)
NAVY = (16, 23, 41)
TILE = (293, 181, 732, 620)  # the yellow rounded square in the source image

src = Image.open(SRC).convert('RGB')
tile = src.crop(TILE)
T = tile.width  # 439


def rounded_mask(size, radius):
    m = Image.new('L', (size * 4, size * 4), 0)
    ImageDraw.Draw(m).rounded_rectangle([0, 0, size * 4 - 1, size * 4 - 1], radius=radius * 4, fill=255)
    return m.resize((size, size), Image.LANCZOS)


def glyph(size):
    """The navy D/bag/bolt glyph on transparent, from the tile (yellow becomes transparent)."""
    g = tile.resize((size, size), Image.LANCZOS)
    px = g.load()
    out = Image.new('RGBA', (size, size), (0, 0, 0, 0))
    o = out.load()
    yl = 0.299 * YELLOW[0] + 0.587 * YELLOW[1] + 0.114 * YELLOW[2]
    nl = 0.299 * NAVY[0] + 0.587 * NAVY[1] + 0.114 * NAVY[2]
    for y in range(size):
        for x in range(size):
            r, gg, b = px[x, y]
            lum = 0.299 * r + 0.587 * gg + 0.114 * b
            a = max(0.0, min(1.0, (yl - lum) / (yl - nl)))
            o[x, y] = (*NAVY, int(a * 255))
    # The tile's own rounded corners are navy in the source: drop anything outside the tile shape.
    corner = rounded_mask(size, int(size * 0.215))
    out.putalpha(Image.composite(out.getchannel('A'), Image.new('L', (size, size), 0), corner))
    return out


def draw_badge(size, kind):
    """Navy circle with a yellow ring and a white icon: box (vendor) or map pin (rider)."""
    s = size * 4
    im = Image.new('RGBA', (s, s), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    d.ellipse([0, 0, s - 1, s - 1], fill=YELLOW)
    ring = int(s * 0.09)
    d.ellipse([ring, ring, s - 1 - ring, s - 1 - ring], fill=NAVY)
    W = (255, 255, 255)
    c = s / 2
    if kind == 'vendor':
        w, h = s * 0.42, s * 0.34
        x0, y0 = c - w / 2, c - h / 2 + s * 0.04
        d.rounded_rectangle([x0, y0, x0 + w, y0 + h], radius=s * 0.03, fill=W)
        d.rounded_rectangle([x0 - s * 0.03, y0 - s * 0.10, x0 + w + s * 0.03, y0 - s * 0.01], radius=s * 0.02, fill=W)
        d.rectangle([c - s * 0.045, y0 - s * 0.10, c + s * 0.045, y0 + h * 0.45], fill=NAVY)
    else:
        r = s * 0.17
        cy = c - s * 0.06
        d.ellipse([c - r, cy - r, c + r, cy + r], fill=W)
        d.polygon([(c - r * 0.86, cy + r * 0.5), (c + r * 0.86, cy + r * 0.5), (c, cy + r * 2.15)], fill=W)
        hr = r * 0.42
        d.ellipse([c - hr, cy - hr, c + hr, cy + hr], fill=NAVY)
    return im.resize((size, size), Image.LANCZOS)


def legacy_icon(size, kind):
    """Square launcher icon: the yellow rounded tile, transparent outside (pre-Android 8)."""
    t = tile.resize((size, size), Image.LANCZOS).convert('RGBA')
    t.putalpha(rounded_mask(size, int(size * 0.215)))
    if kind != 'customer':
        b = int(size * 0.40)
        t.alpha_composite(draw_badge(b, kind), (size - b, size - b))
    return t


def adaptive_foreground(size, kind):
    """108dp foreground layer: glyph sized to sit inside the 66dp safe circle; yellow background layer."""
    out = Image.new('RGBA', (size, size), (0, 0, 0, 0))
    g = int(size * 0.80)  # glyph spans ~74% of the tile height, so 0.80*0.74 ≈ 59% < 61% safe zone
    out.alpha_composite(glyph(g), ((size - g) // 2, (size - g) // 2))
    if kind != 'customer':
        b = int(size * 0.26)
        pos = int(size * 0.585)
        out.alpha_composite(draw_badge(b, kind), (pos, pos))
    return out


DENSITIES = {'mdpi': 1, 'hdpi': 1.5, 'xhdpi': 2, 'xxhdpi': 3, 'xxxhdpi': 4}
ADAPTIVE_XML = '''<?xml version="1.0" encoding="utf-8"?>
<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">
    <background android:drawable="@color/ic_launcher_background"/>
    <foreground android:drawable="@mipmap/ic_launcher_foreground"/>
</adaptive-icon>
'''

for kind, res in [('customer', 'main'), ('vendor', 'vendor'), ('rider', 'rider')]:
    base = f'android/app/src/{res}/res'
    for name, k in DENSITIES.items():
        d = f'{base}/mipmap-{name}'
        os.makedirs(d, exist_ok=True)
        legacy_icon(int(48 * k), kind).save(f'{d}/ic_launcher.png')
        adaptive_foreground(int(108 * k), kind).save(f'{d}/ic_launcher_foreground.png')
    os.makedirs(f'{base}/mipmap-anydpi-v26', exist_ok=True)
    with open(f'{base}/mipmap-anydpi-v26/ic_launcher.xml', 'w') as f:
        f.write(ADAPTIVE_XML)
    os.makedirs(f'{base}/values', exist_ok=True)
    with open(f'{base}/values/ic_launcher_background.xml', 'w') as f:
        f.write('<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <color name="ic_launcher_background">#F4B321</color>\n</resources>\n')
    # In-app logo (Flutter asset) and a big preview for the store listing.
    legacy_icon(512, kind).save(f'assets/brand/logo_{kind}.png')

# Launch screen: the logo centred on navy (shared by all three apps).
for name, k in DENSITIES.items():
    d = f'android/app/src/main/res/drawable-{name}'
    os.makedirs(d, exist_ok=True)
    legacy_icon(int(96 * k), 'customer').save(f'{d}/launch_logo.png')

# Full logo with the wordmark, for splash screens.
src.save('assets/brand/logo_full.png')
print('icons written')
