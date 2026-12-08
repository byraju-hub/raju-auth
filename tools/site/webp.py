# raw/*.png 를 잘라서 docs/img/auth/*.webp 로 만든다.
# 이름을 주면 그것만, 주지 않으면 매뉴얼·소개 페이지가 쓰는 그림만 만든다.
import re
import sys
from pathlib import Path
from PIL import Image, ImageChops

HERE = Path(__file__).resolve().parent
DOCS = HERE.parents[1] / 'docs'
OUT = DOCS / 'img' / 'auth'
NARROW = {'install-1', 'install-2', 'install-3', 'install-4', 'login', 'signup'}   # 가운데 카드만 남긴다


def trim_bottom(im, pad):
    w, h = im.size
    bg = im.getpixel((w // 2, h - 2))
    diff = ImageChops.difference(im, Image.new('RGB', im.size, bg)).convert('L').point(lambda v: 255 if v > 6 else 0)
    top = int(h * 0.04)
    box = diff.crop((0, top, w, h)).getbbox()
    return im.crop((0, 0, w, min(h, top + box[3] + pad))) if box else im


OUT.mkdir(parents=True, exist_ok=True)
WANT = set(sys.argv[1:]) or {n for f in DOCS.glob('*.html') for n in re.findall(r'img/auth/([\w-]+)\.webp', f.read_text(encoding='utf-8'))}
for f in sorted((HERE / 'raw').glob('*.png')):
    n = f.stem
    if n not in WANT:
        continue
    im = Image.open(f).convert('RGB')
    if n in NARROW:
        x = (im.width - 1200) // 2
        im = trim_bottom(im, 72).crop((x, 0, x + 1200, trim_bottom(im, 72).height))
    elif not (n.startswith('set-') or n in ('admin-account-grants', 'login-mobile')):
        im = trim_bottom(im, 96)
    if im.width > 1600:
        im = im.resize((1600, int(im.height * 1600 / im.width)), Image.LANCZOS)
    im.save(OUT / (n + '.webp'), 'WEBP', quality=82, method=6)
