# A recorded call to text, used by line/notes.php with the voicemail-text program. hear.py <wav>  ->  JSON [[channel, start second, text], ...]
import sys, json, os
VT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'voicemail-text')
os.environ['HF_HUB_OFFLINE'] = '1'
import av
from faster_whisper import WhisperModel, decode_audio
with av.open(sys.argv[1]) as f: ch = f.streams.audio[0].codec_context.layout.nb_channels
a = decode_audio(sys.argv[1], split_stereo=True) if ch == 2 else (decode_audio(sys.argv[1]),)
m = WhisperModel('large-v3-turbo', device='cpu', compute_type='int8', cpu_threads=3, download_root=os.path.join(VT, 'models'))
out = []
for i, x in enumerate(a):
    s, _ = m.transcribe(x, vad_filter=True, beam_size=1, condition_on_previous_text=False, initial_prompt='A call to a rabbi at a Chabad House. Shabbos, Shabbat, minyan, mezuzah, kosher, Yom Tov, yahrzeit, tefillin.')
    out += [[i, round(y.start, 1), y.text.strip()] for y in s if y.no_speech_prob < 0.8 and y.text.strip()]
print(json.dumps(sorted(out, key=lambda y: y[1])))
