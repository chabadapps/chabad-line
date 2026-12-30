# Chabad Line: the words of the menu's sounds, with the program of ../voicemail-text. hear.py file [file ...] -> one JSON line for each: {"f","t"}
# hear.py --cut long.wav dir -> cuts a long recording at its pauses: [{"f","sec","t"}]
import sys, os, json
os.environ['HF_HUB_OFFLINE'] = '1'; D = os.path.dirname(os.path.abspath(__file__)); sys.path.insert(0, D)
from faster_whisper import WhisperModel
import numpy as np, snd
m = WhisperModel('large-v3-turbo', device='cpu', compute_type='int8', cpu_threads=3, download_root=D + '/../voicemail-text/models')
P = 'Phone menu of a Chabad center, Rabbi Levi Cohen. Shabbat, Shabbos, Yom Tov, mezuzah, kosher. Please press 1.'
def text(f):
    s, i = m.transcribe(f, beam_size=5, condition_on_previous_text=False, initial_prompt=P); return ' '.join(x.text.strip() for x in s if x.no_speech_prob < .8).strip()
if sys.argv[1] == '--cut':
    a = snd.load(sys.argv[2]); e = snd.env(a); th = max(40, np.percentile(e, 95) * .05); on = e > th; parts = []; st = None; q = 0
    # a pause of 0.6 s or more is the end of a sentence
    for i, v in enumerate(list(on) + [False] * 60):
        if v: st = i if st is None else st; q = 0
        elif st is not None:
            q += 1
            if q >= 60: parts.append((st, i - q + 1)); st = None; q = 0
    ws = [w for x in m.transcribe(sys.argv[2], beam_size=5, word_timestamps=True, condition_on_previous_text=False, initial_prompt=P)[0] for w in x.words]
    parts = [p for p in parts if p[1] - p[0] > 25][:40]; mid = [(parts[i][1] + parts[i + 1][0]) / 200 for i in range(len(parts) - 1)] + [1e9]; out = []; k = 0
    for n, (s, t) in enumerate(parts):
        f = '%s/%02d.wav' % (sys.argv[3], n); sec = snd.save(snd.tidy(a[max(0, s * 80 - 400):t * 80 + 800]), f); w = ''
        while k < len(ws) and ws[k].end < mid[n]: w += ws[k].word; k += 1
        out.append({'f': f, 'sec': sec, 't': w.strip()})
    print(json.dumps(out))
else:
    for f in sys.argv[1:]: print(json.dumps({'f': f, 't': text(f)}), flush=True)
