"""
Compare old vs new PDFs page by page as images.

    python compare.py <old_dir> <new_dir> <out_dir> [--dpi=110]

For every <name>.pdf in old_dir: renders both, writes <name>_old.png, <name>_new.png and
<name>_diff.png (changed pixels in red over a faded copy), and prints the share of
pixels that differ. Also prints text runs whose position differs by more than 0.5 pt.
Needs: pymupdf, pillow.
"""
import sys
from pathlib import Path

import pymupdf
from PIL import Image, ImageChops


def render(path, dpi):
    doc = pymupdf.open(path)
    page = doc[0]
    pix = page.get_pixmap(dpi=dpi, alpha=False)
    img = Image.frombytes('RGB', (pix.width, pix.height), pix.samples)
    spans = []
    for block in page.get_text('dict')['blocks']:
        for line in block.get('lines', []):
            for s in line['spans']:
                if s['text'].strip():
                    spans.append((s['text'], round(s['origin'][0], 2), round(s['origin'][1], 2), s['font'], round(s['size'], 2)))
    return img, spans, len(doc)


def main():
    old_dir, new_dir, out_dir = Path(sys.argv[1]), Path(sys.argv[2]), Path(sys.argv[3])
    dpi = 110
    for a in sys.argv[4:]:
        if a.startswith('--dpi='):
            dpi = int(a.split('=')[1])
    out_dir.mkdir(parents=True, exist_ok=True)
    worst = 0.0
    for old in sorted(old_dir.glob('*.pdf')):
        new = new_dir / old.name
        if not new.exists():
            print(f'{old.stem:28s} MISSING new file')
            worst = 1.0
            continue
        a, sa, na = render(old, dpi)
        b, sb, nb = render(new, dpi)
        if a.size != b.size:
            print(f'{old.stem:28s} size differs {a.size} vs {b.size}')
            b = b.resize(a.size)
        diff = ImageChops.difference(a, b).convert('L').point(lambda v: 255 if v > 40 else 0)
        changed = sum(1 for v in diff.getdata() if v) / (a.size[0] * a.size[1])
        worst = max(worst, changed)
        overlay = Image.blend(a, Image.new('RGB', a.size, 'white'), 0.7)
        overlay.paste(Image.new('RGB', a.size, (220, 0, 0)), mask=diff)
        a.save(out_dir / f'{old.stem}_old.png')
        b.save(out_dir / f'{old.stem}_new.png')
        overlay.save(out_dir / f'{old.stem}_diff.png')

        text_issues = []
        sb_left = list(sb)
        for t in sa:
            match = next((u for u in sb_left if u[0] == t[0]), None)
            if match is None:
                text_issues.append(f'missing text {t[0]!r}')
                continue
            sb_left.remove(match)
            if abs(match[1] - t[1]) > 0.5 or abs(match[2] - t[2]) > 0.5 or abs(match[4] - t[4]) > 0.05:
                text_issues.append(f'{t[0][:40]!r}: old ({t[1]},{t[2]} {t[4]}pt) new ({match[1]},{match[2]} {match[4]}pt)')
        for u in sb_left:
            text_issues.append(f'extra text {u[0][:40]!r}')
        pages = '' if na == nb == 1 else f' pages old={na} new={nb}'
        print(f'{old.stem:28s} pixels changed {changed * 100:6.3f}%  text issues {len(text_issues)}{pages}')
        for issue in text_issues[:12]:
            print('     ', issue)
    print(f'WORST {worst * 100:.3f}%')


if __name__ == '__main__':
    main()
