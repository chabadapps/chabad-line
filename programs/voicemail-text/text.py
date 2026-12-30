# Voicemail to text on this server, used by line/voicemail-text.php. Usage: text.py <sound file>  ->  JSON {"text","lang"}
import sys, json, os
os.environ['HF_HUB_OFFLINE'] = os.environ.get('HF_HUB_OFFLINE', '1')
from faster_whisper import WhisperModel
m = WhisperModel('large-v3-turbo', device='cpu', compute_type='int8', cpu_threads=3, download_root=os.path.join(os.path.dirname(os.path.abspath(__file__)), 'models'))
s, i = m.transcribe(sys.argv[1], vad_filter=True, beam_size=5, condition_on_previous_text=False, initial_prompt='A call to a rabbi at a Chabad House. Shabbos, Shabbat, minyan, mezuzah, kosher, Yom Tov, yahrzeit, tefillin.')
print(json.dumps({'text': ' '.join(x.text.strip() for x in s if x.no_speech_prob < 0.8).strip(), 'lang': i.language}))
