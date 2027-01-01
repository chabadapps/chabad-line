"""Voicemail as they speak: Twilio sends the sound of a voicemail here while it is being left, and the words are written to live/<call>.json for the call page.
Only on 127.0.0.1; nginx passes /cb-live/ws/ on to it. Every address is signed by the plugin and good for one call for a few minutes. The sound stays in memory and is never saved. No words in the log.
live.py <port>"""
import asyncio, audioop, base64, glob, hashlib, hmac, http, json, logging, multiprocessing as mp, os, re, sys, time
import numpy as np
D = os.path.dirname(os.path.abspath(__file__)); L = D + '/live'; logging.getLogger('websockets').setLevel(logging.CRITICAL); IDLE = 180; MAXS = 300; MAXC = 4; RATE = 8000

def worker(c):  # the model, in a process of its own: when nothing is going on it ends, and the memory is free again
    from faster_whisper import WhisperModel
    m = WhisperModel('base.en', device='cpu', compute_type='int8', cpu_threads=2, download_root=D + '/models', local_files_only=True); c.send('ready')
    while True:
        try: a = c.recv_bytes()
        except EOFError: return
        try:
            x = np.frombuffer(a, dtype=np.int16).astype(np.float32) / 32768.0
            s, _ = m.transcribe(x, language='en', beam_size=1, condition_on_previous_text=False, without_timestamps=True, vad_filter=True, initial_prompt='Shalom Rabbi, this is a voicemail for Chabad. Shabbat, kosher, mezuzah.')
            c.send(re.sub(r'\b[HK]h?abad', 'Chabad', ' '.join(y.text.strip() for y in s).strip(), flags=re.I))
        except Exception as e: c.send(''); print('model', type(e).__name__, flush=True)

class Brain:
    def __init__(self): self.p = None; self.c = None; self.used = 0; self.lock = asyncio.Lock()
    def stop(self):
        if self.p: self.c.close(); self.p.kill(); self.p.join(); self.p = None
    async def recv(self, sec):
        t = time.time()
        while not self.c.poll():
            if not self.p.is_alive() or time.time() - t > sec: raise RuntimeError('model stopped')
            await asyncio.sleep(.03)
        return self.c.recv()
    async def ready(self):
        self.used = time.time()
        if self.p and self.p.is_alive(): return
        self.stop(); x = mp.get_context('spawn'); self.c, b = x.Pipe(); self.p = x.Process(target=worker, args=(b,), daemon=True); self.p.start(); b.close(); await self.recv(60)
    async def warm(self):
        async with self.lock:
            try: await self.ready()
            except Exception as e: self.stop(); print('warm', type(e).__name__, flush=True)
    async def text(self, pcm):
        async with self.lock:
            try: await self.ready(); self.c.send_bytes(bytes(pcm)); r = await self.recv(40); self.used = time.time(); return r
            except Exception as e: self.stop(); print('text', type(e).__name__, flush=True); return ''
B = Brain(); OPEN = {}

def save(sid, t, on):
    f = L + '/' + sid + '.json'; h = os.open(f + '.tmp', os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
    with os.fdopen(h, 'w') as o: json.dump({'t': t, 'on': on, 'at': int(time.time())}, o)
    os.replace(f + '.tmp', f)
def good(path):
    m = re.fullmatch(r'/cb-live/ws/(CA[0-9a-f]{32})/(\d{10})/([0-9a-f]{64})', path)
    if not m or int(m[2]) < time.time(): return None
    with open(L + '/secret') as f: k = f.read().strip()
    return m[1] if len(k) >= 32 and hmac.compare_digest(hmac.new(k.encode(), (m[1] + '|' + m[2]).encode(), hashlib.sha256).hexdigest(), m[3]) else None

def up(pcm): return audioop.ratecv(bytes(pcm), 2, 1, RATE, 16000, None)[0]
def quiet(b):  # the quietest place to cut, 1 to 6 seconds before the end
    n = len(b) // 2; best = None; w = int(.3 * RATE)
    for i in range(max(0, n - 6 * RATE), n - RATE, RATE // 10):
        r = audioop.rms(bytes(b[i * 2:(i + w) * 2]), 2)
        if best is None or r < best[0]: best = (r, i + w // 2)
    return best[1] * 2

async def call(ws):
    sid = good(ws.request.path)
    if not sid or sid in OPEN or len(OPEN) >= MAXC: await ws.close(1008); return
    OPEN[sid] = 1; s = {'b': bytearray(), 'new': 0, 'end': False}; t0 = time.time(); end = L + '/' + sid + '.end'
    async def write():
        done = []; cur = ''; save(sid, '', 1)
        while True:
            last = s['end']
            if s['new'] >= RATE * 2 * .8 or (last and s['new']):
                new = s['new']; s['new'] = 0; loud = audioop.rms(bytes(s['b'][-(new + RATE):]), 2) > 120 if s['b'] else False
                if loud:
                    if len(s['b']) > 14 * RATE * 2:
                        c = quiet(s['b']); x = await B.text(up(s['b'][:c])); del s['b'][:c]; cur = ''
                        if x: done.append(x)
                    cur = await B.text(up(s['b'])) if len(s['b']) > RATE // 2 else ''
                    save(sid, ' '.join(done + [cur]).strip(), 1)
                elif not cur and len(s['b']) > 4 * RATE * 2: del s['b'][:-RATE * 2]  # nothing was said yet
            if last: save(sid, ' '.join(done + [cur]).strip(), 0); return
            await asyncio.sleep(.2)
    w = asyncio.create_task(write())
    async def hangup():  # picked up: from here on it is a conversation, not a voicemail
        while time.time() - t0 < MAXS and not os.path.exists(end): await asyncio.sleep(.3)
        s['end'] = True; await ws.close(1000)
    h = asyncio.create_task(hangup())
    try:
        async for m in ws:
            if s['end']: break
            d = json.loads(m); e = d.get('event')
            if e == 'start' and d['start'].get('callSid') != sid: break
            if e == 'media' and d['media'].get('track', 'inbound') == 'inbound': p = audioop.ulaw2lin(base64.b64decode(d['media']['payload']), 2); s['b'] += p; s['new'] += len(p)
            if e == 'stop': break
    except Exception as e: print('call', type(e).__name__, flush=True)
    finally:
        s['end'] = True; h.cancel()
        try: await w
        except Exception as e: print('write', type(e).__name__, flush=True)
        OPEN.pop(sid, None); print('voicemail done, %d s' % (time.time() - t0), flush=True)

def ask(con, req):
    if req.path == '/warm': asyncio.get_running_loop().create_task(B.warm()); return con.respond(http.HTTPStatus.OK, 'ok\n')
    if not good(req.path): return con.respond(http.HTTPStatus.FORBIDDEN, 'no\n')
async def main(port):
    from websockets.asyncio.server import serve
    for f in glob.glob(L + '/CA*'): os.unlink(f)
    async with serve(call, '127.0.0.1', port, process_request=ask, max_size=65536, compression=None, server_header=None):
        print('ready', flush=True)
        while True:
            await asyncio.sleep(20)
            if B.p and not OPEN and time.time() - B.used > IDLE and not B.lock.locked(): B.stop()
            for f in glob.glob(L + '/CA*'):
                if os.path.basename(f)[:34] not in OPEN and time.time() - os.path.getmtime(f) > 1200: os.unlink(f)
if __name__ == '__main__': asyncio.run(main(int(sys.argv[1])))
