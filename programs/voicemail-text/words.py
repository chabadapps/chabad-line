# When each word of a recording is said, for the live call page; used by line/voicemail-text.php cbm_wt_run().
# stdin: [{"k": name, "f": wav file, "t": its words}]  ->  one JSON line for each: {"k", "s": [second each word begins]}. Runs on this server only.
import sys, json, os, re, difflib
os.environ['HF_HUB_OFFLINE'] = os.environ.get('HF_HUB_OFFLINE', '1')
from faster_whisper import WhisperModel
from faster_whisper.audio import decode_audio
jobs = json.load(sys.stdin)
m = WhisperModel('large-v3-turbo', device='cpu', compute_type='int8', cpu_threads=3, download_root=os.path.join(os.path.dirname(os.path.abspath(__file__)), 'models'))
norm = lambda w: re.sub(r'[^\w]', '', w.lower())
for j in jobs:
    try:
        a = decode_audio(j['f']); dur = len(a) / 16000; want = j['t'].split()
        s, i = m.transcribe(a, word_timestamps=True, beam_size=2, condition_on_previous_text=False, initial_prompt=j['t'][:200])
        h = [(norm(w.word), float(w.start), float(w.end)) for x in s for w in x.words if norm(w.word)]
        if not h or not want: print(json.dumps({'k': j['k'], 's': []}), flush=True); continue
        o = [None] * len(want)
        for tag, a1, a2, b1, b2 in difflib.SequenceMatcher(None, [norm(w) for w in want], [w[0] for w in h], autojunk=False).get_opcodes():
            if tag == 'equal' or (tag == 'replace' and a2 - a1 == b2 - b1):
                for n in range(a2 - a1): o[a1 + n] = h[b1 + n][1]
            elif tag == 'replace':  # "ChabadTown.org" heard as two words, "9 1 1" as one: spread over the same time
                t0, t1, c = h[b1][1], h[b2 - 1][2], sum(len(w) + 1 for w in want[a1:a2]); r = 0
                for n in range(a1, a2): o[n] = t0 + (t1 - t0) * r / c; r += len(want[n]) + 1
        n = 0
        while n < len(o):  # words that were not heard: between their neighbours
            if o[n] is not None: n += 1; continue
            e = n
            while e < len(o) and o[e] is None: e += 1
            lo = o[n - 1] if n else 0; hi = o[e] if e < len(o) else min(dur, h[-1][2])
            st = n if n else -1  # the first word starts at lo itself
            for q in range(n, e): o[q] = lo + max(0, hi - lo) * (q - n + (1 if n else 0)) / (e - n + (1 if n else 0) or 1)
            n = e
        last = 0
        for n in range(len(o)): last = o[n] = round(max(last, o[n]), 2)
        print(json.dumps({'k': j['k'], 's': o}), flush=True)
    except Exception as x: print(json.dumps({'k': j['k'], 's': [], 'bad': str(x)[:100]}), flush=True)
