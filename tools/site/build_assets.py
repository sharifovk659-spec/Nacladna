"""PHASE 14 — crop the chosen archive art into public/assets/images/site (WebP).
Source: design-reference/Marketing-Website (extracted from SAVFIN(1).zip, not in Git).
Run: python tools/site/build_assets.py"""
from pathlib import Path
from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / 'design-reference/Marketing-Website/SAVFIN'
OUT = ROOT / 'public/assets/images/site'
M, D = 'Mobile-HD/', 'Desktop/'
# name: (source, box, erase-rects in source coords, make half-size variant)
ASSETS = {
    'hero-devices':   (D + '01_Hero.png', (468, 80, 1440, 668), [(468, 80, 660, 566)], True),
    'laptop':         (D + '14_All_Features.png', (826, 84, 1366, 488), [], True),
    'icon-invoices':  (D + '14_All_Features.png', (52, 612, 258, 768), [], False),
    'icon-clients':   (D + '14_All_Features.png', (514, 612, 704, 768), [], False),
    'icon-stock':     (D + '14_All_Features.png', (972, 612, 1170, 768), [], False),
    'icon-agents':    (D + '14_All_Features.png', (52, 804, 258, 962), [], False),
    'icon-finance':   (D + '14_All_Features.png', (512, 804, 706, 962), [], False),
    'icon-team':      (D + '38_Employees.png', (120, 345, 500, 835), [], False),
    'telegram':       (M + '88_Mobile_Telegram.png', (0, 468, 852, 985), [], True),
    'headset':        (M + '98_Mobile_Support.png', (100, 462, 780, 1000), [], True),
    'academy':        (M + '96_Mobile_Academy.png', (290, 392, 852, 812), [(290, 392, 420, 462)], False),
    'question':       (M + '100_Mobile_FAQ.png', (506, 180, 852, 710), [], False),
    'store':          (M + '94_Mobile_Registration.png', (0, 482, 852, 1022), [], True),
    'door':           (M + '95_Mobile_Login.png', (0, 580, 852, 1170), [], True),
    'shelves':        (M + '85_Mobile_Warehouse.png', (0, 420, 853, 1012), [], True),
    'chart-3d':       (M + '87_Mobile_Finance.png', (0, 440, 852, 900), [], True),
    'calendar':       (M + '93_Mobile_Pricing.png', (436, 190, 852, 620), [], False),
    'printer':        (D + '17_Invoice_PDF.png', (620, 150, 1440, 800), [], True),
    'photo-agent':    (D + '07_Agents_Section.png', (912, 92, 1440, 950), [], True),
    'photo-delivery': (D + '51_Distribution.png', (962, 130, 1440, 960), [], True),
    'photo-warehouse':(D + '52_Warehouse_Business.png', (640, 118, 1440, 696), [], True),
    'photo-stocktake':(D + '28_Inventory.png', (0, 355, 915, 1000), [], True),
}


def erase(img, rect):
    """Cover baked-in advertising text: blend each column between the clean rows above and below."""
    x0, y0, x1, y1 = rect
    px = img.load()
    for x in range(x0, x1):
        a, b = px[x, max(y0 - 1, 0)], px[x, min(y1, img.height - 1)]
        for y in range(y0, y1):
            k = (y - y0) / max(y1 - y0 - 1, 1)
            px[x, y] = tuple(round(a[i] * (1 - k) + b[i] * k) for i in range(3))


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    total = 0
    for name, (src, box, rects, half) in ASSETS.items():
        img = Image.open(SRC / src).convert('RGB')
        for r in rects:
            erase(img, r)
        crop = img.crop(box)
        crop.save(OUT / f'{name}.webp', 'WEBP', quality=80, method=6)
        if half:
            crop.resize((crop.width // 2, crop.height // 2), Image.LANCZOS).save(OUT / f'{name}-s.webp', 'WEBP', quality=78, method=6)
    for f in sorted(OUT.glob('*.webp')):
        total += f.stat().st_size
    print(len(ASSETS), 'visuals,', round(total / 1024), 'KB total')


if __name__ == '__main__':
    main()
