#!/usr/bin/env python3
"""
Vẽ banner SVG cho các khối mới của trang chủ (nhóm tự vẽ, không dùng ảnh có bản quyền):
  media/banners/campaign.svg      - họa tiết trang trí khối chiến dịch (đếm ngược)
  media/banners/event-1.svg       - sự kiện "Tuần lễ son môi"
  media/banners/event-2.svg       - sự kiện "Lá chắn chống nắng"
  media/banners/brand-feature.svg - banner dọc khối "Thương hiệu nổi bật"
Chạy: python3 tools/make_home_banners.py
"""
import os
import sys

sys.path.insert(0, os.path.dirname(__file__))
from make_images import FONT, SERIF, esc, write  # noqa: E402


def lipstick(x, y, s, body, bullet):
    return f'''<g transform="translate({x},{y}) scale({s})">
<rect x="0" y="120" width="70" height="130" rx="8" fill="#2b1d22"/>
<rect x="4" y="124" width="62" height="18" fill="url(#gold)"/>
<rect x="10" y="60" width="50" height="64" rx="4" fill="url(#gold)"/>
<path d="M16 62 L16 10 Q16 0 30 0 L54 16 L54 62 Z" fill="{bullet}"/>
<path d="M22 58 L22 14" stroke="#ffffff" stroke-width="5" opacity=".25" stroke-linecap="round"/></g>'''


def tube(x, y, s, color, label):
    return f'''<g transform="translate({x},{y}) scale({s})">
<path d="M10 0 H110 L100 200 Q60 214 20 200 Z" fill="#ffffff"/>
<path d="M10 0 H110 L100 200 Q60 214 20 200 Z" fill="{color}" opacity=".35"/>
<rect x="30" y="200" width="60" height="46" rx="8" fill="{color}"/>
<text x="60" y="80" text-anchor="middle" font-family="{SERIF}" font-weight="700" font-size="22" fill="#4a2633">{esc(label)}</text>
<text x="60" y="108" text-anchor="middle" font-family="{FONT}" font-weight="700" font-size="15" fill="#c0392b">SPF50</text>
<rect x="18" y="6" width="10" height="190" rx="5" fill="#ffffff" opacity=".5"/></g>'''


GOLD = '''<linearGradient id="gold" x1="0" x2="1"><stop offset="0" stop-color="#a77d47"/><stop offset=".45" stop-color="#f1d7a7"/><stop offset="1" stop-color="#9a7040"/></linearGradient>'''


def sparkles(points, color='#ffffff', op=.8):
    out = []
    for x, y, r in points:
        out.append(f'<path d="M{x} {y - r} L{x + r * .25} {y - r * .25} L{x + r} {y} L{x + r * .25} {y + r * .25} L{x} {y + r} L{x - r * .25} {y + r * .25} L{x - r} {y} L{x - r * .25} {y - r * .25} Z" fill="{color}" opacity="{op}"/>')
    return '\n'.join(out)


def event_banner(title, sub, tag, c1, c2, art):
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 280" width="600" height="280">
<defs><linearGradient id="bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{c1}"/><stop offset="1" stop-color="{c2}"/></linearGradient>{GOLD}</defs>
<rect width="600" height="280" fill="url(#bg)"/>
<circle cx="470" cy="150" r="130" fill="#ffffff" opacity=".28"/>
<circle cx="470" cy="150" r="90" fill="#ffffff" opacity=".25"/>
{art}
{sparkles([(330, 50, 10), (560, 60, 8), (380, 230, 7)])}
<rect x="36" y="40" width="{len(tag) * 9 + 26}" height="26" rx="13" fill="#7a2e4a"/>
<text x="49" y="58" font-family="{FONT}" font-size="13" font-weight="700" fill="#ffe3ae" letter-spacing="1">{esc(tag)}</text>
<text x="36" y="118" font-family="{SERIF}" font-weight="700" font-size="38" fill="#3d1f2b">{esc(title)}</text>
<text x="38" y="150" font-family="{FONT}" font-size="15" fill="#5b3a46">{esc(sub[0])}</text>
<text x="38" y="172" font-family="{FONT}" font-size="15" fill="#5b3a46">{esc(sub[1])}</text>
<rect x="36" y="196" width="150" height="40" rx="20" fill="#7a2e4a"/>
<text x="111" y="221" text-anchor="middle" font-family="{FONT}" font-size="14" font-weight="700" fill="#ffffff">Xem ngay →</text>
</svg>'''


def campaign_art():
    gift = '''<g transform="translate(150,40)">
<rect x="0" y="50" width="160" height="120" rx="10" fill="#ffffff"/>
<rect x="-10" y="30" width="180" height="34" rx="8" fill="#ffffff"/>
<rect x="70" y="30" width="22" height="140" fill="#c79a5b"/>
<path d="M81 30 C40 -10 20 20 60 30 Z M81 30 C122 -10 142 20 102 30 Z" fill="#c79a5b"/></g>'''
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 420 220" width="420" height="220">
{gift}
{sparkles([(60, 60, 18), (110, 170, 12), (380, 40, 14), (370, 170, 10)], '#ffffff', .9)}
<circle cx="40" cy="140" r="8" fill="#ffffff"/><circle cx="340" cy="110" r="6" fill="#ffffff"/>
</svg>'''


def brand_feature():
    names = ['LUMIÈRE LAB', 'HẠ MỘC', 'SEOUL DEW', 'KIYOMI', 'DERMACALM', 'ROSÉ ATELIER']
    rows = '\n'.join(
        f'<rect x="40" y="{300 + i * 58}" width="320" height="44" rx="22" fill="#ffffff" opacity="{.95 if i % 2 == 0 else .8}"/>'
        f'<text x="200" y="{328 + i * 58}" text-anchor="middle" font-family="{SERIF}" font-weight="700" font-size="18" fill="#4a2633" letter-spacing="2">{esc(n)}</text>'
        for i, n in enumerate(names))
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 760" width="400" height="760">
<defs><linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7a2e4a"/><stop offset=".55" stop-color="#a8435f"/><stop offset="1" stop-color="#f2c3b4"/></linearGradient>{GOLD}</defs>
<rect width="400" height="760" fill="url(#bg)"/>
<circle cx="340" cy="90" r="120" fill="#ffffff" opacity=".08"/>
<circle cx="40" cy="700" r="160" fill="#ffffff" opacity=".12"/>
{sparkles([(320, 70, 14), (70, 220, 9), (350, 260, 8)], '#ffe3ae', .9)}
<text x="40" y="96" font-family="{FONT}" font-size="15" font-weight="700" fill="#ffe3ae" letter-spacing="3">LUMIÈRE BEAUTY</text>
<text x="40" y="150" font-family="{SERIF}" font-weight="700" font-size="44" fill="#ffffff">Thương hiệu</text>
<text x="40" y="200" font-family="{SERIF}" font-weight="700" font-size="44" fill="#ffffff">nổi bật</text>
<text x="40" y="240" font-family="{FONT}" font-size="15" fill="#f6dfe6">Chính hãng · nguồn gốc rõ ràng</text>
{rows}
<rect x="40" y="660" width="200" height="46" rx="23" fill="#ffffff"/>
<text x="140" y="689" text-anchor="middle" font-family="{FONT}" font-size="15" font-weight="700" fill="#7a2e4a">Khám phá ngay →</text>
</svg>'''


def main():
    write('media/banners/campaign.svg', campaign_art())
    write('media/banners/event-1.svg', event_banner(
        'Tuần lễ son môi', ('Son lì, son dưỡng có màu', 'Thử màu trên mô hình 3D'), 'SỰ KIỆN', '#fde4e6', '#f1a7b1',
        lipstick(400, 40, .8, '#2b1d22', '#a3313d') + lipstick(470, 60, .7, '#2b1d22', '#e27c94')))
    write('media/banners/event-2.svg', event_banner(
        'Lá chắn chống nắng', ('Chọn theo loại da', 'SPF50 PA++++ mỗi ngày'), 'MÙA LỄ HỘI', '#fff4dc', '#f6c983',
        tube(400, 34, .9, '#f0b962', 'SUN') + tube(480, 60, .75, '#8fc1e3', 'AQUA')))
    write('media/banners/brand-feature.svg', brand_feature())
    print('Đã vẽ 4 banner trang chủ.')


if __name__ == '__main__':
    main()
