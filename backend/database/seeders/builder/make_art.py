"""Draws the demo dish builder's ingredient pictures as SVG.

Run from this folder: python make_art.py  (stdlib only, deterministic).

Every picture of a dish shares one canvas so the layers line up:
  board / bowl / plate (seen from above): 512 x 512, dish centred at 256,256;
  stack (burger, seen from the side): 512 wide, its own height, the layer
  filling it from edge to edge.
Only plain shapes, gradients and opacity: no filters or masks, so the
pictures draw the same in browsers and in the app (flutter_svg).
"""

import math
import os
import random

HERE = os.path.dirname(os.path.abspath(__file__))
C = 256  # centre of the square canvas


# ---------------------------------------------------------------- helpers

def svg(body, w=512, h=512, defs=''):
    defs_block = f'<defs>{defs}</defs>' if defs else ''
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" width="{w}" height="{h}">'
            f'{defs_block}{body}</svg>\n')


def save(dish, name, content):
    folder = os.path.join(HERE, dish)
    os.makedirs(folder, exist_ok=True)
    with open(os.path.join(folder, name + '.svg'), 'w', encoding='utf8', newline='\n') as f:
        f.write(content)


def f(v):
    return f'{v:.1f}'.rstrip('0').rstrip('.')


def radial(id_, stops, cx='50%', cy='50%', r='50%', fx=None, fy=None):
    focus = f' fx="{fx}" fy="{fy}"' if fx else ''
    s = ''.join(f'<stop offset="{o}" stop-color="{c}"{"" if a is None else f" stop-opacity=\"{a}\""}/>' for o, c, a in stops)
    return f'<radialGradient id="{id_}" cx="{cx}" cy="{cy}" r="{r}"{focus}>{s}</radialGradient>'


def linear(id_, stops, x1=0, y1=0, x2=0, y2=1):
    s = ''.join(f'<stop offset="{o}" stop-color="{c}"{"" if a is None else f" stop-opacity=\"{a}\""}/>' for o, c, a in stops)
    return f'<linearGradient id="{id_}" x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}">{s}</linearGradient>'


def blob(cx, cy, r, rnd, points=12, wobble=0.18, closed=True):
    """A smooth irregular closed shape around cx,cy."""
    pts = []
    for i in range(points):
        a = 2 * math.pi * i / points
        rr = r * (1 + rnd.uniform(-wobble, wobble))
        pts.append((cx + rr * math.cos(a), cy + rr * math.sin(a)))
    return smooth(pts, closed)


def ellipse_blob(cx, cy, rx, ry, rot, rnd, points=12, wobble=0.12):
    pts = []
    for i in range(points):
        a = 2 * math.pi * i / points
        k = 1 + rnd.uniform(-wobble, wobble)
        x, y = rx * k * math.cos(a), ry * k * math.sin(a)
        c, s = math.cos(rot), math.sin(rot)
        pts.append((cx + x * c - y * s, cy + x * s + y * c))
    return smooth(pts, True)


def smooth(pts, closed=True):
    """Catmull-Rom through the points, as cubic Béziers."""
    n = len(pts)
    if n < 3:
        return ''
    d = f'M{f(pts[0][0])},{f(pts[0][1])}'
    rng = range(n) if closed else range(n - 1)
    for i in rng:
        p0 = pts[(i - 1) % n] if closed or i > 0 else pts[i]
        p1 = pts[i]
        p2 = pts[(i + 1) % n]
        p3 = pts[(i + 2) % n] if closed or i + 2 < n else p2
        c1 = (p1[0] + (p2[0] - p0[0]) / 6, p1[1] + (p2[1] - p0[1]) / 6)
        c2 = (p2[0] - (p3[0] - p1[0]) / 6, p2[1] - (p3[1] - p1[1]) / 6)
        d += f' C{f(c1[0])},{f(c1[1])} {f(c2[0])},{f(c2[1])} {f(p2[0])},{f(p2[1])}'
    return d + (' Z' if closed else '')


def scatter(rnd, count, radius, min_dist, cx=C, cy=C, inner=0, tries=4000):
    """Points spread evenly-ish over a disc (or ring)."""
    pts = []
    t = 0
    while len(pts) < count and t < tries:
        t += 1
        a = rnd.uniform(0, 2 * math.pi)
        r = math.sqrt(rnd.uniform((inner / radius) ** 2, 1)) * radius
        p = (cx + r * math.cos(a), cy + r * math.sin(a))
        if all((p[0] - q[0]) ** 2 + (p[1] - q[1]) ** 2 >= min_dist ** 2 for q in pts):
            pts.append(p)
    return pts


def scatter_in(rnd, count, regions, min_dist, tries=6000):
    """Points spread over several ellipses (cx, cy, rx, ry, rot)."""
    pts = []
    t = 0
    while len(pts) < count and t < tries:
        t += 1
        cx, cy, rx, ry, rot = regions[t % len(regions)]
        a = rnd.uniform(0, 2 * math.pi)
        r = math.sqrt(rnd.uniform(0, 1))
        x, y = rx * r * math.cos(a), ry * r * math.sin(a)
        c, s = math.cos(rot), math.sin(rot)
        p = (cx + x * c - y * s, cy + x * s + y * c)
        if all((p[0] - q[0]) ** 2 + (p[1] - q[1]) ** 2 >= min_dist ** 2 for q in pts):
            pts.append(p)
    return pts


def shadow(cx, cy, rx, ry, opacity=0.22, rot=0):
    return (f'<ellipse cx="{f(cx)}" cy="{f(cy)}" rx="{f(rx)}" ry="{f(ry)}" fill="#000" opacity="{opacity}"'
            f' transform="rotate({f(math.degrees(rot))} {f(cx)} {f(cy)})"/>')


def stable(text):
    return sum((i + 1) * ord(ch) for i, ch in enumerate(text))


def rot(cx, cy, deg):
    return f'transform="rotate({f(deg)} {f(cx)} {f(cy)})"'


# ------------------------------------------------- small ingredient shapes
# Each returns SVG for one piece at x,y with rotation a (degrees) and size s.

def pepperoni(x, y, a, s, rnd):
    out = shadow(x + 2, y + 3, s, s * 0.96, 0.25)
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s)}" fill="url(#pep)"/>'
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s * 0.93)}" fill="none" stroke="#7a1410" stroke-width="{f(s * 0.12)}" opacity="0.55"/>'
    for _ in range(5):
        r = rnd.uniform(0, s * 0.6)
        t = rnd.uniform(0, 6.28)
        out += f'<circle cx="{f(x + r * math.cos(t))}" cy="{f(y + r * math.sin(t))}" r="{f(rnd.uniform(1.2, 2.6))}" fill="#f6c7a8" opacity="0.8"/>'
    out += f'<ellipse cx="{f(x - s * 0.35)}" cy="{f(y - s * 0.4)}" rx="{f(s * 0.35)}" ry="{f(s * 0.18)}" fill="#fff" opacity="0.22" {rot(x - s * .35, y - s * .4, -30)}/>'
    return out


def mushroom(x, y, a, s, rnd):
    w = s
    d = (f'M{f(x - w)},{f(y)} C{f(x - w)},{f(y - w * 1.05)} {f(x + w)},{f(y - w * 1.05)} {f(x + w)},{f(y)}'
         f' C{f(x + w * 0.9)},{f(y + w * 0.12)} {f(x + w * 0.45)},{f(y + w * 0.1)} {f(x + w * 0.32)},{f(y + w * 0.12)}'
         f' L{f(x + w * 0.36)},{f(y + w * 0.85)} C{f(x + w * 0.2)},{f(y + w)} {f(x - w * 0.2)},{f(y + w)} {f(x - w * 0.36)},{f(y + w * 0.85)}'
         f' L{f(x - w * 0.32)},{f(y + w * 0.12)} C{f(x - w * 0.45)},{f(y + w * 0.1)} {f(x - w * 0.9)},{f(y + w * 0.12)} {f(x - w)},{f(y)} Z')
    out = f'<g {rot(x, y, a)}>'
    out += f'<path d="{d}" fill="#000" opacity="0.18" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="url(#mush)" stroke="#8a6a45" stroke-width="1.6"/>'
    out += f'<path d="M{f(x - w * 0.78)},{f(y - w * 0.12)} C{f(x - w * 0.6)},{f(y - w * 0.75)} {f(x + w * 0.6)},{f(y - w * 0.75)} {f(x + w * 0.78)},{f(y - w * 0.12)}" fill="none" stroke="#b08a60" stroke-width="2" opacity="0.6"/>'
    return out + '</g>'


def olive(x, y, a, s, rnd):
    out = shadow(x + 1.5, y + 2, s, s * 0.95, 0.25)
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s)}" fill="#1f1d1c"/>'
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s * 0.45)}" fill="#5a4a3a"/>'
    out += f'<path d="M{f(x - s * 0.7)},{f(y - s * 0.3)} A{f(s * 0.8)},{f(s * 0.8)} 0 0 1 {f(x + s * 0.1)},{f(y - s * 0.78)}" fill="none" stroke="#fff" stroke-width="1.6" opacity="0.35"/>'
    return out


def ring(x, y, a, s, rnd, outer, inner, width=None, stroke=None):
    """A sliced ring (pepper, onion, jalapeño) seen from above, a bit irregular."""
    out = f'<g {rot(x, y, a)}>'
    out += f'<ellipse cx="{f(x + 2)}" cy="{f(y + 3)}" rx="{f(s)}" ry="{f(s * 0.82)}" fill="none" stroke="#000" stroke-width="{f(width or s * 0.32)}" opacity="0.16"/>'
    out += f'<ellipse cx="{f(x)}" cy="{f(y)}" rx="{f(s)}" ry="{f(s * 0.82)}" fill="none" stroke="{outer}" stroke-width="{f(width or s * 0.32)}"/>'
    out += f'<ellipse cx="{f(x)}" cy="{f(y)}" rx="{f(s * 0.86)}" ry="{f(s * 0.7)}" fill="none" stroke="{inner}" stroke-width="{f((width or s * 0.32) * 0.35)}" opacity="0.85"/>'
    return out + '</g>'


def arc_strip(x, y, a, s, rnd, color, edge):
    """A curved strip (pepper, onion slice)."""
    out = f'<g {rot(x, y, a)}>'
    d = f'M{f(x - s)},{f(y)} Q{f(x)},{f(y - s * 0.9)} {f(x + s)},{f(y)}'
    out += f'<path d="{d}" fill="none" stroke="#000" stroke-width="{f(s * 0.36)}" stroke-linecap="round" opacity="0.16" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="none" stroke="{edge}" stroke-width="{f(s * 0.36)}" stroke-linecap="round"/>'
    out += f'<path d="{d}" fill="none" stroke="{color}" stroke-width="{f(s * 0.22)}" stroke-linecap="round"/>'
    return out + '</g>'


def tomato_half(x, y, a, s, rnd):
    out = shadow(x + 2, y + 3, s, s, 0.22)
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s)}" fill="#c62a1f"/>'
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s * 0.84)}" fill="#e2463a"/>'
    for i in range(3):
        t = math.radians(a + i * 120)
        cx, cy = x + s * 0.42 * math.cos(t), y + s * 0.42 * math.sin(t)
        out += f'<ellipse cx="{f(cx)}" cy="{f(cy)}" rx="{f(s * 0.3)}" ry="{f(s * 0.22)}" fill="#f6a38c" {rot(cx, cy, a + i * 120)}/>'
        out += f'<circle cx="{f(cx)}" cy="{f(cy)}" r="{f(s * 0.07)}" fill="#f9e3b0"/>'
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s * 0.16)}" fill="#f4b49a"/>'
    return out


def leaf(x, y, a, s, rnd, fill='#3f8f3a', vein='#2c6b28', light='#6bbf56'):
    d = (f'M{f(x - s)},{f(y)} C{f(x - s * 0.5)},{f(y - s * 0.62)} {f(x + s * 0.5)},{f(y - s * 0.62)} {f(x + s)},{f(y)}'
         f' C{f(x + s * 0.5)},{f(y + s * 0.62)} {f(x - s * 0.5)},{f(y + s * 0.62)} {f(x - s)},{f(y)} Z')
    out = f'<g {rot(x, y, a)}>'
    out += f'<path d="{d}" fill="#000" opacity="0.16" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="{fill}"/>'
    out += f'<path d="M{f(x - s * 0.95)},{f(y)} L{f(x + s * 0.85)},{f(y)}" stroke="{vein}" stroke-width="1.4" opacity="0.8"/>'
    out += f'<path d="M{f(x - s * 0.5)},{f(y - s * 0.2)} C{f(x - s * 0.1)},{f(y - s * 0.42)} {f(x + s * 0.3)},{f(y - s * 0.4)} {f(x + s * 0.6)},{f(y - s * 0.15)}" stroke="{light}" stroke-width="1.6" fill="none" opacity="0.6"/>'
    return out + '</g>'


def chunk(x, y, a, s, rnd, fill, dark, light=None, sear=True):
    """An irregular cooked piece (chicken, beef, falafel crumbs)."""
    d = ellipse_blob(x, y, s, s * rnd.uniform(0.6, 0.85), math.radians(a), rnd, 9, 0.18)
    out = f'<path d="{d}" fill="#000" opacity="0.18" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="{fill}"/>'
    if sear:
        for k in (-0.35, 0.05, 0.42):
            t = math.radians(a + 90)
            cx, cy = x + k * s * math.cos(math.radians(a)), y + k * s * math.sin(math.radians(a))
            out += (f'<path d="M{f(cx - 0.55 * s * math.cos(t))},{f(cy - 0.55 * s * math.sin(t))} L{f(cx + 0.55 * s * math.cos(t))},{f(cy + 0.55 * s * math.sin(t))}"'
                    f' stroke="{dark}" stroke-width="{f(s * 0.16)}" stroke-linecap="round" opacity="0.7"/>')
    if light:
        out += f'<ellipse cx="{f(x - s * 0.3)}" cy="{f(y - s * 0.25)}" rx="{f(s * 0.35)}" ry="{f(s * 0.16)}" fill="{light}" opacity="0.5" {rot(x, y, a)}/>'
    return out


def ball(x, y, s, fill, dark, light):
    out = shadow(x + 3, y + 4, s, s * 0.9, 0.28)
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s)}" fill="{fill}"/>'
    out += f'<circle cx="{f(x + s * 0.18)}" cy="{f(y + s * 0.2)}" r="{f(s * 0.78)}" fill="{dark}" opacity="0.35"/>'
    out += f'<circle cx="{f(x - s * 0.32)}" cy="{f(y - s * 0.34)}" r="{f(s * 0.34)}" fill="{light}" opacity="0.55"/>'
    return out


def cube(x, y, a, s, top, side, edge):
    out = f'<g {rot(x, y, a)}>'
    out += f'<rect x="{f(x - s + 2)}" y="{f(y - s + 3)}" width="{f(2 * s)}" height="{f(2 * s)}" rx="{f(s * 0.25)}" fill="#000" opacity="0.18"/>'
    out += f'<rect x="{f(x - s)}" y="{f(y - s)}" width="{f(2 * s)}" height="{f(2 * s)}" rx="{f(s * 0.25)}" fill="{side}"/>'
    out += f'<rect x="{f(x - s)}" y="{f(y - s)}" width="{f(1.7 * s)}" height="{f(1.7 * s)}" rx="{f(s * 0.22)}" fill="{top}"/>'
    out += f'<rect x="{f(x - s)}" y="{f(y - s)}" width="{f(2 * s)}" height="{f(2 * s)}" rx="{f(s * 0.25)}" fill="none" stroke="{edge}" stroke-width="1"/>'
    return out + '</g>'


def kernel(x, y, a, s, fill='#f6c445', dark='#d9a21a'):
    return (f'<g {rot(x, y, a)}><rect x="{f(x - s)}" y="{f(y - s * 0.8)}" width="{f(2 * s)}" height="{f(1.6 * s)}" rx="{f(s * 0.6)}" fill="{dark}"/>'
            f'<rect x="{f(x - s * 0.8)}" y="{f(y - s * 0.75)}" width="{f(1.5 * s)}" height="{f(1.2 * s)}" rx="{f(s * 0.5)}" fill="{fill}"/></g>')


def slice_round(x, y, a, s, rind, flesh, seeds, centre=None):
    """Cucumber / jalapeño slices seen from above."""
    out = shadow(x + 2, y + 3, s, s, 0.2)
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s)}" fill="{rind}"/>'
    out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s * 0.86)}" fill="{flesh}"/>'
    if centre:
        out += f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(s * 0.45)}" fill="{centre}"/>'
    for i in range(6):
        t = math.radians(a + i * 60)
        out += f'<ellipse cx="{f(x + s * 0.4 * math.cos(t))}" cy="{f(y + s * 0.4 * math.sin(t))}" rx="{f(s * 0.12)}" ry="{f(s * 0.07)}" fill="{seeds}" {rot(x + s * 0.4 * math.cos(t), y + s * 0.4 * math.sin(t), a + i * 60)}/>'
    return out


def drizzle(rnd, regions, color, width, count, opacity=0.95, highlight='#ffffff'):
    """Zig-zag sauce lines over the dish."""
    out = ''
    for i in range(count):
        cx, cy, rx, ry, r_ = regions[i % len(regions)]
        pts = []
        steps = 9
        y0 = cy - ry * 0.85
        for k in range(steps):
            t = k / (steps - 1)
            yy = y0 + t * ry * 1.7
            span = rx * math.sqrt(max(0.0, 1 - ((yy - cy) / ry) ** 2)) * 0.9
            xx = cx + (span if k % 2 == 0 else -span) * rnd.uniform(0.7, 1.0)
            c, s = math.cos(r_), math.sin(r_)
            px, py = xx - cx, yy - cy
            pts.append((cx + px * c - py * s, cy + px * s + py * c))
        d = smooth(pts, closed=False)
        out += f'<path d="{d}" fill="none" stroke="#000" stroke-width="{f(width)}" stroke-linecap="round" stroke-linejoin="round" opacity="0.15" transform="translate(1.5 2.5)"/>'
        out += f'<path d="{d}" fill="none" stroke="{color}" stroke-width="{f(width)}" stroke-linecap="round" stroke-linejoin="round" opacity="{opacity}"/>'
        out += f'<path d="{d}" fill="none" stroke="{highlight}" stroke-width="{f(width * 0.25)}" stroke-linecap="round" opacity="0.35" transform="translate(-1 -1.5)"/>'
    return out


# ------------------------------------------------------------- the pizza

PIZZA_DEFS = (radial('pep', [(0, '#d2412d', None), (0.75, '#b5291c', None), (1, '#8e1c12', None)])
              + radial('mush', [(0, '#f3e6cf', None), (1, '#d9c3a0', None)]))


def pizza():
    r = random.Random(11)

    def crust(name, edge, mid, inner, char, width):
        d = radial('crust', [(0, inner, None), (0.78, inner, None), (0.86, mid, None), (0.95, edge, None), (1, char, None)])
        body = shadow(C + 4, C + 8, 214, 212, 0.35)
        body += f'<path d="{blob(C, C, 208, r, 36, 0.012)}" fill="url(#crust)"/>'
        body += f'<path d="{blob(C, C, 208 - width, r, 30, 0.015)}" fill="{inner}" opacity="0.9"/>'
        for _ in range(70):
            a = r.uniform(0, 6.28)
            rr = r.uniform(208 - width + 2, 205)
            body += f'<ellipse cx="{f(C + rr * math.cos(a))}" cy="{f(C + rr * math.sin(a))}" rx="{f(r.uniform(2, 6))}" ry="{f(r.uniform(1.2, 3))}" fill="{char}" opacity="{f(r.uniform(.25, .6))}" {rot(C + rr * math.cos(a), C + rr * math.sin(a), math.degrees(a) + 90)}/>'
        for _ in range(26):
            a = r.uniform(0, 6.28)
            rr = r.uniform(196, 206)
            body += f'<ellipse cx="{f(C + rr * math.cos(a))}" cy="{f(C + rr * math.sin(a))}" rx="{f(r.uniform(5, 12))}" ry="3" fill="#fff" opacity="0.12" {rot(C + rr * math.cos(a), C + rr * math.sin(a), math.degrees(a) + 90)}/>'
        save('pizza', name, svg(body, defs=d))

    crust('crust-classic', '#c9873e', '#dda35a', '#f1d59e', '#7a4318', 28)
    crust('crust-thin', '#b9752f', '#d19449', '#efd29a', '#5b2e10', 14)
    crust('crust-wholewheat', '#9a6431', '#b37d45', '#d9b582', '#5a3415', 24)

    def sauce(name, base, light, dark, fleck=None, flecks=0):
        d = radial('sauce', [(0, light, None), (0.7, base, None), (1, dark, None)])
        body = f'<path d="{blob(C, C, 180, r, 28, 0.03)}" fill="url(#sauce)"/>'
        for _ in range(40):
            p = scatter(r, 1, 165, 0)[0]
            body += f'<ellipse cx="{f(p[0])}" cy="{f(p[1])}" rx="{f(r.uniform(4, 12))}" ry="{f(r.uniform(2, 5))}" fill="{light}" opacity="0.35" {rot(p[0], p[1], r.uniform(0, 180))}/>'
        for _ in range(flecks):
            p = scatter(r, 1, 168, 0)[0]
            body += f'<circle cx="{f(p[0])}" cy="{f(p[1])}" r="{f(r.uniform(1.2, 2.6))}" fill="{fleck}" opacity="0.8"/>'
        save('pizza', name, svg(body, defs=d))

    sauce('sauce-tomato', '#c23a22', '#e0603d', '#9c2714', '#3f6b25', 30)
    sauce('sauce-white', '#efe3c9', '#fbf5e8', '#dbc9a3', '#c9b98d', 60)
    sauce('sauce-pesto', '#6f8f2f', '#93ad4c', '#4f6a1e', '#2f4212', 90)
    sauce('sauce-bbq', '#6e2414', '#8f3a22', '#4a170c', '#2c0d06', 20)

    def cheese(name, colours):
        body = ''
        pts = scatter(r, 46, 150, 30)
        for i, p in enumerate(pts):
            col = colours[i % len(colours)]
            body += f'<path d="{blob(p[0], p[1], r.uniform(26, 38), r, 10, 0.28)}" fill="{col}" opacity="0.96"/>'
        for p in scatter(r, 60, 160, 12):
            body += f'<ellipse cx="{f(p[0])}" cy="{f(p[1])}" rx="{f(r.uniform(3, 8))}" ry="{f(r.uniform(2, 5))}" fill="#d99a3b" opacity="{f(r.uniform(.25, .55))}"/>'
        for p in scatter(r, 30, 150, 20):
            body += f'<ellipse cx="{f(p[0])}" cy="{f(p[1])}" rx="{f(r.uniform(6, 12))}" ry="3" fill="#fff" opacity="0.35" {rot(p[0], p[1], r.uniform(-40, 40))}/>'
        save('pizza', name, svg(body))

    cheese('cheese-mozzarella', ['#fff4d6', '#fdebbf', '#fff8e6'])
    cheese('cheese-four', ['#fff4d6', '#f4b544', '#fdebbf', '#f7f1e3'])

    def toppings(name, piece, count, min_dist, radius=160, defs=PIZZA_DEFS):
        rr = random.Random(stable(name) % 1000)
        body = ''.join(piece(p[0], p[1], rr.uniform(0, 360), rr) for p in scatter(rr, count, radius, min_dist))
        save('pizza', name, svg(body, defs=defs))

    toppings('pepperoni', lambda x, y, a, rr: pepperoni(x, y, a, rr.uniform(19, 22), rr), 15, 44)
    toppings('mushrooms', lambda x, y, a, rr: mushroom(x, y, a, rr.uniform(15, 19), rr), 13, 42)
    toppings('olives', lambda x, y, a, rr: olive(x, y, a, rr.uniform(7.5, 9.5), rr), 20, 30)
    toppings('green-peppers', lambda x, y, a, rr: arc_strip(x, y, a, rr.uniform(16, 22), rr, '#4f9a2f', '#2f6e1d'), 14, 38)
    toppings('red-onion', lambda x, y, a, rr: arc_strip(x, y, a, rr.uniform(14, 20), rr, '#f3e1ee', '#9a3d7c'), 14, 36)
    toppings('cherry-tomatoes', lambda x, y, a, rr: tomato_half(x, y, a, rr.uniform(13, 15), rr), 12, 42)
    toppings('basil', lambda x, y, a, rr: leaf(x, y, a, rr.uniform(15, 19), rr), 10, 46)
    toppings('jalapenos', lambda x, y, a, rr: slice_round(x, y, a, rr.uniform(10, 12), '#2f7d2a', '#8cc46a', '#f4f1d0'), 16, 32)
    toppings('chicken', lambda x, y, a, rr: chunk(x, y, a, rr.uniform(15, 19), rr, '#e2b47c', '#9c5f2b', '#f6dcb3'), 13, 42)
    toppings('sweetcorn', lambda x, y, a, rr: kernel(x, y, a, rr.uniform(4.5, 5.5)), 60, 16)


# ------------------------------------------------------------ the burger
# Stack layers: 512 wide; the drawing fills its box from top to bottom.

def burger():
    r = random.Random(21)
    W = 512
    L, R = 66, 446  # the bun's edges

    def bun(name, top_light, top_dark, crumb, seeds=False, gloss=0.3):
        # Bottom heel: crumb face on top, browned sides.
        h = 92
        d = linear('heel', [(0, top_light, None), (1, top_dark, None)])
        body = (f'<path d="M{L},28 C{L},18 {L + 20},14 {L + 40},14 L{R - 40},14 C{R - 20},14 {R},18 {R},28'
                f' L{R - 6},62 C{R - 14},84 {R - 60},90 {W / 2},90 C{L + 60},90 {L + 14},84 {L + 6},62 Z" fill="url(#heel)"/>')
        body += f'<path d="M{L},28 C{L},18 {L + 20},14 {L + 40},14 L{R - 40},14 C{R - 20},14 {R},18 {R},28 C{R - 40},40 {L + 40},40 {L},28 Z" fill="{crumb}"/>'
        for _ in range(40):
            x = r.uniform(L + 30, R - 30)
            body += f'<circle cx="{f(x)}" cy="{f(r.uniform(20, 31))}" r="{f(r.uniform(.8, 2))}" fill="#c9a46c" opacity="0.6"/>'
        save('burger', name + '-bottom', svg(body, W, h, d))
        # Crown.
        h = 170
        d = radial('crown', [(0, top_light, None), (0.7, top_dark, None), (1, top_dark, None)], cx='42%', cy='30%', r='75%')
        crown = f'M{L - 6},150 C{L - 10},60 {L + 70},8 {W / 2},8 C{R - 70},8 {R + 10},60 {R + 6},150 C{R - 40},166 {L + 40},166 {L - 6},150 Z'
        body = f'<path d="{crown}" fill="url(#crown)"/>'
        body += f'<path d="M{L - 4},150 C{R - 40},166 {L + 40},166 {R + 4},150" fill="none" stroke="{crumb}" stroke-width="5" opacity="0.8"/>'
        body += f'<path d="M{L + 40},70 C{L + 80},34 {W / 2 - 30},24 {W / 2 + 10},26" fill="none" stroke="#fff" stroke-width="10" stroke-linecap="round" opacity="{gloss}"/>'
        if seeds:
            for _ in range(46):
                x = r.uniform(L + 30, R - 30)
                top = 150 - 140 * math.sqrt(max(0.0, 1 - ((x - W / 2) / (W / 2 - L + 6)) ** 2))
                y = r.uniform(top + 14, 128)
                body += f'<ellipse cx="{f(x)}" cy="{f(y)}" rx="4.2" ry="2.2" fill="#fbf1d6" stroke="#d6b98a" stroke-width="0.8" {rot(x, y, r.uniform(-50, 50))}/>'
        save('burger', name + '-top', svg(body, W, h, d))

    bun('bun-sesame', '#e9a85a', '#b86b26', '#f4dcae', seeds=True)
    bun('bun-brioche', '#d98a3a', '#8f4513', '#f7d9a0', gloss=0.45)
    bun('bun-potato', '#f0c675', '#c98d3a', '#fbe8bd')

    # Lettuce wrap: leaves in place of the bun.
    def wrap(name, h, top):
        body = ''
        for k in range(3):
            pts = []
            for i in range(14):
                x = L - 20 + (R - L + 40) * i / 13
                pts.append((x, (12 if top else 10) + k * 8 + r.uniform(-8, 8)))
            pts += [(R + 20, h - 6), (L - 20, h - 6)]
            body += f'<path d="{smooth(pts)}" fill="{["#5fae3e", "#7cc24f", "#a5d96f"][k]}" opacity="0.95"/>'
        save('burger', name, svg(body, W, h))

    wrap('lettuce-wrap-bottom', 60, False)
    wrap('lettuce-wrap-top', 70, True)

    def patty(name, h, fill, dark, light, crisp=False):
        d = linear('patty', [(0, light, None), (0.45, fill, None), (1, dark, None)])
        path = f'M{L - 12},{h * 0.45} C{L - 14},8 {L + 10},4 {L + 50},4 L{R - 50},4 C{R - 10},4 {R + 14},8 {R + 12},{h * 0.45} C{R + 14},{h - 6} {R - 30},{h - 2} {W / 2},{h - 2} C{L + 30},{h - 2} {L - 14},{h - 6} {L - 12},{h * 0.45} Z'
        body = f'<path d="{path}" fill="url(#patty)"/>'
        for _ in range(90 if crisp else 60):
            x = r.uniform(L, R)
            y = r.uniform(10, h - 10)
            if crisp:
                body += f'<path d="{blob(x, y, r.uniform(3, 6), r, 6, .4)}" fill="{light}" opacity="0.55"/>'
            else:
                body += f'<ellipse cx="{f(x)}" cy="{f(y)}" rx="{f(r.uniform(2, 5))}" ry="{f(r.uniform(1, 2.4))}" fill="{dark}" opacity="0.55"/>'
        save('burger', name, svg(body, W, h, d))

    patty('patty-beef', 74, '#6e3a1f', '#3c1d0e', '#9a5a32')
    patty('patty-chicken', 78, '#d18a35', '#94541a', '#f2bd6b', crisp=True)
    patty('patty-veggie', 72, '#7c6a3a', '#4c3f1e', '#a39158')

    def cheese_slice(name, fill, dark, holes=False):
        # The slice on top, short drips over whatever is below.
        h = 40
        body = (f'<path d="M{L - 18},2 L{R + 18},2 L{R + 12},16 L{R - 30},18 C{R - 38},38 {R - 56},38 {R - 60},18'
                f' L{W / 2 + 40},19 C{W / 2 + 32},36 {W / 2 + 8},36 {W / 2},19 L{L + 80},18'
                f' C{L + 72},32 {L + 52},32 {L + 46},18 L{L - 12},16 Z" fill="{fill}"/>')
        body += f'<path d="M{L - 18},2 L{R + 18},2 L{R + 12},16 L{L - 12},16 Z" fill="{dark}" opacity="0.22"/>'
        body += f'<path d="M{L + 10},6 L{R - 40},6" stroke="#fff" stroke-width="2.5" stroke-linecap="round" opacity="0.35"/>'
        if holes:
            for x in (L + 70, W / 2 - 40, W / 2 + 80, R - 60):
                body += f'<ellipse cx="{x}" cy="9" rx="9" ry="3.5" fill="{dark}" opacity="0.6"/>'
        save('burger', name, svg(body, W, h))

    cheese_slice('cheese-cheddar', '#f6a623', '#c97d0c')
    cheese_slice('cheese-swiss', '#f7e3a1', '#cfae55', holes=True)

    def wavy(name, h, layers, amp=9):
        body = ''
        for (col, off, alpha) in layers:
            pts = []
            for i in range(18):
                x = L - 26 + (R - L + 52) * i / 17
                pts.append((x, h * 0.32 + off + (amp if i % 2 else -amp) * r.uniform(0.6, 1)))
            for i in range(18):
                x = R + 26 - (R - L + 52) * i / 17
                pts.append((x, h - 6 + off * 0.2 + (amp * 0.6 if i % 2 else -amp * 0.6) * r.uniform(0.5, 1)))
            body += f'<path d="{smooth(pts)}" fill="{col}" opacity="{alpha}"/>'
        save('burger', name, svg(body, W, h))

    wavy('lettuce', 52, [('#3f9133', 4, 1), ('#6dbb45', 0, 0.95), ('#a8dc75', 8, 0.7)])
    wavy('caramelised-onions', 36, [('#7a3e12', 2, 1), ('#a95e22', 0, 0.9), ('#d08a45', 6, 0.55)], amp=6)

    def slices(name, h, count, fill, inner, rim, seed_col=None, width=118):
        body = ''
        span = R - L
        for i in range(count):
            x = L - 8 + (span + 16) * (i + 0.5) / count
            body += f'<ellipse cx="{f(x)}" cy="{h / 2 + 2}" rx="{f(width / 2)}" ry="{f(h / 2 - 2)}" fill="#000" opacity="0.15"/>'
            body += f'<ellipse cx="{f(x)}" cy="{h / 2}" rx="{f(width / 2)}" ry="{f(h / 2 - 3)}" fill="{rim}"/>'
            body += f'<ellipse cx="{f(x)}" cy="{h / 2 - 2}" rx="{f(width / 2 - 6)}" ry="{f(h / 2 - 8)}" fill="{fill}"/>'
            if inner:
                body += f'<ellipse cx="{f(x)}" cy="{h / 2 - 2}" rx="{f(width / 2 - 22)}" ry="{f(h / 2 - 12)}" fill="{inner}"/>'
            if seed_col:
                for k in range(4):
                    body += f'<ellipse cx="{f(x - 26 + k * 17)}" cy="{h / 2 - 2}" rx="3.5" ry="2" fill="{seed_col}"/>'
        save('burger', name, svg(body, W, h))

    slices('tomato', 36, 3, '#e5473a', '#f39a86', '#b82a1e', '#f8e2a8', width=140)
    slices('pickles', 24, 5, '#8fb24a', '#c4d98a', '#4d7a24', width=82)
    slices('jalapenos', 22, 6, '#6ea83f', '#e9efc6', '#2f6e1d', width=66)

    # Red onion rings: thin arcs.
    h = 26
    body = ''
    for i in range(4):
        x = L + 10 + (R - L - 20) * (i + 0.5) / 4
        body += f'<ellipse cx="{f(x)}" cy="{h / 2}" rx="56" ry="{h / 2 - 3}" fill="none" stroke="#8e2f6e" stroke-width="6"/>'
        body += f'<ellipse cx="{f(x)}" cy="{h / 2}" rx="56" ry="{h / 2 - 3}" fill="none" stroke="#f1dbea" stroke-width="2.2"/>'
    save('burger', 'red-onion', svg(body, W, h))

    # Beef bacon: wavy strips.
    h = 40
    body = ''
    for k, y in enumerate((14, 26)):
        pts = [(L - 18 + (R - L + 36) * i / 12, y + (7 if i % 2 else -7)) for i in range(13)]
        d = smooth(pts, closed=False)
        body += f'<path d="{d}" fill="none" stroke="#4a1a10" stroke-width="15" stroke-linecap="round" opacity="0.9" transform="translate(0 2)"/>'
        body += f'<path d="{d}" fill="none" stroke="#a8392a" stroke-width="12" stroke-linecap="round"/>'
        body += f'<path d="{d}" fill="none" stroke="#f0b39a" stroke-width="3" stroke-linecap="round" opacity="0.85"/>'
    save('burger', 'bacon', svg(body, W, h))

    # Fried egg: white spill with a yolk dome.
    h = 58
    body = f'<path d="{smooth([(L - 30, 44), (L + 10, 26), (W / 2 - 40, 30), (W / 2, 20), (R - 20, 28), (R + 30, 42), (R + 10, 54), (W / 2, 56), (L, 55)])}" fill="#fbf8f1"/>'
    body += f'<ellipse cx="{W / 2 + 10}" cy="26" rx="58" ry="24" fill="url(#yolk)"/>'
    body += f'<ellipse cx="{W / 2 - 10}" cy="16" rx="18" ry="6" fill="#fff" opacity="0.5"/>'
    save('burger', 'fried-egg', svg(body, W, h, radial('yolk', [(0, '#ffcf3a', None), (1, '#f08c0a', None)], cy='35%')))

    # Sauces: a glossy band with drips.
    def sauce(name, col, light):
        h = 24
        body = (f'<path d="M{L - 10},2 L{R + 10},2 L{R + 4},9 C{R - 10},10 {R - 14},22 {R - 22},22 C{R - 30},22 {R - 30},11 {R - 46},11'
                f' L{W / 2 + 60},11 C{W / 2 + 50},23 {W / 2 + 30},23 {W / 2 + 26},11 L{L + 70},11 C{L + 60},20 {L + 44},20 {L + 40},11 L{L - 4},9 Z" fill="{col}"/>')
        body += f'<path d="M{L + 20},5 L{R - 30},5" stroke="{light}" stroke-width="2.5" stroke-linecap="round" opacity="0.7"/>'
        save('burger', name, svg(body, W, h))

    sauce('sauce-ketchup', '#c0261b', '#f07a6a')
    sauce('sauce-mayo', '#f6efd9', '#ffffff')
    sauce('sauce-bbq', '#5a1d0e', '#a45a3a')
    sauce('sauce-special', '#f19a3e', '#fbd09a')


# ---------------------------------------------------------- bowl dishes

BOWL_R = 188  # contents stay inside this radius


def pasta():
    r = random.Random(31)

    def noodles(name, kind):
        body = ''
        if kind == 'spaghetti':
            d = linear('noodle', [(0, '#f6dd98', None), (1, '#e3b85e', None)])
            for i in range(150):
                a0 = r.uniform(0, 6.28)
                rad = r.uniform(30, BOWL_R - 18)
                pts = []
                for k in range(7):
                    a = a0 + k * r.uniform(0.25, 0.45)
                    rr = min(BOWL_R - 10, rad + r.uniform(-25, 25))
                    pts.append((C + rr * math.cos(a), C + rr * math.sin(a)))
                dd = smooth(pts, closed=False)
                body += f'<path d="{dd}" fill="none" stroke="#b98a3a" stroke-width="5.4" stroke-linecap="round" opacity="0.5"/>'
                body += f'<path d="{dd}" fill="none" stroke="url(#noodle)" stroke-width="4.2" stroke-linecap="round"/>'
            save('pasta', name, svg(f'<circle cx="{C}" cy="{C}" r="{BOWL_R - 6}" fill="#e9c879"/>' + body, defs=d))
        elif kind == 'penne':
            body = f'<circle cx="{C}" cy="{C}" r="{BOWL_R - 6}" fill="#e7c472"/>'
            for p in scatter(r, 95, BOWL_R - 22, 22):
                a = r.uniform(0, 180)
                body += f'<g {rot(p[0], p[1], a)}>'
                body += f'<path d="M{f(p[0] - 22)},{f(p[1] - 8)} L{f(p[0] + 16)},{f(p[1] - 8)} L{f(p[0] + 24)},{f(p[1] + 8)} L{f(p[0] - 14)},{f(p[1] + 8)} Z" fill="#f2cf7c" stroke="#b8893a" stroke-width="1.6"/>'
                for k in range(4):
                    x = p[0] - 12 + k * 8
                    body += f'<path d="M{f(x)},{f(p[1] - 7)} L{f(x + 6)},{f(p[1] + 7)}" stroke="#d4a752" stroke-width="1.4"/>'
                body += f'<ellipse cx="{f(p[0] + 20)}" cy="{f(p[1])}" rx="3.5" ry="7" fill="#9a6d28"/></g>'
            save('pasta', name, svg(body))
        else:
            body = f'<circle cx="{C}" cy="{C}" r="{BOWL_R - 6}" fill="#e7c472"/>'
            for p in scatter(r, 85, BOWL_R - 22, 23):
                a = r.uniform(0, 180)
                body += f'<g {rot(p[0], p[1], a)}>'
                body += f'<rect x="{f(p[0] - 22)}" y="{f(p[1] - 8)}" width="44" height="16" rx="8" fill="#f0cb77" stroke="#b8893a" stroke-width="1.5"/>'
                for k in range(5):
                    x = p[0] - 18 + k * 9
                    body += f'<path d="M{f(x)},{f(p[1] - 8)} Q{f(x + 8)},{f(p[1])} {f(x)},{f(p[1] + 8)}" fill="none" stroke="#c4953f" stroke-width="2"/>'
                body += '</g>'
            save('pasta', name, svg(body))

    noodles('spaghetti', 'spaghetti')
    noodles('penne', 'penne')
    noodles('fusilli', 'fusilli')

    def sauce(name, col, light, flecks=None):
        body = ''
        for p in scatter(r, 22, 120, 30):
            body += f'<path d="{blob(p[0], p[1], r.uniform(34, 52), r, 11, 0.3)}" fill="{col}" opacity="0.88"/>'
        for p in scatter(r, 40, 130, 10):
            body += f'<ellipse cx="{f(p[0])}" cy="{f(p[1])}" rx="{f(r.uniform(4, 9))}" ry="{f(r.uniform(2, 4))}" fill="{light}" opacity="0.5" {rot(p[0], p[1], r.uniform(0, 180))}/>'
        if flecks:
            for p in scatter(r, 60, 140, 6):
                body += f'<circle cx="{f(p[0])}" cy="{f(p[1])}" r="{f(r.uniform(1.2, 2.4))}" fill="{flecks}"/>'
        save('pasta', name, svg(body))

    sauce('sauce-tomato', '#c13a22', '#e8714f', '#5d7d2a')
    sauce('sauce-alfredo', '#f4ead2', '#ffffff', '#c9b07a')
    sauce('sauce-pesto', '#6e922c', '#9fc05a', '#3c5214')
    sauce('sauce-arrabbiata', '#b02a18', '#de5a3c', '#e8a33a')

    def place(name, count, min_dist, piece, radius=140, defs=''):
        rr = random.Random(stable(name) % 997)
        body = ''.join(piece(p[0], p[1], rr.uniform(0, 360), rr) for p in scatter(rr, count, radius, min_dist))
        save('pasta', name, svg(body, defs=defs))

    place('chicken', 9, 52, lambda x, y, a, rr: chunk(x, y, a, rr.uniform(22, 26), rr, '#e6b77c', '#9c5f2b', '#f8dfb8'))
    place('shrimp', 9, 52, lambda x, y, a, rr: shrimp(x, y, a, rr.uniform(19, 22)))
    place('meatballs', 7, 64, lambda x, y, a, rr: ball(x, y, rr.uniform(21, 24), '#6b3a22', '#3e1e0f', '#a36a44'))
    place('parmesan', 70, 14, lambda x, y, a, rr: f'<path d="{ellipse_blob(x, y, rr.uniform(5, 9), rr.uniform(2.5, 4), math.radians(a), rr, 7, .3)}" fill="#fbf3dc" stroke="#e5d6aa" stroke-width="0.8"/>', radius=150)
    place('basil', 7, 56, lambda x, y, a, rr: leaf(x, y, a, rr.uniform(17, 21), rr))
    place('mushrooms', 10, 46, lambda x, y, a, rr: mushroom(x, y, a, rr.uniform(15, 18), rr), defs=PIZZA_DEFS)
    place('cherry-tomatoes', 9, 46, lambda x, y, a, rr: tomato_half(x, y, a, rr.uniform(13, 15), rr))
    place('chili-flakes', 90, 10, lambda x, y, a, rr: f'<rect x="{f(x)}" y="{f(y)}" width="{f(rr.uniform(3, 5))}" height="{f(rr.uniform(2, 3))}" fill="{rr.choice(["#c0261b", "#e0481f", "#f2b13a"])}" {rot(x, y, a)}/>', radius=150)


def shrimp(x, y, a, s):
    out = f'<g {rot(x, y, a)}>'
    d = (f'M{f(x + s)},{f(y)} A{f(s)},{f(s)} 0 1 1 {f(x)},{f(y - s)} L{f(x)},{f(y - s * 0.45)}'
         f' A{f(s * 0.55)},{f(s * 0.55)} 0 1 0 {f(x + s * 0.55)},{f(y)} Z')
    out += f'<path d="{d}" fill="#000" opacity="0.18" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="#f2845f" stroke="#c9532f" stroke-width="1.4"/>'
    for k in range(4):
        t = math.radians(100 + k * 55)
        out += (f'<path d="M{f(x + s * 0.55 * math.cos(t))},{f(y + s * 0.55 * math.sin(t))} L{f(x + s * math.cos(t))},{f(y + s * math.sin(t))}"'
                f' stroke="#fbd0bc" stroke-width="1.6"/>')
    out += f'<path d="M{f(x)},{f(y - s)} l-8,-6 l3,8 Z" fill="#e0562f"/>'
    return out + '</g>'


def salad():
    r = random.Random(41)

    def greens(name, colours, count, size, curly=False):
        body = f'<circle cx="{C}" cy="{C}" r="{BOWL_R - 4}" fill="{colours[0]}"/>'
        for i, p in enumerate(scatter(r, count, BOWL_R - 26, size * 0.6)):
            col = colours[i % len(colours)]
            if curly:
                body += f'<path d="{blob(p[0], p[1], size * r.uniform(.8, 1.1), r, 16, .32)}" fill="{col}" stroke="#1f4a1c" stroke-width="1" opacity="0.97"/>'
            else:
                body += leaf(p[0], p[1], r.uniform(0, 360), size * r.uniform(0.9, 1.2), r, col, '#2f6b28', '#d5efb4')
        save('salad', name, svg(body))

    greens('romaine', ['#7fbf55', '#a6d677', '#5ea73e', '#c4e59a'], 46, 40)
    greens('mixed-greens', ['#4e9a3a', '#8b2f5a', '#9ed06c', '#3d7d2e', '#c6e38f'], 70, 30)
    greens('spinach', ['#2f6e2a', '#3f8536', '#285c23'], 60, 30)
    greens('kale', ['#2c5f2a', '#3c7836', '#224d20'], 50, 30, curly=True)

    def place(name, count, min_dist, piece, radius=150, defs=''):
        rr = random.Random(stable(name) % 991)
        body = ''.join(piece(p[0], p[1], rr.uniform(0, 360), rr) for p in scatter(rr, count, radius, min_dist))
        save('salad', name, svg(body, defs=defs))

    place('chicken', 9, 52, lambda x, y, a, rr: chunk(x, y, a, rr.uniform(22, 26), rr, '#e6b77c', '#9c5f2b', '#f8dfb8'), radius=120)
    place('salmon', 8, 56, lambda x, y, a, rr: salmon(x, y, a, rr.uniform(20, 24), rr), radius=120)
    place('falafel', 8, 56, lambda x, y, a, rr: ball(x, y, rr.uniform(17, 20), '#9a6428', '#5e3a14', '#d8a25e'), radius=120)
    place('egg', 6, 70, lambda x, y, a, rr: egg_half(x, y, a, rr.uniform(20, 23)), radius=115)
    place('tomato', 10, 46, lambda x, y, a, rr: wedge(x, y, a, rr.uniform(16, 19)))
    place('cucumber', 12, 42, lambda x, y, a, rr: slice_round(x, y, a, rr.uniform(13, 15), '#2f6b2a', '#cfe6a8', '#b9d98a', '#e9f3d2'))
    place('corn', 55, 15, lambda x, y, a, rr: kernel(x, y, a, rr.uniform(4.5, 5.5)))
    place('chickpeas', 32, 20, lambda x, y, a, rr: ball(x, y, rr.uniform(7, 8.5), '#e3c084', '#b58b4b', '#fbe7c2'))
    place('olives', 18, 30, lambda x, y, a, rr: olive(x, y, a, rr.uniform(8, 9.5), rr))
    place('feta', 16, 32, lambda x, y, a, rr: cube(x, y, a, rr.uniform(8.5, 10), '#fbfaf4', '#e6e2d2', '#d8d2bd'))
    place('croutons', 16, 32, lambda x, y, a, rr: cube(x, y, a, rr.uniform(9, 11), '#e6b062', '#b77a33', '#9a6327'))
    place('avocado', 7, 56, lambda x, y, a, rr: avocado(x, y, a, rr.uniform(22, 25)))
    place('red-onion', 12, 40, lambda x, y, a, rr: arc_strip(x, y, a, rr.uniform(14, 18), rr, '#f3e1ee', '#9a3d7c'))

    regions = [(C, C, 150, 150, 0)]
    for name, col, light in (('dressing-caesar', '#f1e4c4', '#ffffff'), ('dressing-balsamic', '#3b1c12', '#8a5040'), ('dressing-tahini', '#e6cf9c', '#fff6dc')):
        rr = random.Random(stable(name) % 983)
        save('salad', name, svg(drizzle(rr, regions, col, 7, 2, highlight=light)))


def salmon(x, y, a, s, rnd):
    d = ellipse_blob(x, y, s, s * 0.7, math.radians(a), rnd, 8, 0.12)
    out = f'<path d="{d}" fill="#000" opacity="0.18" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="#f08a5d"/>'
    for k in (-0.5, -0.1, 0.3):
        t = math.radians(a)
        cx, cy = x + k * s * math.cos(t), y + k * s * math.sin(t)
        out += f'<path d="M{f(cx - 0.5 * s * math.sin(t))},{f(cy + 0.5 * s * math.cos(t))} Q{f(cx + 6 * math.cos(t))},{f(cy + 6 * math.sin(t))} {f(cx + 0.5 * s * math.sin(t))},{f(cy - 0.5 * s * math.cos(t))}" fill="none" stroke="#fde1d2" stroke-width="2.2" opacity="0.85"/>'
    out += f'<path d="{d}" fill="none" stroke="#b8542e" stroke-width="2" opacity="0.6"/>'
    return out


def egg_half(x, y, a, s):
    out = f'<g {rot(x, y, a)}>' + shadow(x + 2, y + 3, s, s * 0.75, 0.2)
    out += f'<ellipse cx="{f(x)}" cy="{f(y)}" rx="{f(s)}" ry="{f(s * 0.75)}" fill="#fbfaf5" stroke="#e7e1d2" stroke-width="1"/>'
    out += f'<circle cx="{f(x + s * 0.08)}" cy="{f(y)}" r="{f(s * 0.42)}" fill="#f5b82e"/>'
    out += f'<circle cx="{f(x)}" cy="{f(y - s * 0.1)}" r="{f(s * 0.16)}" fill="#ffd96a" opacity="0.7"/>'
    return out + '</g>'


def wedge(x, y, a, s):
    out = f'<g {rot(x, y, a)}>'
    d = f'M{f(x - s)},{f(y + s * 0.4)} Q{f(x)},{f(y - s * 1.1)} {f(x + s)},{f(y + s * 0.4)} Z'
    out += f'<path d="{d}" fill="#000" opacity="0.18" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="#c9281c"/>'
    out += f'<path d="M{f(x - s * 0.72)},{f(y + s * 0.3)} Q{f(x)},{f(y - s * 0.7)} {f(x + s * 0.72)},{f(y + s * 0.3)} Z" fill="#ec5a45"/>'
    for k in (-0.35, 0, 0.35):
        out += f'<ellipse cx="{f(x + k * s)}" cy="{f(y + s * 0.05)}" rx="{f(s * 0.12)}" ry="{f(s * 0.08)}" fill="#f9e0a8"/>'
    return out + '</g>'


def avocado(x, y, a, s):
    out = f'<g {rot(x, y, a)}>'
    d = f'M{f(x - s)},{f(y)} C{f(x - s)},{f(y - s * 0.5)} {f(x + s)},{f(y - s * 0.62)} {f(x + s)},{f(y)} C{f(x + s)},{f(y + s * 0.35)} {f(x - s)},{f(y + s * 0.3)} {f(x - s)},{f(y)} Z'
    out += f'<path d="{d}" fill="#000" opacity="0.18" transform="translate(2 3)"/>'
    out += f'<path d="{d}" fill="#2f4d1c"/>'
    out += f'<path d="M{f(x - s * 0.88)},{f(y)} C{f(x - s * 0.88)},{f(y - s * 0.38)} {f(x + s * 0.88)},{f(y - s * 0.5)} {f(x + s * 0.88)},{f(y)} C{f(x + s * 0.88)},{f(y + s * 0.22)} {f(x - s * 0.88)},{f(y + s * 0.18)} {f(x - s * 0.88)},{f(y)} Z" fill="url(#avo)"/>'
    return out + '</g>'


AVO_DEFS = radial('avo', [(0, '#f0ee9a', None), (0.6, '#c9dc6a', None), (1, '#8fbf45', None)])


# --------------------------------------------------------------- tacos

# Three open tacos on a plate, seen from above.
TACOS = [(156, 256, 62, 158, math.radians(-8)), (256, 256, 62, 158, 0), (356, 256, 62, 158, math.radians(8))]


def tacos():
    r = random.Random(51)

    def shells(name, fill, edge, spots, char):
        body = ''
        for (cx, cy, rx, ry, rr) in TACOS:
            body += f'<ellipse cx="{cx + 5}" cy="{cy + 9}" rx="{rx + 4}" ry="{ry + 4}" fill="#000" opacity="0.25" transform="rotate({f(math.degrees(rr))} {cx} {cy})"/>'
            body += f'<ellipse cx="{cx}" cy="{cy}" rx="{rx}" ry="{ry}" fill="{edge}" transform="rotate({f(math.degrees(rr))} {cx} {cy})"/>'
            body += f'<ellipse cx="{cx}" cy="{cy}" rx="{rx - 8}" ry="{ry - 6}" fill="{fill}" transform="rotate({f(math.degrees(rr))} {cx} {cy})"/>'
            for p in scatter_in(r, spots, [(cx, cy, rx - 10, ry - 10, rr)], 9):
                body += f'<ellipse cx="{f(p[0])}" cy="{f(p[1])}" rx="{f(r.uniform(2, 5))}" ry="{f(r.uniform(1.4, 3))}" fill="{char}" opacity="{f(r.uniform(.2, .55))}" {rot(p[0], p[1], r.uniform(0, 180))}/>'
            body += f'<ellipse cx="{cx}" cy="{cy}" rx="{rx * 0.42}" ry="{ry - 16}" fill="#000" opacity="0.1" transform="rotate({f(math.degrees(rr))} {cx} {cy})"/>'
        save('tacos', name, svg(body))

    shells('tortilla-corn', '#f0c868', '#d59f3a', 40, '#8a5a1c')
    shells('tortilla-flour', '#f6e7c6', '#e2c996', 30, '#9a6a34')

    inner = [(cx, cy, rx * 0.4, ry * 0.8, rr) for (cx, cy, rx, ry, rr) in TACOS]

    def filling(name, piece, count, min_dist):
        rr = random.Random(stable(name) % 977)
        body = ''.join(piece(p[0], p[1], rr.uniform(0, 360), rr) for p in scatter_in(rr, count, inner, min_dist))
        save('tacos', name, svg(body))

    filling('beef', lambda x, y, a, rr: f'<path d="{blob(x, y, rr.uniform(8, 12), rr, 8, .35)}" fill="{rr.choice(["#6a3520", "#5a2c18", "#7d4226"])}"/>', 140, 9)
    filling('chicken', lambda x, y, a, rr: chunk(x, y, a, rr.uniform(10, 13), rr, rr.choice(['#e8a85a', '#d98f45']), '#a8642a', '#f6d29c', sear=False), 60, 15)
    filling('shrimp', lambda x, y, a, rr: shrimp(x, y, a, rr.uniform(13, 15)), 18, 30)
    filling('beans', lambda x, y, a, rr: f'<ellipse cx="{f(x)}" cy="{f(y)}" rx="7" ry="4.6" fill="#3b1f1a" stroke="#1f0f0c" stroke-width="1" {rot(x, y, a)}/><ellipse cx="{f(x - 2)}" cy="{f(y - 1.5)}" rx="2.4" ry="1.2" fill="#a37264" opacity="0.6" {rot(x, y, a)}/>', 150, 9)

    tops = [(cx, cy, rx * 0.36, ry * 0.74, rr) for (cx, cy, rx, ry, rr) in TACOS]

    def topping(name, piece, count, min_dist, defs=''):
        rr = random.Random(stable(name) % 967)
        body = ''.join(piece(p[0], p[1], rr.uniform(0, 360), rr) for p in scatter_in(rr, count, tops, min_dist))
        save('tacos', name, svg(body, defs=defs))

    topping('pico', lambda x, y, a, rr: cube(x, y, a, rr.uniform(3.5, 4.5), *rr.choice([('#e5473a', '#b82a1e', '#9e2116'), ('#f6f1e6', '#e3dccb', '#cfc7b2'), ('#5aa83a', '#3e7f27', '#2f6b1f')])), 70, 9)
    topping('onion-cilantro', lambda x, y, a, rr: cube(x, y, a, 3.4, '#f8f5ee', '#e4dfd2', '#d2cbb8') if rr.random() < 0.6 else leaf(x, y, a, 6, rr, '#3f9a35', '#2a6b22', '#7cc95c'), 70, 9)
    topping('lettuce', lambda x, y, a, rr: f'<path d="M{f(x - 9)},{f(y)} Q{f(x)},{f(y - 4)} {f(x + 9)},{f(y)}" stroke="{rr.choice(["#7fc15a", "#a8db7c", "#5ea43c"])}" stroke-width="3.2" fill="none" stroke-linecap="round" {rot(x, y, a)}/>', 110, 8)
    topping('cheese', lambda x, y, a, rr: f'<rect x="{f(x - 8)}" y="{f(y - 1.6)}" width="16" height="3.2" rx="1.6" fill="{rr.choice(["#f6b13a", "#f9c95e", "#f2a024"])}" {rot(x, y, a)}/>', 120, 7)
    topping('guacamole', lambda x, y, a, rr: f'<path d="{blob(x, y, rr.uniform(13, 16), rr, 10, .25)}" fill="#8fbf45" stroke="#6f9a32" stroke-width="1.2"/><ellipse cx="{f(x - 4)}" cy="{f(y - 4)}" rx="5" ry="2.4" fill="#cfe68a" opacity="0.6"/>', 9, 34)
    topping('jalapenos', lambda x, y, a, rr: slice_round(x, y, a, rr.uniform(8, 9), '#2f7d2a', '#8cc46a', '#f4f1d0'), 18, 19)

    for name, col, light in (('salsa-roja', '#b3261b', '#f07a5a'), ('salsa-verde', '#5f8f2a', '#a8cf6a'), ('crema', '#f7f1e3', '#ffffff')):
        rr = random.Random(stable(name) % 953)
        save('tacos', name, svg(drizzle(rr, tops, col, 5, 3, highlight=light)))


# ------------------------------------------------ dish covers (menu photos)

def cover(dish, scene, layers, out):
    """A product picture: the default build on its scene, 4:3."""
    w, h = 640, 480
    bg = linear('bg', [(0, '#fbf6ee', None), (1, '#efe4d2', None)])
    defs = bg
    body = f'<rect width="{w}" height="{h}" fill="url(#bg)"/>'
    if scene == 'stack':
        body += f'<ellipse cx="{w / 2}" cy="{h - 70}" rx="250" ry="44" fill="#000" opacity="0.18"/>'
        body += f'<ellipse cx="{w / 2}" cy="{h - 80}" rx="240" ry="40" fill="#3a3a3c"/>'
        body += f'<ellipse cx="{w / 2}" cy="{h - 86}" rx="232" ry="34" fill="#4a4a4d"/>'
        bottom = h - 92
        prev_top = prev_h = None
        scale = 0.82
        for path in layers:
            content, lw, lh = read_layer(dish, path)
            lh_s = lh * scale
            if prev_top is not None:
                bottom = prev_top + overlap(prev_h, lh_s)
            top = bottom - lh_s
            body += f'<g transform="translate({f(w / 2 - lw * scale / 2)} {f(top)}) scale({scale})">{content}</g>'
            prev_top, prev_h = top, lh_s
        save(dish, out, svg(body, w, h, defs))
        return
    size = 400
    x, y = (w - size) / 2, (h - size) / 2
    body += f'<g transform="translate({f(x)} {f(y)}) scale({size / 512})">{backdrop(scene)}</g>'
    for path in layers:
        content, _, _ = read_layer(dish, path)
        body += f'<g transform="translate({f(x)} {f(y)}) scale({size / 512})">{content}</g>'
    save(dish, out, svg(body, w, h, defs))


def overlap(prev_h, cur_h):
    """How far a stack layer sinks into the one below (the app does the same)."""
    return 0.35 * min(prev_h, cur_h)


def backdrop(scene):
    if scene == 'board':
        return (f'<circle cx="{C + 6}" cy="{C + 12}" r="246" fill="#000" opacity="0.22"/>'
                f'<circle cx="{C}" cy="{C}" r="244" fill="#3b3b3e"/><circle cx="{C}" cy="{C}" r="236" fill="#4a4a4e"/>')
    if scene == 'bowl':
        return (f'<circle cx="{C + 6}" cy="{C + 12}" r="248" fill="#000" opacity="0.2"/>'
                f'<circle cx="{C}" cy="{C}" r="246" fill="#f7f4ee"/><circle cx="{C}" cy="{C}" r="214" fill="#e6e0d5"/>'
                f'<circle cx="{C}" cy="{C}" r="202" fill="#efe9df"/>')
    return (f'<circle cx="{C + 6}" cy="{C + 12}" r="248" fill="#000" opacity="0.2"/>'
            f'<circle cx="{C}" cy="{C}" r="246" fill="#fbf9f4"/><circle cx="{C}" cy="{C}" r="200" fill="#f1ece3"/>')


def read_layer(dish, name):
    with open(os.path.join(HERE, dish, name + '.svg'), encoding='utf8') as fh:
        text = fh.read()
    w = float(text.split('width="')[1].split('"')[0])
    h = float(text.split('height="')[1].split('"')[0])
    inner = text.split('>', 1)[1].rsplit('</svg>', 1)[0]
    # Keep gradient ids unique per layer.
    tag = name.replace('-', '')
    for gid in ('pep', 'mush', 'crust', 'sauce', 'heel', 'crown', 'patty', 'yolk', 'noodle', 'avo'):
        inner = inner.replace(f'id="{gid}"', f'id="{gid}{tag}"').replace(f'url(#{gid})', f'url(#{gid}{tag})')
    return inner, w, h


def brand_cover():
    """The brand's cover: the five dishes on a dark stone counter, 16:9."""
    w, h = 1600, 900
    defs = (radial('stone', [(0, '#3a2f29', None), (0.7, '#231c18', None), (1, '#16110e', None)], cx='50%', cy='45%', r='75%')
            + radial('glow', [(0, '#e8a25a', 0.28), (1, '#e8a25a', 0)], r='50%'))
    body = f'<rect width="{w}" height="{h}" fill="url(#stone)"/>'
    r = random.Random(7)
    for _ in range(260):
        body += f'<circle cx="{f(r.uniform(0, w))}" cy="{f(r.uniform(0, h))}" r="{f(r.uniform(.6, 1.8))}" fill="#fff" opacity="{f(r.uniform(.02, .07))}"/>'
    body += f'<ellipse cx="{w / 2}" cy="{h / 2}" rx="760" ry="420" fill="url(#glow)"/>'
    spots = [('pasta', 'bowl', 420, 250, 600), ('salad', 'bowl', 1180, 250, 600),
             ('tacos', 'plate', 420, 660, 600), ('burger', 'stack', 1190, 640, 640), ('pizza', 'board', 800, 450, 880)]
    for dish, scene, cx, cy, size in spots:
        inner, iw, ih = read_cover(dish)
        k = size / iw
        body += f'<g transform="translate({f(cx - iw * k / 2)} {f(cy - ih * k / 2)}) scale({f(k)})">{inner}</g>'
    save('.', 'brand-cover', svg(body, w, h, defs))


def read_cover(dish):
    """A cover without its paper background, so dishes sit on any surface."""
    inner, w, h = read_layer(dish, 'cover')
    inner = inner.replace(f'<rect width="{int(w)}" height="{int(h)}" fill="url(#bgcover)"/>', '')
    inner = inner.replace('id="bg"', f'id="bg{dish}"').replace('url(#bg)', f'url(#bg{dish})')
    inner = inner.replace(f'<rect width="{int(w)}" height="{int(h)}" fill="url(#bg{dish})"/>', '')
    return inner, w, h


if __name__ == '__main__':
    pizza()
    burger()
    pasta()
    salad()
    tacos()
    # Avocado needs its gradient in its own file.
    with open(os.path.join(HERE, 'salad', 'avocado.svg'), encoding='utf8') as fh:
        t = fh.read()
    if '<defs>' not in t:
        t = t.replace('height="512">', 'height="512"><defs>' + AVO_DEFS + '</defs>', 1)
        with open(os.path.join(HERE, 'salad', 'avocado.svg'), 'w', encoding='utf8', newline='\n') as fh:
            fh.write(t)
    cover('pizza', 'board', ['crust-classic', 'sauce-tomato', 'cheese-mozzarella', 'pepperoni', 'basil'], 'cover')
    cover('burger', 'stack', ['bun-sesame-bottom', 'patty-beef', 'cheese-cheddar', 'lettuce', 'tomato', 'sauce-special', 'bun-sesame-top'], 'cover')
    cover('pasta', 'bowl', ['spaghetti', 'sauce-tomato', 'meatballs', 'parmesan', 'basil'], 'cover')
    cover('salad', 'bowl', ['romaine', 'chicken', 'tomato', 'cucumber', 'croutons', 'dressing-caesar'], 'cover')
    cover('tacos', 'plate', ['tortilla-corn', 'beef', 'pico', 'cheese', 'guacamole', 'crema'], 'cover')
    brand_cover()
    print('done')
