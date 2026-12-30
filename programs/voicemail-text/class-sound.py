# Chabad Line, class line: sounds -> one mp3 of exactly 4,000 bytes a second (16 kHz, one channel, 32 kbit/s, frames of 144 bytes). Usage: class-sound.py out in [in ...]  ->  prints the seconds
import sys, av
out = av.open(sys.argv[1], 'w', format='mp3', options={'write_xing': '0', 'id3v2_version': '0'})
st = out.add_stream('libmp3lame', rate=16000, options={'reservoir': '0'}); st.bit_rate = 32000; st.layout = 'mono'
for f in sys.argv[2:]:
    rs = av.AudioResampler(format='s16p', layout='mono', rate=16000)
    with av.open(f) as c:
        for fr in c.decode(audio=0):
            for r in rs.resample(fr):
                r.pts = None
                for p in st.encode(r): out.mux(p)
        for r in rs.resample(None):
            r.pts = None
            for p in st.encode(r): out.mux(p)
for p in st.encode(None): out.mux(p)
out.close()
import os
print(os.path.getsize(sys.argv[1]) // 4000)
