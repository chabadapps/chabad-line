# Chabad Line: the voice of the phone menu. Kokoro (open source, on this server, free): "Heart" (af_heart); a phrase with the word Chabad is mixed with
# one third of "Dora" (ef_dora), for the "ch". Usage: voice.py jobs.json   jobs = [{"t": words, "o": file.wav}]; prints one JSON line for each.
import sys, json, os, re
os.environ.setdefault('OMP_NUM_THREADS', '3')
D = os.path.dirname(os.path.abspath(__file__)); sys.path.insert(0, D)
import numpy as np, snd
from kokoro_onnx import Kokoro
from misaki import en, espeak
SPEED = 0.95
# how Jewish words are said (x = the "ch")
SAY = {'chabad': 'xəbˈɑd', 'shabbat': 'ʃəbˈɑt', 'shabbos': 'ʃˈɑbəs', 'shalom': 'ʃəlˈOm', 'chanukah': 'xˈɑnəkə', 'hanukkah': 'hˈɑnəkə', 'pesach': 'pˈAsɑx', 'purim': 'pˈʊɹɪm', 'sukkot': 'sukˈOt', 'sukkos': 'sˈukəs', 'shavuot': 'ʃəvuˈOt', 'shavuos': 'ʃəvˈuəs',
       'rosh': 'ɹˈOʃ', 'hashanah': 'həʃˈɑnə', 'yom': 'jˈOm', 'kippur': 'kɪpˈʊɹ', 'tov': 'tˈOv', 'simchat': 'sɪmxˈɑt', 'simchas': 'sˈɪmxəs', 'torah': 'tˈɔɹə', 'mezuzah': 'məzˈuzə', 'mikvah': 'mˈɪkvə', 'minyan': 'mˈɪnjən', 'mincha': 'mˈɪnxə', 'maariv': 'mˈɑɹɪv', 'shacharit': 'ʃˈɑxəɹit', 'shacharis': 'ʃˈɑxəɹɪs',
       'havdalah': 'hɑvdˈɑlə', 'challah': 'xˈɑlə', 'shema': 'ʃəmˈɑ', 'tefillin': 'təfˈɪlɪn', 'yahrzeit': 'jˈɑɹtsIt', 'seder': 'sˈAdəɹ', 'megillah': 'məɡˈɪlə', 'menorah': 'mənˈɔɹə', 'chaya': 'xˈɑjə', 'tzedakah': 'tsədˈɑkə', 'moshiach': 'mOʃˈiɑx', 'rebbe': 'ɹˈɛbə', 'parsha': 'pˈɑɹʃə', 'omer': 'ˈOməɹ', 'lag': 'lˈɑɡ', "b'omer": 'bəˈOməɹ', 'tisha': 'tˈɪʃə', "b'av": 'bəˈɑv', 'motzei': 'mOtsˈA', 'erev': 'ˈɛɹɛv', 'chol': 'xˈOl', 'hamoed': 'həmˈOɛd', 'mitzvah': 'mˈɪtsvə', 'kiddush': 'kˈɪdəʃ', 'shiur': 'ʃˈiəɹ', 'siddur': 'sˈɪdəɹ', 'gut': 'ɡˈʊt',
       'parshat': 'pɑɹʃˈɑt', 'parshas': 'pˈɑɹʃəs', 'bereishit': 'bəɹAʃˈit', 'noach': 'nˈOɑx', 'lech': 'lˈɛx', 'lecha': 'ləxˈɑ', 'vayeira': 'vɑjˈɛɹə', 'chayei': 'xɑjˈA', 'sarah': 'sˈɑɹə', 'toldot': 'tOldˈOt', 'vayetzei': 'vɑjAtsˈA', 'vayishlach': 'vɑjɪʃlˈɑx', 'vayeishev': 'vɑjˈAʃɛv', 'mikeitz': 'mikˈAts', 'vayigash': 'vɑjiɡˈɑʃ', 'vayechi': 'vɑjəxˈi', 'shemot': 'ʃəmˈOt', 'beshalach': 'bəʃɑlˈɑx', 'yitro': 'jˈitɹO', 'mishpatim': 'miʃpɑtˈim', 'terumah': 'tɹumˈɑ', 'tetzaveh': 'tətsɑvˈɛ', 'tisa': 'tisˈɑ', 'vayakhel': 'vɑjɑkhˈɛl', 'pekudei': 'pəkudˈA', 'vayikra': 'vɑjikɹˈɑ', 'tzav': 'tsˈɑv', 'shemini': 'ʃəminˈi', 'tazria': 'tɑzɹˈiə', 'metzora': 'mətsOɹˈɑ', 'acharei': 'ɑxəɹˈA', 'kedoshim': 'kədOʃˈim', 'emor': 'ɛmˈɔɹ', 'behar': 'bəhˈɑɹ', 'bechukotai': 'bəxukOtˈI', 'bamidbar': 'bəmɪdbˈɑɹ', 'behaalotecha': 'bəhɑlOtəxˈɑ', 'shelach': 'ʃəlˈɑx', 'korach': 'kˈOɹɑx', 'chukat': 'xukˈɑt', 'balak': 'bɑlˈɑk', 'pinchas': 'pˈinxɑs', 'matot': 'mɑtˈOt', 'massei': 'mɑsˈA', 'devarim': 'dəvɑɹˈim', 'vaetchanan': 'vɑɛtxɑnˈɑn', 'eikev': 'ˈAkɛv', 'shoftim': 'ʃOftˈim', 'teitzei': 'tAtsˈA', 'tavo': 'tɑvˈO', 'nitzavim': 'nitsɑvˈim', 'vayelech': 'vɑjˈAlɛx', 'haazinu': 'hɑɑzˈinu', 'bracha': 'bɹɑxˈɑ', 'teves': 'tˈAvəs', 'shvat': 'ʃvˈɑt', "va'eira": 'vɑˈAɹə', "va'era": 'vɑˈAɹə', "re'eh": 'ɹəˈA', "b'shvat": 'biʃvˈɑt'}
def ampm(t): # "p.m." and "PM"; a period stays only at the end of a sentence
    return re.sub(r'(?<![A-Za-z])([aApP])(?:\.[mM]\.?|[mM]\.?)(?![A-Za-z])', lambda m: m.group(1).upper() + 'M' + ('.' if m.group(0).endswith('.') and re.match(r'\s*$|\s+[A-Z]', t[m.end():]) else ''), t)
def words(t):
    t = re.sub(r'[’‘]', "'", t); t = ampm(t)
    t = re.sub(r'\b(\d{1,2}):00\s*([AP]M)', r'\1 \2', t); t = re.sub(r'\b(\d{1,2}):0(\d)\s*([AP]M)', r'\1 O \2 \3', t); t = re.sub(r'\b(\d{1,2}):(\d\d)\s*([AP]M)', r'\1 \2 \3', t); t = re.sub(r'\b([AP])M\b', r'\1 M', t)
    t = re.sub(r'\(?\b(\d{3})\)?[-. ](\d{3})[-. ](\d{4})\b', lambda m: ', '.join(' '.join(g) for g in m.groups()), t)
    t = re.sub(r'\b9-?1-?1\b', '9 1 1', t); t = re.sub(r'\b(\w+)\.(com|org|net)(/\S*)?', lambda m: m.group(1) + ' dot ' + m.group(2) + ((' slash ' + m.group(3)[1:]) if m.group(3) and len(m.group(3)) > 1 else ''), t)
    t = re.sub(r'\b([1-9])0([1-9])(?= [A-Z])', r'\1 O \2', t)
    t = re.sub(r'\bchabad([a-z]+)\b', r'Chabad \1', t, flags=re.I)
    return re.sub(r'\s+', ' ', t).strip()
def mark(t): return re.sub(r"[A-Za-z]+(?:'[A-Za-z]+)?", lambda m: '[%s](/%s/)' % (m.group(0), SAY[m.group(0).lower()]) if m.group(0).lower() in SAY else m.group(0), t)
def pieces(t): # sentences; the phrase with "Chabad" by itself, because it has its own mix
    o = []
    for s in re.split(r'(?<=[.!?])\s+', t):
        while len(s) > 260 and ', ' in s[60:260]: i = s.rindex(', ', 60, 260) + 1; o.append(s[:i]); s = s[i:].strip()
        if s: o.append(s)
    return o
if __name__ == '__main__':
    k = Kokoro(D + '/models/kokoro-v1.0.onnx', D + '/models/voices-v1.0.bin'); g = en.G2P(trf=False, british=False, fallback=espeak.EspeakFallback(british=False)); H = k.get_voice_style('af_heart'); M = H * .67 + k.get_voice_style('ef_dora') * .33
    for j in json.load(open(sys.argv[1])):
        try:
            a = []; ps = pieces(words(j['t']))
            for i, s in enumerate(ps):
                ph, _ = g(mark(s))
                if '❓' in ph: raise ValueError('a word could not be said: ' + s)
                w, r = k.create(ph, voice=M if re.search('chabad', s, re.I) else H, speed=float(j.get('s', SPEED)), is_phonemes=True, trim=True)
                w = np.asarray(w, dtype=np.float64) * 32767; import av
                rs = av.AudioResampler(format='s16', layout='mono', rate=snd.RATE); f = av.AudioFrame.from_ndarray(w.clip(-32767, 32767).astype('<i2').reshape(1, -1), format='s16', layout='mono'); f.sample_rate = r
                x = np.concatenate([y.to_ndarray().reshape(-1) for y in rs.resample(f) + rs.resample(None)]).astype(np.float64); a.append(snd.tidy(x, .02, .05))
                if i < len(ps) - 1: a.append(np.zeros(int(snd.RATE * .38)))
            a.append(np.zeros(int(snd.RATE * .1))); print(json.dumps({'o': j['o'], 'sec': snd.save(np.concatenate(a), j['o'])}), flush=True)
        except Exception as e: print(json.dumps({'o': j['o'], 'sec': 0, 'e': str(e)[:200]}), flush=True)
