# Chabad Line: sounds of the phone menu, used by line/menu-tab.php. Everything becomes 8 kHz, 16 bit, one channel: what a phone call carries.
#   snd.py conv in out        any recording -> clean sound: silence at the ends cut off, an even loudness. Prints {"sec"}
#   snd.py cut in dir         a long recording -> one sound for every sentence. Prints [{"f","sec","w"}] (words come from hear.py)
import sys, json, os, wave
import numpy as np
RATE = 8000; LOUD = 3020.0  # speech only
def load(p, rate=RATE):
    import av
    o = []; rs = av.AudioResampler(format='s16', layout='mono', rate=rate)
    with av.open(p) as c:
        for fr in c.decode(audio=0):
            fr.pts = None
            for r in rs.resample(fr): o.append(r.to_ndarray().reshape(-1))
        for r in rs.resample(None): o.append(r.to_ndarray().reshape(-1))
    return np.concatenate(o).astype(np.float64) if o else np.zeros(0)
def env(a, n=80): return np.sqrt((a[:len(a) // n * n].reshape(-1, n) ** 2).mean(1)) if len(a) >= n else np.zeros(0)
def tidy(a, head=.03, tail=.12):
    a = a - (a.mean() if len(a) else 0); e = env(a)
    if not len(e) or e.max() < 60: return np.zeros(0)
    # speech is what stands well above the quiet of the room
    top = np.percentile(e, 95); th = max(40, top * .05, min(np.percentile(e, 5) * 2.5, top * .15)); on = np.where(e > th)[0]
    a = a[max(0, int(on[0] * 80 - head * RATE)):int((on[-1] + 1) * 80 + tail * RATE)]
    e = env(a); a = a * min(12.0, LOUD / max(1.0, np.sqrt((e[e > th] ** 2).mean())))
    pk = np.abs(a).max()
    if pk > 26000: a = np.tanh(a / 26000) * 26000 / np.tanh(1) if pk > 40000 else a * 26000 / pk
    n = min(len(a) // 2, 80); f = np.linspace(0, 1, n); a[:n] *= f; a[-n:] *= f[::-1]
    return a
def save(a, p):
    t = p + '.tmp'
    with wave.open(t, 'wb') as w: w.setnchannels(1); w.setsampwidth(2); w.setframerate(RATE); w.writeframes(np.clip(a, -32767, 32767).astype('<i2').tobytes())
    os.chmod(t, 0o644); os.rename(t, p); return round(len(a) / RATE, 2)
if __name__ == '__main__':
    m = sys.argv[1]
    if m == 'conv':
        a = tidy(load(sys.argv[2])[:RATE * 900]); print(json.dumps({'sec': save(a, sys.argv[3]) if len(a) > RATE * .2 else 0}))
