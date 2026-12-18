#!/usr/bin/env python3
"""
Vẽ ảnh minh họa SVG MẪU (do nhóm tự tạo, không dùng ảnh có bản quyền):
 - ảnh sản phẩm (ảnh chính, ảnh bao bì, ảnh từng biến thể màu)
 - logo thương hiệu, ảnh danh mục, banner, ảnh bìa bài viết, logo cửa hàng, ảnh placeholder.
Thay bằng ảnh chụp thật qua trang quản trị (upload JPG/PNG/WEBP).

Chạy: php tools/export_seed.php > /tmp/seed.json && python3 tools/make_images.py /tmp/seed.json
"""
import html
import json
import os
import sys

ROOT = os.path.join(os.path.dirname(__file__), '..', 'public')
BRAND_NAMES = {
    'lumiere-lab': 'LUMIÈRE LAB', 'ha-moc': 'HẠ MỘC', 'seoul-dew': 'SEOUL DEW', 'kiyomi': 'KIYOMI',
    'aqua-botanica': 'AQUA BOTANICA', 'dermacalm': 'DERMACALM', 'rose-atelier': 'ROSÉ ATELIER', 'moc-lan-hair': 'MỘC LAN',
}
VARIANT_COLORS = {
    '01 Đỏ Gạch': '#a3313d', '02 Hồng Đất': '#b8616a', '03 Cam Cháy': '#c25a35', 'Đào': '#ec9a86', 'Hồng': '#e27c94',
    '21 Sáng': '#f0d3bc', '23 Tự nhiên': '#e0b897', 'N20 Sáng': '#ecccb0', 'N23 Trung tính': '#d9ae8c',
}
FONT = "'Be Vietnam Pro','Segoe UI',Arial,sans-serif"
SERIF = "'Playfair Display','Times New Roman',serif"


def esc(s):
    return html.escape(s, quote=True)


def shade(hexc, f):
    h = hexc.lstrip('#')
    r, g, b = (int(h[i:i + 2], 16) for i in (0, 2, 4))
    if f < 0:
        r, g, b = (int(c * (1 + f)) for c in (r, g, b))
    else:
        r, g, b = (int(c + (255 - c) * f) for c in (r, g, b))
    return '#%02x%02x%02x' % (r, g, b)


def label(cx, cy, w, h, brand, name, ink='#4a2633', bg='#fffaf4', rx=6):
    words = name.split()
    line1 = ' '.join(words[:3])
    line2 = ' '.join(words[3:6])
    fs = max(14, min(26, int(w / 11)))
    return f'''<g>
<rect x="{cx - w / 2}" y="{cy - h / 2}" width="{w}" height="{h}" rx="{rx}" fill="{bg}" opacity="0.94"/>
<text x="{cx}" y="{cy - h * 0.18}" text-anchor="middle" font-family="{SERIF}" font-weight="700" font-size="{fs + 4}" fill="{ink}" letter-spacing="2">{esc(brand)}</text>
<line x1="{cx - 26}" x2="{cx + 26}" y1="{cy - h * 0.06}" y2="{cy - h * 0.06}" stroke="#c79a5b" stroke-width="2"/>
<text x="{cx}" y="{cy + h * 0.12}" text-anchor="middle" font-family="{FONT}" font-size="{fs - 4}" fill="{ink}">{esc(line1)}</text>
<text x="{cx}" y="{cy + h * 0.29}" text-anchor="middle" font-family="{FONT}" font-size="{fs - 4}" fill="{ink}">{esc(line2)}</text>
</g>'''


def defs(color):
    return f'''<defs>
<radialGradient id="bg" cx="50%" cy="40%" r="75%"><stop offset="0" stop-color="#fffdfb"/><stop offset="1" stop-color="{shade(color, 0.72)}"/></radialGradient>
<linearGradient id="body" x1="0" x2="1"><stop offset="0" stop-color="{shade(color, -0.18)}"/><stop offset="0.35" stop-color="{shade(color, 0.25)}"/><stop offset="0.6" stop-color="{color}"/><stop offset="1" stop-color="{shade(color, -0.25)}"/></linearGradient>
<linearGradient id="gold" x1="0" x2="1"><stop offset="0" stop-color="#a77d47"/><stop offset="0.45" stop-color="#f1d7a7"/><stop offset="1" stop-color="#9a7040"/></linearGradient>
<linearGradient id="white" x1="0" x2="1"><stop offset="0" stop-color="#e6e1dc"/><stop offset="0.4" stop-color="#ffffff"/><stop offset="1" stop-color="#d9d3cd"/></linearGradient>
<linearGradient id="glass" x1="0" x2="1"><stop offset="0" stop-color="#ffffff" stop-opacity="0.55"/><stop offset="0.3" stop-color="#ffffff" stop-opacity="0.15"/><stop offset="1" stop-color="#ffffff" stop-opacity="0.45"/></linearGradient>
<filter id="sh" x="-30%" y="-30%" width="160%" height="160%"><feDropShadow dx="0" dy="18" stdDeviation="18" flood-color="#3a1f2a" flood-opacity="0.18"/></filter>
</defs>'''


def product_shape(shape, color, brand, name):
    g = []
    if shape == 'dropper':
        g.append('<rect x="300" y="330" width="200" height="330" rx="40" fill="url(#glass)" stroke="#ffffff" stroke-opacity="0.7" stroke-width="3"/>')
        g.append(f'<rect x="312" y="420" width="176" height="228" rx="30" fill="{color}" opacity="0.85"/>')
        g.append('<path d="M330 330 Q330 285 370 278 L430 278 Q470 285 470 330 Z" fill="url(#glass)"/>')
        g.append('<rect x="362" y="210" width="76" height="80" rx="10" fill="url(#gold)"/>')
        g.append('<path d="M372 210 Q372 120 400 112 Q428 120 428 210 Z" fill="#2b1d20"/>')
        g.append(label(400, 500, 168, 150, brand, name))
    elif shape == 'jar':
        g.append('<rect x="230" y="420" width="340" height="230" rx="36" fill="url(#white)"/>')
        g.append(f'<rect x="222" y="330" width="356" height="110" rx="22" fill="{color}"/>')
        g.append('<rect x="222" y="330" width="356" height="110" rx="22" fill="url(#gold)" opacity="0.35"/>')
        g.append(label(400, 540, 260, 140, brand, name, bg='#ffffff'))
    elif shape == 'lipstick':
        g.append('<rect x="330" y="420" width="140" height="250" rx="12" fill="#1d1518"/>')
        g.append('<rect x="330" y="420" width="140" height="22" fill="url(#gold)"/>')
        g.append('<rect x="345" y="330" width="110" height="95" rx="6" fill="url(#gold)"/>')
        g.append(f'<path d="M358 335 L358 230 Q358 180 442 150 L442 335 Z" fill="{color}"/>')
        g.append(f'<path d="M370 335 L370 240 Q372 205 400 190 L400 335 Z" fill="#ffffff" opacity="0.18"/>')
        g.append(f'<text x="400" y="600" text-anchor="middle" font-family="{SERIF}" font-size="22" fill="#e8cf9f" letter-spacing="3">{esc(brand)}</text>')
    elif shape == 'tube':
        g.append(f'<path d="M290 190 L510 190 L478 600 Q478 640 440 640 L360 640 Q322 640 322 600 Z" fill="url(#body)"/>')
        g.append('<rect x="282" y="168" width="236" height="30" rx="4" fill="url(#body)"/>')
        g.append('<rect x="336" y="630" width="128" height="60" rx="14" fill="url(#white)"/>')
        g.append(label(400, 400, 150, 170, brand, name))
    elif shape == 'pump':
        g.append('<rect x="300" y="320" width="200" height="350" rx="44" fill="url(#body)"/>')
        g.append('<rect x="360" y="270" width="80" height="60" rx="8" fill="url(#gold)"/>')
        g.append('<rect x="390" y="190" width="20" height="90" fill="url(#white)"/>')
        g.append('<rect x="350" y="160" width="100" height="40" rx="12" fill="url(#white)"/>')
        g.append('<rect x="440" y="168" width="70" height="16" rx="8" fill="url(#white)"/>')
        g.append(label(400, 500, 168, 160, brand, name, bg='#ffffff'))
    elif shape == 'compact':
        g.append(f'<ellipse cx="400" cy="520" rx="200" ry="70" fill="{shade(color, -0.3)}"/>')
        g.append('<rect x="200" y="430" width="400" height="90" fill="#2a1f22"/>')
        g.append('<ellipse cx="400" cy="430" rx="200" ry="70" fill="#3a2b2f"/>')
        g.append('<ellipse cx="400" cy="430" rx="160" ry="52" fill="url(#gold)" opacity="0.9"/>')
        g.append(f'<text x="400" y="440" text-anchor="middle" font-family="{SERIF}" font-size="26" fill="#3a2b2f" letter-spacing="3">{esc(brand)}</text>')
        g.append(f'<ellipse cx="400" cy="640" rx="150" ry="36" fill="{color}"/>')
    else:  # bottle
        g.append('<rect x="290" y="300" width="220" height="370" rx="30" fill="url(#body)"/>')
        g.append('<rect x="290" y="300" width="220" height="370" rx="30" fill="url(#glass)"/>')
        g.append('<rect x="350" y="230" width="100" height="80" rx="10" fill="url(#white)"/>')
        g.append(label(400, 490, 180, 170, brand, name))
    return '\n'.join(g)


def product_svg(p, color=None, alt=False, variant=None):
    color = color or p['color']
    brand = BRAND_NAMES.get(p['brand'], p['brand'].upper())
    name = p['name'] if not variant else variant
    body = product_shape(p['shape'], color, brand, name)
    extra = ''
    if alt:
        extra = f'''<g opacity="0.9"><rect x="560" y="520" width="150" height="200" rx="16" fill="#ffffff" stroke="{shade(color, -0.2)}" stroke-width="2"/>
<text x="635" y="575" text-anchor="middle" font-family="{SERIF}" font-size="20" fill="#4a2633">{esc(brand)}</text>
<text x="635" y="615" text-anchor="middle" font-family="{FONT}" font-size="14" fill="#6b5560">Hộp sản phẩm</text>
<rect x="590" y="640" width="90" height="8" rx="4" fill="#c79a5b"/></g>'''
    tag = f'<text x="40" y="760" font-family="{FONT}" font-size="14" fill="#8a7680">Ảnh minh họa - thay bằng ảnh thật</text>'
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" width="800" height="800">{defs(color)}
<rect width="800" height="800" fill="url(#bg)"/>
<ellipse cx="400" cy="690" rx="220" ry="26" fill="#3a1f2a" opacity="0.10"/>
<g filter="url(#sh)">{body}</g>{extra}{tag}</svg>'''


def write(rel, content):
    path = os.path.join(ROOT, rel)
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, 'w', encoding='utf-8') as f:
        f.write(content)


def brand_logo(slug, name):
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 140" width="320" height="140">
<rect width="320" height="140" rx="18" fill="#ffffff"/>
<text x="160" y="78" text-anchor="middle" font-family="{SERIF}" font-weight="700" font-size="28" fill="#4a2633" letter-spacing="3">{esc(name)}</text>
<line x1="130" x2="190" y1="96" y2="96" stroke="#c79a5b" stroke-width="2"/></svg>'''


def category_svg(slug, title, color):
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 300" width="300" height="300">
<defs><radialGradient id="g" cx="50%" cy="35%" r="70%"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="{shade(color, 0.55)}"/></radialGradient></defs>
<rect width="300" height="300" rx="150" fill="url(#g)"/>
<circle cx="150" cy="140" r="60" fill="{color}" opacity="0.85"/><circle cx="130" cy="120" r="18" fill="#ffffff" opacity="0.5"/>
<text x="150" y="252" text-anchor="middle" font-family="{FONT}" font-size="22" font-weight="600" fill="#4a2633">{esc(title)}</text></svg>'''


def banner_svg(title, sub, c1, c2, w=1200, h=520, shapes='dropper'):
    deco = f'''<g transform="translate({w - 420},70)" opacity="0.95">
<circle cx="180" cy="190" r="170" fill="#ffffff" opacity="0.35"/>
<rect x="110" y="130" width="140" height="240" rx="32" fill="#ffffff" opacity="0.55"/>
<rect x="122" y="200" width="116" height="160" rx="24" fill="{c2}" opacity="0.8"/>
<rect x="150" y="80" width="60" height="60" rx="8" fill="#d6b47e"/>
<path d="M158 80 Q158 20 180 14 Q202 20 202 80 Z" fill="#3a2b2f"/></g>'''
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" width="{w}" height="{h}">
<defs><linearGradient id="b" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{c1}"/><stop offset="1" stop-color="{c2}"/></linearGradient></defs>
<rect width="{w}" height="{h}" fill="url(#b)"/>
<circle cx="{w * 0.1}" cy="{h * 1.05}" r="{h * 0.5}" fill="#ffffff" opacity="0.18"/>
{deco}
<text x="70" y="{h * 0.42}" font-family="{SERIF}" font-weight="700" font-size="{int(h * 0.1)}" fill="#3d1f2b">{esc(title)}</text>
<text x="72" y="{h * 0.54}" font-family="{FONT}" font-size="{int(h * 0.045)}" fill="#5b3a46">{esc(sub)}</text></svg>'''


def main():
    seed = json.load(open(sys.argv[1] if len(sys.argv) > 1 else '/tmp/seed.json', encoding='utf-8'))
    for p in seed:
        write(f"media/products/{p['slug']}.svg", product_svg(p))
        write(f"media/products/{p['slug']}-2.svg", product_svg(p, alt=True))
        if len(p['variants']) > 1 and p['category'] in ('son-moi', 'kem-nen'):
            for i, v in enumerate(p['variants']):
                write(f"media/products/{p['slug']}-v{i + 1}.svg", product_svg(p, VARIANT_COLORS.get(v, p['color']), variant=v))
    for slug, name in BRAND_NAMES.items():
        write(f'media/brands/{slug}.svg', brand_logo(slug, name))
    cats = {
        'cham-soc-da': ('Chăm sóc da', '#f2c9b8'), 'lam-sach': ('Làm sạch', '#cfe3f3'), 'tay-trang': ('Tẩy trang', '#dfe9f2'),
        'sua-rua-mat': ('Sữa rửa mặt', '#cfe6c9'), 'toner': ('Toner', '#d9ead0'), 'serum': ('Serum', '#f0b962'),
        'kem-duong': ('Kem dưỡng', '#e9c9c6'), 'chong-nang': ('Chống nắng', '#fbe0b0'), 'mat-na': ('Mặt nạ', '#f1d18a'),
        'trang-diem': ('Trang điểm', '#e58f9a'), 'son-moi': ('Son môi', '#c0505c'), 'kem-nen': ('Kem nền', '#e0b897'),
        'cham-soc-co-the': ('Cơ thể', '#f4b6ae'), 'sua-tam': ('Sữa tắm', '#f4b6ae'), 'duong-the': ('Dưỡng thể', '#e7ecf4'),
        'cham-soc-toc': ('Tóc', '#cfe2c0'), 'dau-goi-xa': ('Dầu gội', '#cfe2c0'),
    }
    for slug, (t, c) in cats.items():
        write(f'media/categories/{slug}.svg', category_svg(slug, t, c))
    write('media/banners/hero-1.svg', banner_svg('Rạng rỡ mỗi ngày', 'Serum Niacinamide 10% - ưu đãi đến 15%', '#fbe7df', '#f2c3b4'))
    write('media/banners/hero-2.svg', banner_svg('Mùa hè không lo nắng', 'Chống nắng cho mọi loại da', '#fff3dc', '#f6cf8f'))
    write('media/banners/hero-3.svg', banner_svg('Velvet Matte', '3 sắc đỏ mới - lì mịn như nhung', '#f7dfe2', '#c8606d'))
    write('media/banners/side-1.svg', banner_svg('Deal hot tuần này', 'Giảm đến 20%', '#fde9e4', '#e9a39a', 600, 300))
    write('media/banners/side-2.svg', banner_svg('Trưng bày 3D', 'Xoay và ngắm sản phẩm', '#eef3fb', '#b9c9e6', 600, 300))
    arts = [('#e5f0dc', '#b8d3a6'), ('#fbe6cc', '#f0b962'), ('#fff1d6', '#f6cf8f'), ('#f2e4ee', '#c9a3bb')]
    titles = ['Routine da dầu mụn', 'Niacinamide & Vitamin C', 'Chọn kem chống nắng', 'Hậu trường mô hình 3D']
    for i, (c1, c2) in enumerate(arts):
        write(f'media/articles/article-{i + 1}.svg', banner_svg(titles[i], 'Tạp chí làm đẹp LUMIÈRE', c1, c2, 900, 560))
    write('assets/img/logo.svg', f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 64" width="260" height="64">
<g fill="none" stroke="#7a2e4a" stroke-width="2.4"><circle cx="30" cy="32" r="20"/><path d="M30 14 L30 50 M14 32 L46 32" stroke-opacity="0.35"/></g>
<circle cx="30" cy="32" r="7" fill="#c79a5b"/>
<text x="62" y="34" font-family="{SERIF}" font-weight="700" font-size="24" fill="#3d1f2b" letter-spacing="3">LUMIÈRE</text>
<text x="63" y="52" font-family="{FONT}" font-size="11" fill="#7a2e4a" letter-spacing="7">BEAUTY</text></svg>''')
    write('assets/img/placeholder.svg', '''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400"><rect width="400" height="400" fill="#f6efea"/>
<circle cx="200" cy="180" r="56" fill="none" stroke="#d8c5bd" stroke-width="6"/><text x="200" y="300" text-anchor="middle" font-family="Arial" font-size="20" fill="#a8949c">Chưa có ảnh</text></svg>''')
    write('assets/img/favicon.svg', '''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="30" fill="#7a2e4a"/><circle cx="32" cy="32" r="10" fill="#c79a5b"/></svg>''')
    print('Đã tạo ảnh minh họa SVG trong public/media và public/assets/img')


if __name__ == '__main__':
    main()
