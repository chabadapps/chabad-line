"""Makes a sound or a video small enough for a text. av-small.py audio|video <in> <out> <most bytes>
Prints {"ok": true} or {"long": true}. Audio: AAC, one channel. Video: H.264 + AAC, at most 40 seconds; where it was filmed is not copied."""
import json, sys
from fractions import Fraction
import av

kind, src, dst, most = sys.argv[1], sys.argv[2], sys.argv[3], int(sys.argv[4])
LONG = 125 if kind == 'audio' else 41


def seconds(c):
    if c.duration:
        return c.duration / 1e6
    last = 0.0  # recordings made in a browser do not say how long they are
    s = c.streams.audio[0] if c.streams.audio else c.streams.video[0]
    for p in c.demux(s):
        if p.pts is not None:
            last = max(last, float(p.pts * p.time_base))
    return last


with av.open(src) as c:
    dur = max(0.5, seconds(c))
if dur > LONG:
    print(json.dumps({'long': True})); sys.exit(0)


def make(scale):
    abit = 32000 if kind == 'audio' else 24000
    if kind == 'audio':
        abit = int(min(abit, most * 8 * .85 / dur) * scale)
    with av.open(src) as i, av.open(dst, 'w', format='mp4', options={'movflags': '+faststart'}) as o:
        ia = i.streams.audio[0] if i.streams.audio else None
        iv = i.streams.video[0] if kind == 'video' and i.streams.video else None
        if kind == 'video' and iv is None or kind == 'audio' and ia is None:
            sys.exit(3)
        oa = None
        if iv is not None:
            vbit = int(min(600000, (most * 8 * .88 / dur) - (abit if ia else 0)) * scale)
            side = 480 if vbit > 250000 else 360 if vbit > 130000 else 256
            fps = 24 if vbit > 250000 else 15
            ov = o.add_stream('libx264', rate=fps)
            ov.bit_rate = max(40000, vbit); ov.pix_fmt = 'yuv420p'
            ov.options = {'preset': 'veryfast', 'profile': 'baseline', 'maxrate': str(ov.bit_rate), 'bufsize': str(ov.bit_rate * 2)}
        if ia is not None:
            oa = o.add_stream('aac', rate=24000 if kind == 'audio' else 22050); oa.bit_rate = abit; oa.layout = 'mono'
            rs = av.AudioResampler(format='fltp', layout='mono', rate=oa.rate)
        n, g = 0, None
        for f in i.decode(*[s for s in (iv, ia) if s is not None]):
            if isinstance(f, av.VideoFrame):
                t = float(f.pts * f.time_base) if f.pts is not None else n / fps
                if g is None:  # turned the way the phone was held, and not bigger than it was
                    rot = int(getattr(f, 'rotation', 0) or 0) % 360
                    k = min(1, side / min(f.width, f.height)); w, h = int(f.width * k) // 2 * 2, int(f.height * k) // 2 * 2
                    g = av.filter.Graph(); b = g.add_buffer(template=iv); last = b
                    chain = [('scale', '%d:%d' % (w, h))] + ({90: [('transpose', '2')], 180: [('hflip', ''), ('vflip', '')], 270: [('transpose', '1')]}.get(rot, [])) + [('format', 'yuv420p')]
                    for name, a in chain:
                        x = g.add(name, a) if a else g.add(name); last.link_to(x); last = x
                    e = g.add('buffersink'); last.link_to(e); g.configure()
                    ov.width, ov.height = (h, w) if rot in (90, 270) else (w, h); t0 = t
                at = int((t - t0) * fps)
                if at < n:
                    continue
                g.push(f); y = g.pull(); y.pts = at; y.time_base = Fraction(1, fps); n = at + 1
                y.pict_type = 0
                for p in ov.encode(y): o.mux(p)
            elif oa is not None:
                f.pts = None
                for y in rs.resample(f):
                    for p in oa.encode(y): o.mux(p)
        if oa is not None:
            for y in rs.resample(None):
                for p in oa.encode(y): o.mux(p)
            for p in oa.encode(None): o.mux(p)
        if iv is not None:
            for p in ov.encode(None): o.mux(p)


import os
for scale in (1, .75, .5):
    make(scale)
    if os.path.getsize(dst) <= most:
        print(json.dumps({'ok': True, 'size': os.path.getsize(dst), 'sec': round(dur, 1)})); break
else:
    print(json.dumps({'ok': False}))
