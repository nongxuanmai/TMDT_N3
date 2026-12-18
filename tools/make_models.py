#!/usr/bin/env python3
"""
Tạo mô hình GLB MẪU cho LUMIERE BEAUTY (chai serum nhỏ giọt, hũ kem, son thỏi, tuýp kem chống nắng, chai pump).
Hình học dựng bằng mặt tròn xoay (lathe) + tiết diện biến thiên, nhiều vật liệu PBR, nhãn in bằng texture PNG.

Đây là TÀI NGUYÊN MẪU do nhóm tự tạo (không dùng tài nguyên có bản quyền) - cần thay bằng mô hình Blender thật
của nhóm theo hướng dẫn docs/BLENDER_3D.md. Quy ước: trục Y hướng lên, mặt trước sản phẩm (nhãn) nhìn về +Z,
gốc tọa độ ở tâm đáy, đơn vị mét (viewer tự chuẩn hóa kích thước).

Chạy:  python3 tools/make_models.py  (cần numpy, Pillow)
"""
import io
import json
import math
import os
import struct
import sys

import numpy as np
from PIL import Image, ImageDraw, ImageFont

OUT = os.path.join(os.path.dirname(__file__), '..', 'public', 'models')
FONT_SERIF = '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Bold.ttf'
FONT_SANS = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'
SEG = 72


# ------------------------------------------------------------------ geometry helpers
class Mesh:
    def __init__(self):
        self.pos, self.uv, self.idx = [], [], []

    def add_grid(self, rings, uvs=None):
        """rings: list (rows) of list (cols) of xyz. Nối thành lưới tam giác."""
        base = len(self.pos)
        rows, cols = len(rings), len(rings[0])
        for i in range(rows):
            for j in range(cols):
                self.pos.append(rings[i][j])
                self.uv.append(uvs[i][j] if uvs else (j / (cols - 1), 1 - i / max(rows - 1, 1)))
        for i in range(rows - 1):
            for j in range(cols - 1):
                a = base + i * cols + j
                b = a + 1
                c = a + cols
                d = c + 1
                self.idx += [a, b, c, b, d, c]  # CCW nhìn từ ngoài -> pháp tuyến hướng ra

    def add_disk(self, y, r, up=True, slope=0.0, center=(0, 0)):
        """Nắp tròn (có thể nghiêng: y = y + slope * x)."""
        base = len(self.pos)
        cx, cz = center
        self.pos.append((cx, y, cz))
        self.uv.append((0.5, 0.5))
        for j in range(SEG + 1):
            t = 2 * math.pi * j / SEG
            x, z = cx + r * math.sin(t), cz + r * math.cos(t)
            self.pos.append((x, y + slope * (x - cx), z))
            self.uv.append((0.5 + 0.5 * math.sin(t), 0.5 + 0.5 * math.cos(t)))
        for j in range(SEG):
            a, b = base + 1 + j, base + 2 + j
            self.idx += ([base, a, b] if up else [base, b, a])

    def arrays(self):
        p = np.array(self.pos, dtype=np.float32)
        idx = np.array(self.idx, dtype=np.uint32).reshape(-1, 3)
        n = np.zeros_like(p)
        tri = p[idx]
        fn = np.cross(tri[:, 1] - tri[:, 0], tri[:, 2] - tri[:, 0])
        for k in range(3):
            np.add.at(n, idx[:, k], fn)
        ln = np.linalg.norm(n, axis=1, keepdims=True)
        ln[ln == 0] = 1
        n = (n / ln).astype(np.float32)
        return p, n, np.array(self.uv, dtype=np.float32), idx.flatten()


def lathe(mesh, profile, u0=0.0, u1=1.0):
    """profile: [(r, y)] từ dưới lên. Mặt trước (u=0.5) hướng +Z."""
    rings, uvs = [], []
    ys = [p[1] for p in profile]
    ymin, ymax = min(ys), max(ys)
    for (r, y) in profile:
        ring, ruv = [], []
        for j in range(SEG + 1):
            u = j / SEG
            t = (u - 0.5) * 2 * math.pi
            ring.append((r * math.sin(t), y, r * math.cos(t)))
            ruv.append((u0 + (u1 - u0) * u, 1 - (y - ymin) / max(ymax - ymin, 1e-6)))
        rings.append(ring)
        uvs.append(ruv)
    mesh.add_grid(rings, uvs)


def rounded(r, y0, y1, rad, steps=6):
    """Profile thân trụ bo cạnh dưới & trên."""
    pts = []
    for k in range(steps + 1):
        a = -math.pi / 2 + (math.pi / 2) * k / steps
        pts.append((r - rad + rad * math.cos(a), y0 + rad + rad * math.sin(a)))
    for k in range(steps + 1):
        a = (math.pi / 2) * k / steps
        pts.append((r - rad + rad * math.cos(a), y1 - rad + rad * math.sin(a)))
    return pts


def transform(mesh, fn_pos):
    mesh.pos = [fn_pos(p) for p in mesh.pos]


# ------------------------------------------------------------------ textures
def label_png(brand, title, sub, bg, fg, accent, w=2048, h=512, frosted=False):
    img = Image.new('RGBA', (w, h), bg)
    d = ImageDraw.Draw(img)
    cx = w // 2
    fb = ImageFont.truetype(FONT_SERIF, 92)
    ft = ImageFont.truetype(FONT_SANS, 60)
    fs = ImageFont.truetype(FONT_SANS, 38)
    d.text((cx, h * 0.30), brand, font=fb, fill=fg, anchor='mm')
    d.line([(cx - 90, h * 0.44), (cx + 90, h * 0.44)], fill=accent, width=3)
    d.text((cx, h * 0.57), title, font=ft, fill=fg, anchor='mm')
    d.text((cx, h * 0.72), sub, font=fs, fill=fg, anchor='mm')
    buf = io.BytesIO()
    img.save(buf, 'PNG', optimize=True)
    return buf.getvalue()


# ------------------------------------------------------------------ GLB writer
class Glb:
    def __init__(self, name):
        self.name = name
        self.bin = bytearray()
        self.gltf = {
            'asset': {'version': '2.0', 'generator': 'LUMIERE make_models.py (mô hình mẫu)'},
            'scene': 0, 'scenes': [{'name': name, 'nodes': [0]}],
            'nodes': [{'name': name, 'children': []}],
            'meshes': [], 'materials': [], 'accessors': [], 'bufferViews': [], 'buffers': [],
        }

    def _view(self, data, target=None):
        while len(self.bin) % 4:
            self.bin.append(0)
        off = len(self.bin)
        self.bin += data
        v = {'buffer': 0, 'byteOffset': off, 'byteLength': len(data)}
        if target:
            v['target'] = target
        self.gltf['bufferViews'].append(v)
        return len(self.gltf['bufferViews']) - 1

    def _acc(self, arr, comp, typ, target, minmax=False):
        view = self._view(arr.tobytes(), target)
        a = {'bufferView': view, 'componentType': comp, 'count': int(arr.shape[0] if arr.ndim > 1 else arr.size), 'type': typ}
        if minmax:
            a['min'] = [float(x) for x in arr.min(axis=0)]
            a['max'] = [float(x) for x in arr.max(axis=0)]
        self.gltf['accessors'].append(a)
        return len(self.gltf['accessors']) - 1

    def material(self, name, color, metallic=0.0, roughness=0.5, alpha=None, texture_png=None, double=False):
        m = {'name': name, 'pbrMetallicRoughness': {'baseColorFactor': list(lin(color)) + [1.0 if alpha is None else alpha],
                                                     'metallicFactor': metallic, 'roughnessFactor': roughness}}
        if alpha is not None:
            m['alphaMode'] = 'BLEND'
        if double:
            m['doubleSided'] = True
        if texture_png:
            view = self._view(texture_png)
            self.gltf.setdefault('images', []).append({'bufferView': view, 'mimeType': 'image/png'})
            self.gltf.setdefault('samplers', [{'magFilter': 9729, 'minFilter': 9987, 'wrapS': 33071, 'wrapT': 33071}])
            self.gltf.setdefault('textures', []).append({'source': len(self.gltf['images']) - 1, 'sampler': 0})
            m['pbrMetallicRoughness']['baseColorTexture'] = {'index': len(self.gltf['textures']) - 1}
        self.gltf['materials'].append(m)
        return len(self.gltf['materials']) - 1

    def part(self, name, mesh, mat):
        p, n, uv, idx = mesh.arrays()
        attrs = {
            'POSITION': self._acc(p, 5126, 'VEC3', 34962, True),
            'NORMAL': self._acc(n, 5126, 'VEC3', 34962),
            'TEXCOORD_0': self._acc(uv, 5126, 'VEC2', 34962),
        }
        ind = self._acc(idx.astype(np.uint32), 5125, 'SCALAR', 34963)
        self.gltf['meshes'].append({'name': name, 'primitives': [{'attributes': attrs, 'indices': ind, 'material': mat}]})
        self.gltf['nodes'].append({'name': name, 'mesh': len(self.gltf['meshes']) - 1})
        self.gltf['nodes'][0]['children'].append(len(self.gltf['nodes']) - 1)

    def save(self, path):
        while len(self.bin) % 4:
            self.bin.append(0)
        self.gltf['buffers'] = [{'byteLength': len(self.bin)}]
        js = json.dumps(self.gltf, separators=(',', ':')).encode('utf8')
        while len(js) % 4:
            js += b' '
        total = 12 + 8 + len(js) + 8 + len(self.bin)
        with open(path, 'wb') as f:
            f.write(struct.pack('<4sII', b'glTF', 2, total))
            f.write(struct.pack('<II', len(js), 0x4E4F534A))
            f.write(js)
            f.write(struct.pack('<II', len(self.bin), 0x004E4942))
            f.write(self.bin)
        print('  ', os.path.basename(path), f'{total / 1024:.0f} KB')


def hexrgb(h):
    h = h.lstrip('#')
    return tuple(int(h[i:i + 2], 16) / 255 for i in (0, 2, 4))


def lin(c):
    """sRGB -> tuyến tính (glTF baseColorFactor là giá trị tuyến tính)."""
    return tuple(x / 12.92 if x <= 0.04045 else ((x + 0.055) / 1.055) ** 2.4 for x in c)


# ------------------------------------------------------------------ products
def dropper(name, liquid_hex, title, sub):
    g = Glb(name)
    glass = g.material('Thủy tinh', (0.96, 0.94, 0.93), 0.0, 0.04, alpha=0.16, double=True)
    liquid = g.material('Dung dịch', hexrgb(liquid_hex), 0.0, 0.15, alpha=0.92)
    gold = g.material('Kim loại vàng', (0.83, 0.66, 0.44), 1.0, 0.26)
    rubber = g.material('Núm cao su', (0.12, 0.10, 0.10), 0.0, 0.55)
    label = g.material('Nhãn', (1, 1, 1), 0.0, 0.55, texture_png=label_png('LUMIÈRE LAB', title, sub, (250, 246, 240, 255), (70, 38, 52, 255), (199, 154, 91, 255)))

    m = Mesh(); lathe(m, rounded(0.32, 0.0, 0.62, 0.05) + [(0.29, 0.67), (0.20, 0.735), (0.125, 0.765), (0.12, 0.80)]); m.add_disk(0.0, 0.27, up=False); g.part('Thân chai', m, glass)
    m = Mesh(); lathe(m, rounded(0.295, 0.02, 0.52, 0.04)); m.add_disk(0.52, 0.255); g.part('Dung dịch', m, liquid)
    m = Mesh(); lathe(m, [(0.327, 0.20), (0.327, 0.42)]); g.part('Nhãn', m, label)
    m = Mesh(); lathe(m, rounded(0.14, 0.76, 0.91, 0.02)); m.add_disk(0.91, 0.12); g.part('Khoen', m, gold)
    m = Mesh(); lathe(m, [(0.105, 0.905), (0.108, 0.96), (0.10, 1.03), (0.085, 1.09), (0.06, 1.13), (0.03, 1.15), (0.0, 1.155)]); g.part('Núm bóp', m, rubber)
    return g


def jar(name, lid_hex, title, sub, lid_metal=True):
    g = Glb(name)
    body = g.material('Hũ sứ', (0.97, 0.96, 0.94), 0.0, 0.22)
    lid = g.material('Nắp', hexrgb(lid_hex), 1.0 if lid_metal else 0.0, 0.25 if lid_metal else 0.4)
    label = g.material('Nhãn', (1, 1, 1), 0.0, 0.6, texture_png=label_png('LUMIÈRE', title, sub, (255, 255, 255, 0), (88, 46, 60, 255), (199, 154, 91, 255)))
    label_m = g.gltf['materials'][label]
    label_m['alphaMode'] = 'BLEND'
    m = Mesh(); lathe(m, rounded(0.50, 0.0, 0.40, 0.06) + [(0.43, 0.41), (0.43, 0.45)]); m.add_disk(0.0, 0.44, up=False); g.part('Thân hũ', m, body)
    m = Mesh(); lathe(m, [(0.503, 0.07), (0.503, 0.33)]); g.part('Nhãn', m, label)
    m = Mesh(); lathe(m, rounded(0.52, 0.40, 0.64, 0.035)); m.add_disk(0.64, 0.485); g.part('Nắp', m, lid)
    return g


def lipstick(name, bullet_hex):
    g = Glb(name)
    case = g.material('Vỏ', (0.10, 0.08, 0.09), 0.6, 0.3)
    gold = g.material('Viền vàng', (0.85, 0.67, 0.43), 1.0, 0.22)
    bullet = g.material('Thỏi son', hexrgb(bullet_hex), 0.0, 0.45)
    m = Mesh(); lathe(m, rounded(0.17, 0.0, 0.52, 0.02)); m.add_disk(0.0, 0.15, up=False); m.add_disk(0.52, 0.15); g.part('Vỏ son', m, case)
    m = Mesh(); lathe(m, [(0.175, 0.47), (0.175, 0.53)]); g.part('Viền', m, gold)
    m = Mesh(); lathe(m, [(0.14, 0.52), (0.14, 0.72)]); m.add_disk(0.72, 0.14); g.part('Ống vàng', m, gold)
    # thỏi son: trụ có đỉnh vát nghiêng
    r, y0, c, k = 0.112, 0.70, 1.03, 0.10
    rings, uvs = [], []
    for i, frac in enumerate([0.0, 1.0]):
        ring, ruv = [], []
        for j in range(SEG + 1):
            t = (j / SEG - 0.5) * 2 * math.pi
            x, z = r * math.sin(t), r * math.cos(t)
            y = y0 if frac == 0 else c + k * math.sin(t)
            ring.append((x, y, z)); ruv.append((j / SEG, 1 - frac))
        rings.append(ring); uvs.append(ruv)
    m = Mesh(); m.add_grid(rings, uvs); m.add_disk(c, r, up=True, slope=k / r); g.part('Thỏi son', m, bullet)
    return g


def tube(name, color_hex, title, sub):
    g = Glb(name)
    plastic = g.material('Tuýp', hexrgb(color_hex), 0.0, 0.35, texture_png=label_png('DERMACALM', title, sub, tuple(int(c * 255) for c in hexrgb(color_hex)) + (255,), (60, 50, 60, 255), (199, 154, 91, 255)))
    cap = g.material('Nắp', (0.96, 0.95, 0.93), 0.0, 0.3)
    r0 = 0.22
    m = Mesh(); lathe(m, rounded(r0, 0.0, 0.2, 0.03)); m.add_disk(0.0, 0.19, up=False); g.part('Nắp', m, cap)
    rings, uvs = [], []
    steps = 24
    for i in range(steps + 1):
        t = i / steps
        y = 0.2 + 0.88 * t
        a = r0 * (1 + 0.42 * t ** 1.3)
        b = r0 * (1 - 0.95 * t ** 1.5)
        ring, ruv = [], []
        for j in range(SEG + 1):
            th = (j / SEG - 0.5) * 2 * math.pi
            ring.append((a * math.sin(th), y, b * math.cos(th)))
            ruv.append((j / SEG, 1 - t))
        rings.append(ring); uvs.append(ruv)
    m = Mesh(); m.add_grid(rings, uvs); g.part('Thân tuýp', m, plastic)
    # nẹp hàn đầu tuýp
    w, h, d = r0 * 1.44, 0.07, 0.02
    m = Mesh()
    y1 = 1.08
    corners = [(-w, y1, -d), (w, y1, -d), (w, y1, d), (-w, y1, d), (-w, y1 + h, -d), (w, y1 + h, -d), (w, y1 + h, d), (-w, y1 + h, d)]
    for f in [(0, 1, 2, 3), (4, 7, 6, 5), (3, 2, 6, 7), (1, 0, 4, 5), (0, 3, 7, 4), (2, 1, 5, 6)]:
        base = len(m.pos)
        for vi in f:
            m.pos.append(corners[vi]); m.uv.append((0, 0))
        m.idx += [base, base + 1, base + 2, base, base + 2, base + 3]
    g.part('Nẹp', m, plastic)
    return g


def pump(name, color_hex, title, sub):
    g = Glb(name)
    body = g.material('Thân chai', hexrgb(color_hex), 0.0, 0.18, texture_png=label_png('MỘC LAN', title, sub, tuple(int(c * 255) for c in hexrgb(color_hex)) + (255,), (255, 255, 255, 255), (255, 255, 255, 255)))
    white = g.material('Vòi pump', (0.97, 0.96, 0.95), 0.0, 0.3)
    gold = g.material('Khoen', (0.83, 0.66, 0.44), 1.0, 0.28)
    m = Mesh(); lathe(m, rounded(0.30, 0.0, 0.74, 0.05) + [(0.24, 0.80), (0.14, 0.85), (0.11, 0.87)]); m.add_disk(0.0, 0.25, up=False); g.part('Thân chai', m, body)
    m = Mesh(); lathe(m, rounded(0.125, 0.85, 0.95, 0.015)); m.add_disk(0.95, 0.11); g.part('Khoen', m, gold)
    m = Mesh(); lathe(m, [(0.035, 0.94), (0.035, 1.08)]); g.part('Cần pump', m, white)
    m = Mesh(); lathe(m, rounded(0.10, 1.07, 1.18, 0.025)); m.add_disk(1.07, 0.08, up=False); m.add_disk(1.18, 0.075); g.part('Đầu pump', m, white)
    m = Mesh(); lathe(m, [(0.026, 0.0), (0.026, 0.20)]); m.add_disk(0.20, 0.026)
    transform(m, lambda p: (p[1] + 0.06, 1.13 + p[0], p[2]))  # quay trục Y -> trục X
    g.part('Vòi', m, white)
    return g


def main():
    os.makedirs(OUT, exist_ok=True)
    models = {
        'serum-blush': dropper('serum-blush', '#e8917a', 'NIACINAMIDE 10%', '+ ZINC  ·  30 ml'),
        'serum-amber': dropper('serum-amber', '#d9861f', 'VITAMIN C 15%', 'BRIGHTENING  ·  30 ml'),
        'jar-ivory': jar('jar-ivory', '#d6b47e', 'CERAMIDE', 'BARRIER CREAM  ·  50 ml'),
        'jar-rose': jar('jar-rose', '#c48a83', 'PEPTIDE', 'NIGHT CREAM  ·  50 ml'),
        'lipstick': lipstick('lipstick', '#a3313d'),
        'tube-sun': tube('tube-sun', '#f8e6cf', 'MINERAL SPF50+', 'PA++++  ·  50 ml'),
        'pump-grapefruit': pump('pump-grapefruit', '#e99a90', 'BƯỞI HỒNG', 'SỮA TẮM  ·  500 ml'),
    }
    print('Tạo mô hình GLB mẫu ->', os.path.abspath(OUT))
    for n, g in models.items():
        g.save(os.path.join(OUT, n + '.glb'))


if __name__ == '__main__':
    sys.exit(main())
